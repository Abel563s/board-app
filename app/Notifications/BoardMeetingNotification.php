<?php

namespace App\Notifications;

use App\Models\BoardMeeting;
use Illuminate\Notifications\Notification;

class BoardMeetingNotification extends Notification
{
    public function __construct(
        private readonly BoardMeeting $meeting,
        private readonly string $event,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'meeting_id' => $this->meeting->id,
            'reference_number' => $this->meeting->reference_number,
            'title' => $this->meeting->title,
            'meeting_date' => $this->meeting->meeting_date->toDateString(),
            'message' => $this->message(),
        ];
    }

    private function message(): string
    {
        return match ($this->event) {
            'meeting.created' => 'You are invited to a board meeting on '.$this->meeting->meeting_date->toFormattedDateString().'.',
            'meeting.rescheduled' => 'A board meeting has been rescheduled to '.$this->meeting->meeting_date->toFormattedDateString().'.',
            'meeting.cancelled' => 'A board meeting has been cancelled.',
            'meeting.reminder' => 'Reminder: a board meeting is scheduled for tomorrow.',
            default => 'A board meeting has been updated.',
        };
    }
}
