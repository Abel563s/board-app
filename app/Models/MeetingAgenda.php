<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingAgenda extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requires_decision' => 'boolean'];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(BoardMeeting::class, 'meeting_id');
    }

    public function presenter(): BelongsTo
    {
        return $this->belongsTo(BoardMember::class, 'presenter_id');
    }
}
