<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, mixed> $configuration
 */
class EmailProviderConnection extends Model
{
    protected $fillable = [
        'name',
        'provider',
        'sender_email',
        'sender_name',
        'configuration',
        'enabled',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'configuration' => 'encrypted:array',
            'enabled' => 'boolean',
            'is_primary' => 'boolean',
        ];
    }

    /** @return HasMany<BoardMeetingEmailNotification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(BoardMeetingEmailNotification::class, 'provider_connection_id');
    }

    /** @return HasMany<EmailDeliveryAttempt, $this> */
    public function deliveryAttempts(): HasMany
    {
        return $this->hasMany(EmailDeliveryAttempt::class, 'provider_connection_id');
    }
}
