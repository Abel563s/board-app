<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeetingMinute extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(MeetingMinuteVersion::class, 'minute_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(MeetingMinuteApproval::class, 'minute_id');
    }
}
