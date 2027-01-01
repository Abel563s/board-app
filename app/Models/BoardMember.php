<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BoardMember extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'appointment_date' => 'date',
            'membership_end_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function committees(): BelongsToMany
    {
        return $this->belongsToMany(BoardCommittee::class, 'board_committee_members', 'member_id', 'committee_id')
            ->wherePivotNull('left_at')
            ->withPivot('role')
            ->withPivot('joined_at', 'left_at')
            ->withTimestamps();
    }
}
