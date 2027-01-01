<?php

namespace App\Http\Controllers;

use App\Models\BoardMeeting;
use App\Models\BoardMeetingEmailNotification;
use App\Models\BoardMember;
use App\Models\User;
use App\Jobs\SendBoardMeetingCreatedEmail;
use App\Notifications\BoardMeetingNotification;
use App\Services\ActivityLogger;
use App\Services\ReferenceNumberGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BoardMeetingController extends Controller
{
    public function index(Request $request): Response
    {
        $visibleMeetings = fn () => $request->user()->visibleBoardMeetings();
        $applyFilters = fn ($query) => $query
            ->when($request->search, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('title', 'like', "%{$search}%")
                ->orWhere('reference_number', 'like', "%{$search}%")))
            ->when($request->status, fn ($query, $status) => $query->where('status', $status));

        $meetings = $applyFilters($visibleMeetings())
            ->with(['chairperson', 'chairpersons', 'committee'])
            ->latest('meeting_date')
            ->paginate(15)
            ->withQueryString();

        $today = Carbon::today()->toDateString();
        $scheduledMeetings = $applyFilters($visibleMeetings()->with(['chairperson', 'chairpersons', 'committee']))
            ->whereDate('meeting_date', '>=', $today)
            ->whereNotIn('status', ['In Progress', 'Completed'])
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->limit(12)
            ->get();
        $ongoingMeetings = $applyFilters($visibleMeetings()->with(['chairperson', 'chairpersons', 'committee']))
            ->where('status', 'In Progress')
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->limit(4)
            ->get();
        $recentlyCompletedMeetings = $applyFilters($visibleMeetings()->with(['chairperson', 'chairpersons', 'committee']))
            ->where('status', 'Completed')
            ->latest('meeting_date')
            ->limit(4)
            ->get();

        return Inertia::render('board/meetings/index', [
            'meetings' => $meetings,
            'overviewMeetings' => $scheduledMeetings
                ->concat($ongoingMeetings)
                ->concat($recentlyCompletedMeetings)
                ->concat($meetings->getCollection())
                ->unique('id')
                ->values(),
            'today' => $today,
            'filters' => $request->only(['search', 'status']),
            'canManage' => $request->user()->can('meetings.manage'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('board/meetings/create', [
            'submissionToken' => (string) Str::uuid(),
            'boardMembers' => User::query()
                ->where('role', 'board_member')
                ->with('boardMember')
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'board_member_id' => $user->boardMember?->id,
                ]),
        ]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->validate([
            'submission_token' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'meeting_type' => ['required', 'string'],
            'category' => ['nullable', 'string', 'max:255'],
            'sub_committee' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'meeting_date' => ['required', 'date'],
            'start_time' => ['required'],
            'end_time' => ['nullable'],
            'venue' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'format' => ['required', Rule::in(['Physical', 'Virtual', 'Hybrid'])],
            'meeting_link' => ['nullable', 'url', 'max:255'],
            'chairperson_id' => ['nullable', 'exists:board_members,id'],
            'chairperson_ids' => ['sometimes', 'array'],
            'chairperson_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'board_member')),
            ],
            'committee_id' => ['nullable', 'exists:board_committees,id'],
            'priority' => ['required', 'string'],
            'status' => ['required', 'string'],
            'special_instructions' => ['nullable', 'string'],
            'cancellation_reason' => ['nullable', 'string', 'required_if:status,Cancelled'],
            'participant_ids' => ['sometimes', 'array'],
            'participant_ids.*' => ['integer', 'distinct', 'exists:board_members,id'],
        ]);

        $participantIds = $data['participant_ids'] ?? [];
        $chairpersonIds = $data['chairperson_ids'] ?? [];
        $submissionToken = $data['submission_token'];
        unset($data['participant_ids']);
        unset($data['chairperson_ids']);
        unset($data['submission_token']);

        try {
            $meeting = DB::transaction(function () use ($data, $participantIds, $chairpersonIds, $submissionToken, $request) {
                $existingMeeting = BoardMeeting::where('submission_token', $submissionToken)->first();

                if ($existingMeeting) {
                    return $existingMeeting;
                }

                $data['reference_number'] = ReferenceNumberGenerator::next(new BoardMeeting, 'BM');
                $data['secretary_id'] = $request->user()->id;
                $data['submission_token'] = $submissionToken;
                $meeting = BoardMeeting::create($data);
                $meeting->chairpersons()->sync($chairpersonIds);
                $meeting->participants()->createMany(array_map(
                    fn (int $memberId) => ['member_id' => $memberId],
                    $participantIds,
                ));

                return $meeting;
            });
        } catch (QueryException $exception) {
            $meeting = BoardMeeting::where('submission_token', $submissionToken)->first();

            if (! $meeting) {
                throw $exception;
            }
        }

        if (! $meeting->wasRecentlyCreated) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'This meeting creation request was already completed. No duplicate email notifications were queued.',
            ]);

            return redirect()->route('board.meetings.show', $meeting);
        }

        $logger->log($request, 'meeting.created', $meeting, null, $meeting->only([
            'reference_number', 'title', 'meeting_type', 'meeting_date', 'status',
        ]));
        $meeting->participantUsers()->each(
            fn (User $user) => $user->notify(new BoardMeetingNotification($meeting, 'meeting.created')),
        );

        [$queuedCount, $skippedCount, $duplicateCount, $failedCount] = $this->queueMeetingEmails($meeting, $chairpersonIds, $participantIds);
        $message = $this->meetingEmailFeedback(
            $queuedCount,
            $skippedCount,
            $duplicateCount,
            $failedCount,
            count($chairpersonIds),
        );

        Inertia::flash('toast', [
            'type' => $skippedCount > 0 || $duplicateCount > 0 || $failedCount > 0 ? 'warning' : 'success',
            'message' => $message,
        ]);

        return redirect()->route('board.meetings.show', $meeting);
    }

    /**
     * @param  list<int>  $chairpersonIds
     * @param  list<int>  $participantIds
     * @return array{int, int, int, int}
     */
    private function queueMeetingEmails(BoardMeeting $meeting, array $chairpersonIds, array $participantIds): array
    {
        $queuedCount = 0;
        $skippedCount = 0;
        $duplicateCount = 0;
        $failedCount = 0;
        $seenEmails = [];

        $recipients = [];

        // Chairpersons (selected by user ID)
        foreach ($meeting->chairpersons()
            ->whereIn('users.id', $chairpersonIds)
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'users.email']) as $recipient) {
            $recipients[] = [
                'id' => $recipient->id,
                'name' => $recipient->name,
                'email' => $recipient->email,
            ];
        }

        // Participants (selected by board member ID -> user)
        $participantUserIds = BoardMember::query()
            ->whereIn('id', $meeting->participants()
                ->whereIn('member_id', $participantIds)
                ->whereNotNull('member_id')
                ->select('member_id'))
            ->whereNotNull('user_id')
            ->select('user_id')
            ->pluck('user_id')
            ->all();

        foreach (User::whereIn('id', $participantUserIds)->get(['id', 'name', 'email']) as $recipient) {
            $recipients[] = [
                'id' => $recipient->id,
                'name' => $recipient->name,
                'email' => $recipient->email,
            ];
        }

        foreach ($recipients as $recipient) {
            $email = trim((string) ($recipient['email'] ?? ''));
            $status = 'pending';
            $reason = null;

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $skippedCount++;
                $status = 'skipped';
                $reason = $email === '' ? 'Missing email address.' : 'Invalid email address.';
            }

            $normalizedEmail = Str::lower($email);
            if ($status === 'pending' && isset($seenEmails[$normalizedEmail])) {
                $duplicateCount++;
                $status = 'skipped';
                $reason = 'Duplicate email address selected; no duplicate message was sent.';
            } elseif ($status === 'pending') {
                $seenEmails[$normalizedEmail] = true;
            }

            $notification = BoardMeetingEmailNotification::firstOrCreate(
                [
                    'meeting_id' => $meeting->id,
                'user_id' => $recipient['id'],
            ],
            [
                'recipient_email' => $email !== '' ? $email : null,
                'idempotency_key' => hash('sha256', 'meeting-created:'.$meeting->id.':'.$recipient['id']),
                    'status' => $status,
                    'last_error' => $reason,
                ],
            );

            if (! $notification->wasRecentlyCreated) {
                continue;
            }

            if ($status === 'skipped') {
                $skippedReason = $reason === 'Duplicate email address selected; no duplicate message was sent.'
                    ? 'duplicate_email'
                    : ($email === '' ? 'missing_email' : 'invalid_email');
                Log::warning('Board meeting email notification recipient was skipped.', [
                    'notification_id' => $notification->id,
                    'meeting_id' => $meeting->id,
                    'user_id' => $recipient['id'],
                    'reason' => $skippedReason,
                ]);

                continue;
            }

            try {
                SendBoardMeetingCreatedEmail::dispatch($notification->id)->afterCommit();
                if ($notification->fresh()?->status === 'failed') {
                    $failedCount++;
                } else {
                    $queuedCount++;
                }
            } catch (\Throwable $exception) {
                $failedCount++;
                $notification->update([
                    'status' => 'failed',
                    'last_error' => 'Queue dispatch failed ('.$exception::class.').',
                ]);
                Log::error('Board meeting email notification could not be queued or sent synchronously.', [
                    'notification_id' => $notification->id,
                    'meeting_id' => $meeting->id,
                    'user_id' => $recipient['id'],
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return [$queuedCount, $skippedCount, $duplicateCount, $failedCount];
    }

    private function meetingEmailFeedback(
        int $queued,
        int $skipped,
        int $duplicates,
        int $failed,
        int $selected,
    ): string
    {
        if ($selected === 0) {
            return 'Meeting created successfully. No board members were selected for email notifications.';
        }

        if ($queued === 0) {
            $message = 'Meeting created successfully. No email notifications were queued or sent.';
        } elseif (config('queue.default') === 'sync') {
            $message = "Meeting created successfully. Email notifications were accepted by the configured provider for {$queued} selected board member(s).";
        } else {
            $message = "Meeting created successfully. Email notifications have been queued for {$queued} selected board member(s).";
        }

        if ($skipped > 0) {
            $message .= " {$skipped} selected member(s) were skipped because their address is missing, invalid, or duplicated.";
        }

        if ($duplicates > 0) {
            $message .= " {$duplicates} duplicate email address(es) were skipped.";
        }

        if ($failed > 0) {
            $message .= " Notifications could not be queued or sent for {$failed} selected member(s); see the application log.";
        }

        return $message;
    }

    public function show(BoardMeeting $meeting): Response
    {
        abort_unless(request()->user()?->canAccessBoardMeeting($meeting), 403);
        $memberId = BoardMember::where('user_id', request()->user()->id)->value('id');
        $myInvitation = $memberId
            ? $meeting->participants()->where('member_id', $memberId)->first()
            : null;

        $meeting->load([
            'chairperson',
            'chairpersons',
            'secretary',
            'committee',
            'agendas',
            'participants.member',
            'documents' => fn ($query) => $query->when(
                ! request()->user()->can('documents.confidential'),
                fn ($query) => $query->where('confidentiality', 'Internal'),
            )->select([
                'id', 'meeting_id', 'reference_number', 'title', 'category',
                'original_name', 'file_size', 'version', 'status', 'confidentiality', 'created_at',
            ]),
            'attendance',
            'minutes' => fn ($query) => $query->when(
                ! request()->user()->can('minutes.manage') && ! request()->user()->can('minutes.review'),
                fn ($query) => $query->where('status', 'Approved'),
            ),
            'resolutions',
            'actionItems.responsibleUser',
        ]);

        return Inertia::render('board/meetings/show', [
            'meeting' => $meeting,
            'canManageAttendance' => request()->user()->can('attendance.manage'),
            'myInvitation' => $myInvitation?->only([
                'invitation_status', 'decline_reason', 'responded_at',
            ]),
        ]);
    }

    public function respondToInvitation(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->validate([
            'invitation_status' => ['required', Rule::in(['Accepted', 'Declined'])],
            'decline_reason' => ['nullable', 'string', 'required_if:invitation_status,Declined', 'max:2000'],
        ]);

        $memberId = BoardMember::where('user_id', $request->user()->id)->value('id');
        abort_if(! $memberId, 404);

        $before = [];
        $participant = DB::transaction(function () use ($meeting, $memberId, $data, &$before) {
            $participant = $meeting->participants()
                ->where('member_id', $memberId)
                ->lockForUpdate()
                ->firstOrFail();
            $before = $participant->only(['invitation_status', 'decline_reason', 'responded_at']);
            $participant->update([
                'invitation_status' => $data['invitation_status'],
                'decline_reason' => $data['invitation_status'] === 'Declined' ? $data['decline_reason'] : null,
                'responded_at' => now(),
            ]);

            return $participant;
        });

        $logger->log(
            $request,
            'meeting.invitation_responded',
            $participant,
            $before,
            $participant->only(['invitation_status', 'decline_reason', 'responded_at']),
        );

        return back()->with('success', 'Your meeting invitation response was saved.');
    }

    public function update(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'meeting_type' => ['required', 'string'],
            'category' => ['nullable', 'string', 'max:255'],
            'sub_committee' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'meeting_date' => ['required', 'date'],
            'start_time' => ['required'],
            'end_time' => ['nullable'],
            'venue' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'format' => ['required', Rule::in(['Physical', 'Virtual', 'Hybrid'])],
            'meeting_link' => ['nullable', 'url', 'max:255'],
            'chairperson_id' => ['nullable', 'exists:board_members,id'],
            'committee_id' => ['nullable', 'exists:board_committees,id'],
            'priority' => ['required', 'string'],
            'status' => ['required', 'string'],
            'special_instructions' => ['nullable', 'string'],
            'cancellation_reason' => ['nullable', 'string', 'required_if:status,Cancelled'],
            'participant_ids' => ['sometimes', 'array'],
            'participant_ids.*' => ['integer', 'distinct', 'exists:board_members,id'],
        ]);

        $participantIds = $data['participant_ids'] ?? [];
        unset($data['participant_ids']);
        $previousMeetingDate = Carbon::parse((string) $meeting->meeting_date)->toDateString();
        $before = $meeting->only(['title', 'meeting_date', 'start_time', 'end_time', 'venue', 'status', 'cancellation_reason']);
        $meeting->update($data);
        $existingIds = $meeting->participants()->whereNotNull('member_id')->pluck('member_id')->all();
        $meeting->participants()->createMany(array_map(
            fn (int $memberId) => ['member_id' => $memberId],
            array_values(array_diff($participantIds, $existingIds)),
        ));
        $logger->log($request, $data['status'] === 'Cancelled' ? 'meeting.cancelled' : 'meeting.updated', $meeting, $before, $meeting->only(array_keys($before)));
        $event = $data['status'] === 'Cancelled'
            ? 'meeting.cancelled'
            : ($previousMeetingDate !== Carbon::parse((string) $meeting->meeting_date)->toDateString() ? 'meeting.rescheduled' : 'meeting.updated');
        $meeting->participantUsers()->each(
            fn (User $user) => $user->notify(new BoardMeetingNotification($meeting, $event)),
        );

        return back()->with('success', 'Board meeting updated successfully.');
    }

    public function destroy(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        $before = $meeting->only(['reference_number', 'title', 'meeting_date', 'status']);
        $meeting->delete();
        $logger->log($request, 'meeting.archived', $meeting, $before);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Board meeting deleted successfully.',
        ]);

        return redirect()->route('board.meetings.index');
    }
}
