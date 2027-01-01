<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $meeting_id
 * @property int|null $user_id
 * @property string|null $recipient_email
 * @property string $status
 * @property int $attempts
 * @property int|null $provider_connection_id
 * @property string|null $last_error
 * @property Carbon|null $sent_at
 */
class BoardMeetingEmailNotification extends Model
{
    protected $fillable = [
        'meeting_id',
        'user_id',
        'recipient_email',
        'idempotency_key',
        'status',
        'attempts',
        'provider_connection_id',
        'last_error',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BoardMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(BoardMeeting::class, 'meeting_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<EmailProviderConnection, $this> */
    public function providerConnection(): BelongsTo
    {
        return $this->belongsTo(EmailProviderConnection::class, 'provider_connection_id');
    }

    /** @return HasMany<EmailDeliveryAttempt, $this> */
    public function deliveryAttempts(): HasMany
    {
        return $this->hasMany(EmailDeliveryAttempt::class, 'notification_id')->orderBy('attempt_number');
    }
}
