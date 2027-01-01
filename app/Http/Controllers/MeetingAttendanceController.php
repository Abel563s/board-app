<?php

namespace App\Http\Controllers;

use App\Models\BoardMeeting;
use App\Models\BoardMember;
use App\Models\MeetingAttendance;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MeetingAttendanceController extends Controller
{
    public function index(Request $request, BoardMeeting $meeting): Response
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);

        return Inertia::render('board/meetings/attendance', [
            'meeting' => $meeting->only(['id', 'reference_number', 'title', 'meeting_date']),
            'members' => BoardMember::where('status', 'Active')
                ->with(['user' => fn ($query) => $query->select('id', 'name')])
                ->orderBy('full_name')
                ->get(['id', 'user_id', 'member_id', 'full_name', 'membership_type'])
                ->map(fn (BoardMember $member) => [
                    'id' => $member->id,
                    'member_id' => $member->member_id,
                    'full_name' => $member->full_name,
                    'membership_type' => $member->membership_type,
                ]),
            'attendance' => $meeting->attendance()->get()->keyBy('member_id'),
        ]);
    }

    public function update(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()->canAccessBoardMeeting($meeting), 403);

        $data = $request->validate([
            'records' => ['required', 'array'],
            'records.*.member_id' => ['required', 'integer', 'distinct', 'exists:board_members,id'],
            'records.*.status' => ['required', Rule::in(['Present', 'Absent', 'Apologies', 'Late Arrival', 'Left Early', 'Virtual Attendance'])],
            'records.*.arrival_time' => ['nullable', 'date_format:H:i'],
            'records.*.departure_time' => ['nullable', 'date_format:H:i'],
            'records.*.remarks' => ['nullable', 'string'],
        ]);

        $memberIds = collect($data['records'])->pluck('member_id');
        $activeMemberIds = BoardMember::where('status', 'Active')->whereIn('id', $memberIds)->pluck('id');
        abort_unless($activeMemberIds->count() === $memberIds->count(), 422, 'Attendance may only be recorded for active board members.');

        DB::transaction(function () use ($data, $meeting): void {
            foreach ($data['records'] as $record) {
                MeetingAttendance::updateOrCreate(
                    ['meeting_id' => $meeting->id, 'member_id' => $record['member_id']],
                    [
                        'status' => $record['status'],
                        'arrival_time' => $record['arrival_time'] ?? null,
                        'departure_time' => $record['departure_time'] ?? null,
                        'remarks' => $record['remarks'] ?? null,
                    ],
                );
            }
        });

        $logger->log($request, 'meeting.attendance_recorded', $meeting, null, [
            'attendee_count' => count($data['records']),
        ]);

        return back()->with('success', 'Attendance register saved.');
    }
}
