<?php

namespace App\Services;

use App\Exceptions\EmailProviderException;
use App\Models\EmailProviderConnection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class EmailDeliveryService
{
    public function primaryConnection(): EmailProviderConnection
    {
        return EmailProviderConnection::query()
            ->where('enabled', true)
            ->where('is_primary', true)
            ->first()
            ?? throw new EmailProviderException('No enabled primary email connection is configured.', permanent: true);
    }

    public function send(
        EmailProviderConnection $connection,
        string $recipient,
        string $subject,
        string $html,
    ): void {
        match ($connection->provider) {
            'smtp' => $this->sendSmtp($connection, $recipient, $subject, $html),
            'microsoft_graph' => $this->sendMicrosoftGraph($connection, $recipient, $subject, $html),
            'gmail_api' => $this->sendGmailApi($connection, $recipient, $subject, $html),
            default => throw new EmailProviderException('The configured email provider is unsupported.', permanent: true),
        };
    }

    public function testConnection(EmailProviderConnection $connection): void
    {
        if ($connection->provider === 'smtp') {
            $transport = Mail::build($this->smtpConfiguration($connection))->getSymfonyTransport();

            if (! $transport instanceof EsmtpTransport) {
                throw new EmailProviderException('The SMTP transport does not support a connection test.');
            }

            try {
                $transport->start();
            } catch (\Throwable $exception) {
                throw new EmailProviderException('The SMTP connection could not be established.', null, null, $exception);
            }

            $transport->stop();

            return;
        }

        $this->accessToken($connection, refresh: true);
    }

    public function sendTestEmail(EmailProviderConnection $connection, string $recipient): void
    {
        $html = view('emails.email-connection-test', [
            'senderName' => $connection->sender_name,
        ])->render();

        $this->send(
            $connection,
            $recipient,
            'EEC Board Meeting System email connection test',
            $html,
        );
    }

    private function sendSmtp(
        EmailProviderConnection $connection,
        string $recipient,
        string $subject,
        string $html,
    ): void {
        $message = $this->message($connection, $recipient, $subject, $html);
        Mail::build($this->smtpConfiguration($connection))
            ->getSymfonyTransport()
            ->send($message);
    }

    private function smtpConfiguration(EmailProviderConnection $connection): array
    {
        $configuration = $connection->configuration;

        return [
            'transport' => 'smtp',
            'scheme' => ($configuration['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
            'host' => $configuration['host'],
            'port' => (int) $configuration['port'],
            'username' => $configuration['username'] ?? null,
            'password' => $configuration['password'] ?? null,
            'timeout' => 20,
            'local_domain' => Config::get('mail.mailers.smtp.local_domain') ?: 'localhost',
        ];
    }

    private function sendMicrosoftGraph(
        EmailProviderConnection $connection,
        string $recipient,
        string $subject,
        string $html,
    ): void {
        $token = $this->accessToken($connection);
        $url = 'https://graph.microsoft.com/v1.0/users/'.rawurlencode($connection->sender_email).'/sendMail';
        $response = Http::acceptJson()
            ->withToken($token)
            ->timeout(20)
            ->post($url, [
                'message' => [
                    'subject' => $subject,
                    'body' => ['contentType' => 'HTML', 'content' => $html],
                    'toRecipients' => [['emailAddress' => ['address' => $recipient]]],
                ],
                'saveToSentItems' => true,
            ]);

        $this->assertSuccessfulResponse($response, 'Microsoft Graph sendMail');
    }

    private function sendGmailApi(
        EmailProviderConnection $connection,
        string $recipient,
        string $subject,
        string $html,
    ): void {
        $token = $this->accessToken($connection);
        $rawMessage = $this->message($connection, $recipient, $subject, $html)->toString();
        $rawMessage = rtrim(strtr(base64_encode($rawMessage), '+/', '-_'), '=');
        $response = Http::acceptJson()
            ->withToken($token)
            ->timeout(20)
            ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', [
                'raw' => $rawMessage,
            ]);

        $this->assertSuccessfulResponse($response, 'Gmail API send');
    }

    private function accessToken(EmailProviderConnection $connection, bool $refresh = false): string
    {
        $configurationHash = hash('sha256', serialize($connection->configuration));
        $cacheKey = 'email-provider-token:'.$connection->id.':'.$configurationHash;

        $cachedToken = $refresh ? null : Cache::get($cacheKey);

        if (is_string($cachedToken) && $cachedToken !== '') {
            return decrypt($cachedToken, false);
        }

        $configuration = $connection->configuration;

        if ($connection->provider === 'microsoft_graph') {
            $url = 'https://login.microsoftonline.com/'.rawurlencode($configuration['tenant_id']).'/oauth2/v2.0/token';
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(20)
                ->post($url, [
                    'client_id' => $configuration['client_id'],
                    'client_secret' => $configuration['client_secret'],
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ]);
        } elseif ($connection->provider === 'gmail_api') {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(20)
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $configuration['client_id'],
                    'client_secret' => $configuration['client_secret'],
                    'refresh_token' => $configuration['refresh_token'],
                    'grant_type' => 'refresh_token',
                ]);
        } else {
            throw new EmailProviderException('The configured email provider does not use OAuth.');
        }

        $this->assertSuccessfulResponse($response, 'OAuth token request');
        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            throw new EmailProviderException('The provider did not return an access token.');
        }

        $expiresIn = max(1, (int) $response->json('expires_in', 3600) - 60);
        Cache::put($cacheKey, encrypt($token, false), now()->addSeconds($expiresIn));

        return $token;
    }

    private function message(
        EmailProviderConnection $connection,
        string $recipient,
        string $subject,
        string $html,
    ): Email {
        $replyToAddress = Config::get('mail.reply_to.address', $connection->sender_email);
        $replyToName = Config::get('mail.reply_to.name', $connection->sender_name);
        $unsubscribeMailto = Config::get('mail.unsubscribe.mailto', $connection->sender_email);
        $unsubscribeHttps = Config::get('mail.unsubscribe.https');

        $messageId = sprintf(
            '%s@%s',
            uniqid('', true),
            Config::get('mail.mailers.smtp.local_domain', 'localhost')
        );

        $email = (new Email)
            ->from(new Address($connection->sender_email, $connection->sender_name))
            ->replyTo(new Address($replyToAddress, $replyToName))
            ->to($recipient)
            ->subject($subject)
            ->html($html)
            ->text(trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html))));

        $email->getHeaders()
            ->addTextHeader('List-Unsubscribe', sprintf(
                '<mailto:%s> <%s>',
                $unsubscribeMailto,
                $unsubscribeHttps ? rtrim($unsubscribeHttps, '/') . '?m=' . urlencode($recipient) : 'mailto:' . $unsubscribeMailto
            ))
            ->addIdHeader('Message-ID', $messageId)
            ->addTextHeader('X-Mailer', 'EEC Board Meeting Tracker');

        return $email;
    }

    private function assertSuccessfulResponse(Response $response, string $operation): void
    {
        if ($response->successful()) {
            return;
        }

        $retryAfter = null;
        if ($response->status() === 429) {
            $header = $response->header('Retry-After');
            $retryTimestamp = is_string($header) ? strtotime($header) : false;
            $retryAfter = is_numeric($header)
                ? (int) $header
                : ($retryTimestamp !== false ? max(1, $retryTimestamp - now()->timestamp) : 60);
        }

        throw new EmailProviderException(
            "{$operation} returned HTTP {$response->status()}.",
            $response->status(),
            $retryAfter,
            permanent: $response->status() >= 400 && $response->status() < 500 && ! in_array($response->status(), [408, 429], true),
        );
    }
}
