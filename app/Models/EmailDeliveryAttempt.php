<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $attempt_number
 * @property string $status
 * @property string|null $error_code
 * @property Carbon $started_at
 * @property Carbon|null $completed_at
 */
class EmailDeliveryAttempt extends Model
{
    protected $fillable = [
        'notification_id',
        'attempt_number',
        'provider_connection_id',
        'status',
        'error_code',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BoardMeetingEmailNotification, $this> */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(BoardMeetingEmailNotification::class, 'notification_id');
    }

    /** @return BelongsTo<EmailProviderConnection, $this> */
    public function providerConnection(): BelongsTo
    {
        return $this->belongsTo(EmailProviderConnection::class, 'provider_connection_id');
    }
}
