<?php

namespace App\Console\Commands;

use App\Models\ActionItem;
use App\Models\BoardMeeting;
use App\Models\User;
use App\Notifications\BoardActionNotification;
use App\Notifications\BoardMeetingNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendBoardRemindersCommand extends Command
{
    protected $signature = 'board:send-reminders';

    protected $description = 'Send deduplicated database reminders for upcoming meetings and overdue actions';

    public function handle(): int
    {
        $tomorrow = now()->addDay()->toDateString();

        BoardMeeting::whereDate('meeting_date', $tomorrow)
            ->whereNotIn('status', ['Cancelled', 'Completed'])
            ->each(function (BoardMeeting $meeting): void {
                foreach ($meeting->participantUsers() as $user) {
                    if ($this->claimReminder('meeting', $meeting->id, $user)) {
                        $user->notify(new BoardMeetingNotification($meeting, 'meeting.reminder'));
                    }
                }
            });

        ActionItem::with('responsibleUser')
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->whereDate('target_completion_date', '<', now()->toDateString())
            ->whereNotNull('responsible_user_id')
            ->each(function (ActionItem $action): void {
                $user = $action->responsibleUser;

                if ($user && $this->claimReminder('action', $action->id, $user)) {
                    $user->notify(new BoardActionNotification($action, 'action.overdue'));
                }
            });

        ActionItem::with('responsibleUser')
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->whereDate('target_completion_date', $tomorrow)
            ->whereNotNull('responsible_user_id')
            ->each(function (ActionItem $action): void {
                $user = $action->responsibleUser;

                if ($user && $this->claimReminder('action-deadline', $action->id, $user)) {
                    $user->notify(new BoardActionNotification($action, 'action.deadline'));
                }
            });

        $this->info('Board reminders processed.');

        return self::SUCCESS;
    }

    private function claimReminder(string $type, int $subjectId, User $user): bool
    {
        return DB::table('board_reminder_logs')->insertOrIgnore([
            'type' => $type,
            'subject_id' => $subjectId,
            'user_id' => $user->id,
            'reminder_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
