<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BoardCalendarController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = CarbonImmutable::createFromFormat('Y-m', $validated['month'] ?? now()->format('Y-m'));
        if (! $month) {
            throw ValidationException::withMessages(['month' => 'Select a valid calendar month.']);
        }

        $meetings = $request->user()->visibleBoardMeetings()
            ->with(['committee', 'chairperson'])
            ->whereBetween('meeting_date', [$month->startOfMonth(), $month->endOfMonth()])
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->get();

        return Inertia::render('board/calendar/index', [
            'month' => $month->format('Y-m'),
            'meetings' => $meetings,
        ]);
    }
}
