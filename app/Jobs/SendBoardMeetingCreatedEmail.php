<?php

namespace App\Jobs;

use App\Exceptions\EmailProviderException;
use App\Mail\BoardMeetingCreated;
use App\Models\BoardMeetingEmailNotification;
use App\Models\EmailDeliveryAttempt;
use App\Services\EmailDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendBoardMeetingCreatedEmail implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 86400;

    public function __construct(public readonly int $notificationId) {}

    public function uniqueId(): string
    {
        return (string) $this->notificationId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    public function handle(EmailDeliveryService $delivery): void
    {
        $attempt = DB::transaction(function (): ?EmailDeliveryAttempt {
            $notification = BoardMeetingEmailNotification::query()
                ->lockForUpdate()
                ->findOrFail($this->notificationId);

            if (in_array($notification->status, ['sent', 'skipped', 'sending'], true)) {
                return null;
            }

            $attemptNumber = $notification->attempts + 1;
            $notification->update([
                'status' => 'sending',
                'attempts' => $attemptNumber,
                'last_error' => null,
            ]);

            return $notification->deliveryAttempts()->create([
                'attempt_number' => $attemptNumber,
                'status' => 'sending',
                'started_at' => now(),
            ]);
        });

        if (! $attempt) {
            return;
        }

        try {
            $notification = BoardMeetingEmailNotification::with([
                'meeting.chairperson',
                'meeting.chairpersons',
                'meeting.committee',
                'meeting.secretary',
                'meeting.agendas',
                'user',
            ])->findOrFail($this->notificationId);
            $connection = $delivery->primaryConnection();
            $attempt->update(['provider_connection_id' => $connection->id]);
            $notification->update(['provider_connection_id' => $connection->id]);

            $mail = new BoardMeetingCreated($notification->meeting, $notification->user?->name ?? 'Board Member');
            $delivery->send(
                $connection,
                (string) $notification->recipient_email,
                $mail->envelope()->subject,
                $mail->render(),
            );

            $attempt->update([
                'status' => 'sent',
                'completed_at' => now(),
            ]);
            $notification->update([
                'status' => 'sent',
                'sent_at' => now(),
                'last_error' => null,
            ]);

            Log::info('Board meeting email was accepted by the configured provider.', [
                'notification_id' => $notification->id,
                'meeting_id' => $notification->meeting_id,
                'provider_connection_id' => $connection->id,
            ]);
        } catch (Throwable $exception) {
            $status = $exception instanceof EmailProviderException && $exception->retryAfter !== null
                ? 'rate_limited'
                : 'failed';
            $permanent = $exception instanceof EmailProviderException && $exception->permanent;
            $errorCode = $exception instanceof EmailProviderException && $exception->httpStatus !== null
                ? 'http_'.$exception->httpStatus
                : $exception::class;
            $safeError = $exception instanceof EmailProviderException
                ? $exception->getMessage()
                : 'Delivery failed ('.$exception::class.').';

            $attempt->update([
                'status' => $status,
                'error_code' => $errorCode,
                'completed_at' => now(),
            ]);
            BoardMeetingEmailNotification::whereKey($this->notificationId)->update([
                'status' => $permanent ? 'failed' : 'pending',
                'last_error' => $safeError,
            ]);

            Log::warning('Board meeting email delivery attempt failed.', [
                'notification_id' => $this->notificationId,
                'attempt' => $attempt->attempt_number,
                'error_code' => $errorCode,
            ]);

            if ($exception instanceof EmailProviderException && $exception->retryAfter !== null) {
                $this->release($exception->retryAfter);

                return;
            }

            if ($permanent) {
                return;
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $notification = BoardMeetingEmailNotification::find($this->notificationId);

        if (! $notification || $notification->status === 'sent') {
            return;
        }

        $notification->update([
            'status' => 'failed',
            'last_error' => $exception instanceof EmailProviderException
                ? $exception->getMessage()
                : 'Delivery failed ('.$exception::class.').',
        ]);
        $notification->deliveryAttempts()
            ->where('status', 'rate_limited')
            ->latest('attempt_number')
            ->first()
            ?->update([
                'status' => 'failed',
                'completed_at' => now(),
            ]);

        Log::error('Board meeting email delivery exhausted its retry attempts.', [
            'notification_id' => $notification->id,
            'meeting_id' => $notification->meeting_id,
            'exception_class' => $exception::class,
        ]);
    }
}
