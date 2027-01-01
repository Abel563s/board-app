<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class BoardMeeting extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['submission_token'];

    protected function casts(): array
    {
        return [
            'meeting_date' => 'date',
        ];
    }

    public function chairperson(): BelongsTo
    {
        return $this->belongsTo(BoardMember::class, 'chairperson_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function chairpersons(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'board_meeting_chairpersons', 'meeting_id', 'user_id')
            ->withTimestamps();
    }

    public function secretary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'secretary_id');
    }

    public function committee(): BelongsTo
    {
        return $this->belongsTo(BoardCommittee::class, 'committee_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class, 'meeting_id');
    }

    /**
     * @return Collection<int, User>
     */
    public function participantUsers(): Collection
    {
        $userIds = BoardMember::query()
            ->whereIn('id', $this->participants()->whereNotNull('member_id')->select('member_id'))
            ->whereNotNull('user_id')
            ->select('user_id');

        return User::query()
            ->whereIn('id', $userIds)
            ->get();
    }

    public function agendas(): HasMany
    {
        return $this->hasMany(MeetingAgenda::class, 'meeting_id')->orderBy('sequence');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(BoardDocument::class, 'meeting_id');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(MeetingAttendance::class, 'meeting_id');
    }

    public function minutes(): HasOne
    {
        return $this->hasOne(MeetingMinute::class, 'meeting_id');
    }

    public function resolutions(): HasMany
    {
        return $this->hasMany(BoardResolution::class, 'meeting_id');
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class, 'meeting_id');
    }
}
