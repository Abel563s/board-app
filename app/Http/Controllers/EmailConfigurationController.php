<?php

namespace App\Http\Controllers;

use App\Exceptions\EmailProviderException;
use App\Jobs\SendBoardMeetingCreatedEmail;
use App\Models\BoardMeetingEmailNotification;
use App\Models\EmailProviderConnection;
use App\Services\EmailDeliveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class EmailConfigurationController extends Controller
{
    public function index(): Response
    {
        $connections = EmailProviderConnection::query()
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->get()
            ->map(fn (EmailProviderConnection $connection) => $this->safeConnection($connection));

        $notifications = BoardMeetingEmailNotification::query()
            ->with([
                'meeting:id,reference_number,title',
                'user:id,name',
                'providerConnection:id,name,provider',
                'deliveryAttempts.providerConnection:id,name,provider',
            ])
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (BoardMeetingEmailNotification $notification) => [
                'id' => $notification->id,
                'meeting_reference' => $notification->meeting?->reference_number,
                'meeting_title' => $notification->meeting?->title,
                'recipient_name' => $notification->user->name ?? 'Removed account',
                'recipient_email' => $notification->recipient_email,
                'status' => $notification->status,
                'attempts' => $notification->attempts,
                'provider_name' => $notification->providerConnection?->name,
                'last_error' => $notification->last_error,
                'sent_at' => $notification->sent_at?->toIso8601String(),
                'delivery_attempts' => $notification->deliveryAttempts->map(fn ($attempt) => [
                    'attempt_number' => $attempt->attempt_number,
                    'status' => $attempt->status,
                    'provider_name' => $attempt->providerConnection?->name,
                    'error_code' => $attempt->error_code,
                    'started_at' => $attempt->started_at?->toIso8601String(),
                ]),
            ]);

        return Inertia::render('admin/email-configuration', [
            'connections' => $connections,
            'notifications' => $notifications,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedConnection($request);
        $connection = DB::transaction(function () use ($data): EmailProviderConnection {
            if ($data['is_primary']) {
                EmailProviderConnection::query()->lockForUpdate()->update(['is_primary' => false]);
            }

            return EmailProviderConnection::create($data);
        });

        Log::info('Email provider connection was created.', [
            'connection_id' => $connection->id,
            'provider' => $connection->provider,
            'user_id' => $request->user()->id,
        ]);

        return $this->toast('success', 'Email provider connection saved.');
    }

    public function update(Request $request, EmailProviderConnection $connection): RedirectResponse
    {
        $data = $this->validatedConnection($request, $connection);

        DB::transaction(function () use ($connection, $data): void {
            if ($data['is_primary']) {
                EmailProviderConnection::query()
                    ->where('id', '!=', $connection->id)
                    ->lockForUpdate()
                    ->update(['is_primary' => false]);
            }

            $connection->update($data);
        });

        Log::info('Email provider connection was updated.', [
            'connection_id' => $connection->id,
            'provider' => $connection->provider,
            'user_id' => $request->user()->id,
        ]);

        return $this->toast('success', 'Email provider connection updated.');
    }

    public function testConnection(
        Request $request,
        EmailProviderConnection $connection,
        EmailDeliveryService $delivery,
    ): RedirectResponse {
        try {
            $delivery->testConnection($connection);

            return $this->toast('success', 'Provider connection test succeeded.');
        } catch (Throwable $exception) {
            Log::warning('Email provider connection test failed.', [
                'connection_id' => $connection->id,
                'provider' => $connection->provider,
                'exception_class' => $exception::class,
                'http_status' => $exception instanceof EmailProviderException ? $exception->httpStatus : null,
                'user_id' => $request->user()->id,
            ]);

            return $this->toast('error', 'Connection test failed: '.$this->safeError($exception));
        }
    }

    public function sendTestEmail(
        Request $request,
        EmailProviderConnection $connection,
        EmailDeliveryService $delivery,
    ): RedirectResponse {
        $data = $request->validate([
            'recipient_email' => ['required', 'email:rfc', 'max:254'],
        ]);

        try {
            $delivery->sendTestEmail($connection, $data['recipient_email']);

            return $this->toast('success', 'Test email was accepted by the configured provider.');
        } catch (Throwable $exception) {
            Log::warning('Email provider test email failed.', [
                'connection_id' => $connection->id,
                'provider' => $connection->provider,
                'exception_class' => $exception::class,
                'http_status' => $exception instanceof EmailProviderException ? $exception->httpStatus : null,
                'user_id' => $request->user()->id,
            ]);

            return $this->toast('error', 'Test email failed: '.$this->safeError($exception));
        }
    }

    public function retry(Request $request, BoardMeetingEmailNotification $notification): RedirectResponse
    {
        if ($notification->status !== 'failed') {
            return $this->toast('error', 'Only failed notifications can be retried.');
        }

        DB::transaction(function () use ($notification): void {
            $lockedNotification = BoardMeetingEmailNotification::query()
                ->lockForUpdate()
                ->findOrFail($notification->id);

            if ($lockedNotification->status !== 'failed') {
                abort(409, 'This notification is no longer eligible for retry.');
            }

            $lockedNotification->update([
                'status' => 'pending',
                'last_error' => null,
            ]);
        });

        try {
            SendBoardMeetingCreatedEmail::dispatch($notification->id)->afterCommit();
        } catch (Throwable $exception) {
            $notification->update([
                'status' => 'failed',
                'last_error' => 'Queue dispatch failed ('.$exception::class.').',
            ]);
            Log::error('Failed notification retry could not be dispatched.', [
                'notification_id' => $notification->id,
                'exception_class' => $exception::class,
                'user_id' => $request->user()->id,
            ]);

            return $this->toast('error', 'The failed notification could not be queued for retry.');
        }

        return $this->toast('success', 'Failed notification retry was queued.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedConnection(Request $request, ?EmailProviderConnection $existing = null): array
    {
        $provider = (string) $request->input('provider');
        $preserveSecrets = $existing && $existing->provider === $provider;
        $existingSettingRule = $preserveSecrets ? ['nullable', 'string', 'max:255'] : ['required', 'string', 'max:255'];
        $secretRule = $preserveSecrets ? ['nullable', 'string', 'max:4096'] : ['required', 'string', 'max:4096'];

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'provider' => ['required', Rule::in(['smtp', 'microsoft_graph', 'gmail_api'])],
            'sender_email' => ['required', 'email:rfc', 'max:254'],
            'sender_name' => ['required', 'string', 'max:120'],
            'enabled' => ['required', 'boolean'],
            'is_primary' => ['required', 'boolean'],
        ];

        if ($provider === 'smtp') {
            $rules += [
                'host' => ['required', 'string', 'max:255'],
                'port' => ['required', 'integer', 'between:1,65535'],
                'encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
                'username' => ['nullable', 'string', 'max:255'],
                'password' => ['nullable', 'string', 'max:4096'],
            ];
        } elseif ($provider === 'microsoft_graph') {
            $rules += [
                'tenant_id' => $existingSettingRule,
                'client_id' => $existingSettingRule,
                'client_secret' => $secretRule,
            ];
        } elseif ($provider === 'gmail_api') {
            $rules += [
                'client_id' => $existingSettingRule,
                'client_secret' => $secretRule,
                'refresh_token' => $secretRule,
            ];
        }

        $data = $request->validate($rules);

        if ($data['is_primary'] && ! $data['enabled']) {
            abort(422, 'The primary email connection must be enabled.');
        }

        $configurationFields = match ($provider) {
            'smtp' => ['host', 'port', 'encryption', 'username', 'password'],
            'microsoft_graph' => ['tenant_id', 'client_id', 'client_secret'],
            'gmail_api' => ['client_id', 'client_secret', 'refresh_token'],
        };
        $configuration = Arr::only($data, $configurationFields);

        if ($preserveSecrets) {
            foreach (['password', 'username', 'tenant_id', 'client_id', 'client_secret', 'refresh_token'] as $protectedValue) {
                if (! array_key_exists($protectedValue, $configuration) || $configuration[$protectedValue] === null || $configuration[$protectedValue] === '') {
                    if (isset($existing->configuration[$protectedValue])) {
                        $configuration[$protectedValue] = $existing->configuration[$protectedValue];
                    } else {
                        unset($configuration[$protectedValue]);
                    }
                }
            }
        }

        return [
            'name' => $data['name'],
            'provider' => $provider,
            'sender_email' => $data['sender_email'],
            'sender_name' => $data['sender_name'],
            'configuration' => $configuration,
            'enabled' => (bool) $data['enabled'],
            'is_primary' => (bool) $data['is_primary'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function safeConnection(EmailProviderConnection $connection): array
    {
        $configuration = $connection->configuration;
        $sensitiveConfiguration = match ($connection->provider) {
            'smtp' => ['password', 'username'],
            'microsoft_graph' => ['tenant_id', 'client_id', 'client_secret'],
            'gmail_api' => ['client_id', 'client_secret', 'refresh_token'],
            default => [],
        };

        return [
            'id' => $connection->id,
            'name' => $connection->name,
            'provider' => $connection->provider,
            'sender_email' => $connection->sender_email,
            'sender_name' => $connection->sender_name,
            'configuration' => Arr::except($configuration, $sensitiveConfiguration),
            'configuration_presence' => collect($sensitiveConfiguration)
                ->mapWithKeys(fn (string $key) => [$key => filled($configuration[$key] ?? null)])
                ->all(),
            'enabled' => $connection->enabled,
            'is_primary' => $connection->is_primary,
        ];
    }

    private function safeError(Throwable $exception): string
    {
        return $exception instanceof EmailProviderException
            ? $exception->getMessage()
            : 'the transport could not complete the request ('.$exception::class.').';
    }

    private function toast(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', compact('type', 'message'));

        return back();
    }
}
