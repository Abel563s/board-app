<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'department'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    protected $attributes = [
        'role' => 'board_member',
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            /* @chisel-2fa */
            'two_factor_confirmed_at' => 'datetime',
            /* @end-chisel-2fa */
        ];
    }

    public function hasBoardPermission(string $permission): ?bool
    {
        if ($this->role === 'system_administrator') {
            return true;
        }

        $isDefinedPermission = DB::table('permissions')->where('key', $permission)->exists();

        if (! $isDefinedPermission) {
            return null;
        }

        return DB::table('roles')
            ->join('permission_role', 'roles.id', '=', 'permission_role.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('roles.key', $this->role)
            ->where('permissions.key', $permission)
            ->exists();
    }

    /**
     * @return list<string>
     */
    public function boardPermissionKeys(): array
    {
        if ($this->role === 'system_administrator') {
            return array_values(
                DB::table('permissions')->orderBy('key')->pluck('key')
                    ->map(fn ($key) => (string) $key)
                    ->all(),
            );
        }

        return array_values(
            DB::table('roles')
                ->join('permission_role', 'roles.id', '=', 'permission_role.role_id')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('roles.key', $this->role)
                ->orderBy('permissions.key')
                ->pluck('permissions.key')
                ->map(fn ($key) => (string) $key)
                ->all(),
        );
    }

    /** @return HasOne<BoardMember, $this> */
    public function boardMember(): HasOne
    {
        return $this->hasOne(BoardMember::class);
    }

    /**
     * @return Builder<BoardMeeting>
     */
    public function visibleBoardMeetings(): Builder
    {
        $query = BoardMeeting::query();

        if (in_array($this->role, ['system_administrator', 'board_secretary', 'board_chairperson'], true)) {
            return $query;
        }

        $memberId = BoardMember::where('user_id', $this->id)->value('id');

        if ($memberId) {
            $query->where(function (Builder $query) use ($memberId): void {
                $query->whereHas('participants', fn (Builder $participants) => $participants->where('member_id', $memberId))
                    ->orWhereHas('committee.members', fn (Builder $members) => $members->where('board_members.id', $memberId));

                if (in_array($this->role, ['executive_management', 'action_responsible'], true)) {
                    $query->orWhereHas('actionItems', fn (Builder $actions) => $actions->where('responsible_user_id', $this->id));
                }
            });
        } elseif (in_array($this->role, ['executive_management', 'action_responsible'], true)) {
            $query->whereHas('actionItems', fn (Builder $actions) => $actions->where('responsible_user_id', $this->id));
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    public function canAccessBoardMeeting(BoardMeeting $meeting): bool
    {
        return $this->visibleBoardMeetings()->whereKey($meeting->getKey())->exists();
    }
}
