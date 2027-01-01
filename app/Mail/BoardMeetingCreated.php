<?php

namespace App\Mail;

use App\Models\BoardMeeting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BoardMeetingCreated extends Mailable
{
    public function __construct(
        public readonly BoardMeeting $meeting,
        public readonly string $recipientName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New Board Meeting Scheduled – '.$this->meeting->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.board-meeting-created',
            with: [
                'meetingUrl' => route('board.meetings.show', $this->meeting),
            ],
        );
    }
}
