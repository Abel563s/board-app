<?php

namespace Tests\Feature;

use App\Models\BoardMeeting;
use App\Models\User;
use App\Notifications\BoardMeetingNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BoardNotificationBellTest extends TestCase
{
    use RefreshDatabase;

    public function test_meeting_notifications_are_saved_immediately_without_a_queue_worker(): void
    {
        config(['queue.default' => 'database']);
        $secretary = User::factory()->create(['role' => 'board_secretary']);
        $member = User::factory()->create(['role' => 'board_member']);
        $meeting = BoardMeeting::create([
            'reference_number' => 'BM-'.now()->year.'-0001',
            'title' => 'Notification bell test meeting',
            'meeting_type' => 'Ordinary Board Meeting',
            'meeting_date' => now()->addWeek()->toDateString(),
            'start_time' => '09:00',
            'format' => 'Physical',
            'priority' => 'Normal',
            'status' => 'Scheduled',
            'secretary_id' => $secretary->id,
        ]);

        $member->notify(new BoardMeetingNotification($meeting, 'meeting.created'));

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $member->id,
            'notifiable_type' => User::class,
        ]);
        $this->assertDatabaseCount('jobs', 0);
    }
}
