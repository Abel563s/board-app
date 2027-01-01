<?php

namespace App\Http\Controllers;

use App\Models\BoardMeeting;
use App\Models\MeetingMinute;
use App\Models\MeetingMinuteApproval;
use App\Models\MeetingMinuteVersion;
use App\Services\ActivityLogger;
use App\Services\ReferenceNumberGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MeetingMinuteController extends Controller
{
    public function index(Request $request, BoardMeeting $meeting): Response
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);

        $minute = $meeting->minutes()->with(['versions' => fn ($query) => $query->latest('version'), 'approvals.user'])->first();
        $canManage = $request->user()->can('minutes.manage');
        $canReview = $request->user()->can('minutes.review');

        if ($minute && $minute->status !== 'Approved' && ! $canManage && ! $canReview) {
            $minute = null;
        }

        return Inertia::render('board/meetings/minutes', [
            'meeting' => $meeting->only(['id', 'reference_number', 'title', 'meeting_date', 'venue']),
            'minute' => $minute,
            'canManage' => $canManage,
            'canReview' => $canReview,
            'currentUserId' => $request->user()->id,
        ]);
    }

    public function save(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);

        $data = $request->validate([
            'content' => ['required', 'string'],
            'closing_remarks' => ['nullable', 'string'],
        ]);

        $minute = DB::transaction(function () use ($request, $meeting, $data) {
            $minute = $meeting->minutes()->lockForUpdate()->first();

            if ($minute) {
                abort_if($minute->status === 'Approved', 409, 'Approved minutes are locked.');
                abort_if($minute->status === 'Submitted for Review', 409, 'Minutes cannot be changed while they are under review.');
                $minute->increment('version');
                $minute->update($data);
            } else {
                $minute = $meeting->minutes()->create([
                    ...$data,
                    'reference_number' => ReferenceNumberGenerator::next(new MeetingMinute, 'MIN'),
                    'status' => 'Draft',
                    'version' => 1,
                    'submitted_by' => $request->user()->id,
                ]);
            }

            MeetingMinuteVersion::create([
                'minute_id' => $minute->id,
                'version' => $minute->version,
                'content' => $minute->content,
                'closing_remarks' => $minute->closing_remarks,
                'changed_by' => $request->user()->id,
            ]);

            return $minute;
        });

        $logger->log($request, 'minutes.saved', $minute, null, ['version' => $minute->version, 'status' => $minute->status]);

        return back()->with('success', 'Meeting minutes saved as a draft.');
    }

    public function submit(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);
        $minute = $meeting->minutes()->firstOrFail();
        abort_unless(in_array($minute->status, ['Draft', 'Under Preparation', 'Returned for Correction'], true), 409);

        $before = ['status' => $minute->status];
        $minute->update([
            'status' => 'Submitted for Review',
            'submitted_by' => $request->user()->id,
        ]);
        $logger->log($request, 'minutes.submitted', $minute, $before, ['status' => $minute->status]);

        return back()->with('success', 'Minutes submitted for review.');
    }

    public function review(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['Approved', 'Returned for Correction'])],
            'comments' => ['nullable', 'string', 'required_if:decision,Returned for Correction'],
        ]);

        $minute = DB::transaction(function () use ($data, $meeting, $request) {
            $minute = $meeting->minutes()->lockForUpdate()->firstOrFail();
            abort_unless($minute->status === 'Submitted for Review', 409, 'These minutes are not waiting for review.');
            if ($data['decision'] === 'Approved') {
                abort_if($minute->submitted_by === $request->user()->id, 403, 'You cannot approve minutes you submitted.');
            }

            $minute->update([
                'status' => $data['decision'],
                'approved_by' => $data['decision'] === 'Approved' ? $request->user()->id : null,
                'approved_at' => $data['decision'] === 'Approved' ? now() : null,
            ]);

            MeetingMinuteApproval::create([
                'minute_id' => $minute->id,
                'user_id' => $request->user()->id,
                'decision' => $data['decision'],
                'comments' => $data['comments'] ?? null,
                'decided_at' => now(),
            ]);

            return $minute;
        });

        $logger->log($request, 'minutes.'.$data['decision'], $minute, ['status' => 'Submitted for Review'], ['status' => $data['decision']]);

        return back()->with('success', $data['decision'] === 'Approved' ? 'Minutes approved and locked.' : 'Minutes returned for correction.');
    }
}
