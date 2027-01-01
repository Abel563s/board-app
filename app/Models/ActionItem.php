<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ActionItem extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'assigned_date' => 'date',
            'start_date' => 'date',
            'target_completion_date' => 'date',
            'completion_date' => 'date',
        ];
    }

    /** @return BelongsTo<BoardMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(BoardMeeting::class, 'meeting_id');
    }

    /** @return BelongsTo<BoardResolution, $this> */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(BoardResolution::class, 'resolution_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return HasMany<ActionProgressUpdate, $this> */
    public function progressUpdates(): HasMany
    {
        return $this->hasMany(ActionProgressUpdate::class, 'action_item_id')->latest();
    }
}
