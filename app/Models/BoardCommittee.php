<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BoardCommittee extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    public function chairperson(): BelongsTo
    {
        return $this->belongsTo(BoardMember::class, 'chairperson_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(BoardMember::class, 'board_committee_members', 'committee_id', 'member_id')
            ->wherePivotNull('left_at')
            ->withPivot('role')
            ->withPivot('joined_at', 'left_at')
            ->withTimestamps();
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(BoardMeeting::class, 'committee_id');
    }
}
