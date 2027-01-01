<?php

namespace App\Notifications;

use App\Models\ActionItem;
use Illuminate\Notifications\Notification;

class BoardActionNotification extends Notification
{
    public function __construct(
        private readonly ActionItem $action,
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
            'action_id' => $this->action->id,
            'reference_number' => $this->action->reference_number,
            'title' => $this->action->description,
            'target_completion_date' => $this->action->target_completion_date->toDateString(),
            'message' => match ($this->event) {
                'action.overdue' => 'An assigned board action is overdue.',
                default => 'An assigned board action is due tomorrow.',
            },
        ];
    }
}
