<?php

namespace App\Http\Controllers;

use App\Models\BoardMeeting;
use App\Models\MeetingAgenda;
use App\Services\ActivityLogger;
use App\Services\ReferenceNumberGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MeetingAgendaController extends Controller
{
    public function index(BoardMeeting $meeting): Response
    {
        abort_unless(request()->user()?->canAccessBoardMeeting($meeting), 403);

        return Inertia::render('board/meetings/agenda', [
            'meeting' => $meeting->only(['id', 'reference_number', 'title', 'meeting_date']),
            'agendas' => $meeting->agendas()->with('presenter')->get(),
        ]);
    }

    public function store(Request $request, BoardMeeting $meeting, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()?->canAccessBoardMeeting($meeting), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sequence' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', 'string', 'max:255'],
            'presenting_department' => ['nullable', 'string', 'max:255'],
            'presenter_id' => ['nullable', 'exists:board_members,id'],
            'estimated_duration' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'status' => ['required', Rule::in(['Pending', 'Discussed', 'Deferred'])],
            'requires_decision' => ['boolean'],
        ]);

        $data['reference_number'] = ReferenceNumberGenerator::next(new MeetingAgenda, 'AG');
        $data['sequence'] ??= ((int) $meeting->agendas()->max('sequence')) + 1;
        $agenda = $meeting->agendas()->create($data);
        $logger->log($request, 'agenda.created', $agenda, null, $agenda->only(['title', 'sequence', 'status']));

        return back()->with('success', 'Agenda item added.');
    }

    public function update(Request $request, BoardMeeting $meeting, int $agenda, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()?->canAccessBoardMeeting($meeting), 403);

        $agendaItem = $meeting->agendas()->findOrFail($agenda);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sequence' => ['required', 'integer', 'min:1'],
            'category' => ['nullable', 'string', 'max:255'],
            'presenting_department' => ['nullable', 'string', 'max:255'],
            'presenter_id' => ['nullable', 'exists:board_members,id'],
            'estimated_duration' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'status' => ['required', Rule::in(['Pending', 'Discussed', 'Deferred'])],
            'discussion_summary' => ['nullable', 'string'],
            'requires_decision' => ['boolean'],
        ]);

        $before = $agendaItem->only(array_keys($data));
        $agendaItem->update($data);
        $logger->log($request, 'agenda.updated', $agendaItem, $before, $agendaItem->only(array_keys($data)));

        return back()->with('success', 'Agenda item updated.');
    }

    public function reorder(Request $request, BoardMeeting $meeting): RedirectResponse
    {
        abort_unless($request->user()?->canAccessBoardMeeting($meeting), 403);

        $data = $request->validate([
            'agenda_ids' => ['required', 'array', 'min:1'],
            'agenda_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        DB::transaction(function () use ($meeting, $data): void {
            $items = $meeting->agendas()->lockForUpdate()->get();
            $requestedIds = collect($data['agenda_ids'])->sort()->values();
            $actualIds = $items->pluck('id')->sort()->values();

            abort_unless($requestedIds->all() === $actualIds->all(), 422, 'Agenda order must include every item in this meeting exactly once.');

            foreach ($data['agenda_ids'] as $index => $id) {
                $meeting->agendas()->whereKey($id)->update(['sequence' => $index + 1]);
            }
        });

        return back()->with('success', 'Agenda order saved.');
    }

    public function destroy(Request $request, BoardMeeting $meeting, int $agenda, ActivityLogger $logger): RedirectResponse
    {
        abort_unless($request->user()?->canAccessBoardMeeting($meeting), 403);

        $agendaItem = $meeting->agendas()->findOrFail($agenda);
        $before = $agendaItem->only(['reference_number', 'title', 'sequence']);
        $agendaItem->delete();
        $logger->log($request, 'agenda.deleted', $agendaItem, $before);

        return back()->with('success', 'Agenda item removed.');
    }
}
