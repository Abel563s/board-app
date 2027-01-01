<?php

namespace App\Http\Controllers;

use App\Models\ActionItem;
use App\Models\BoardCommittee;
use App\Models\BoardMember;
use App\Models\BoardMeeting;
use App\Models\BoardResolution;
use App\Models\MeetingAttendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BoardReportController extends Controller
{
    /**
     * @var list<string>
     */
    private const PRESENT_ATTENDANCE_STATUSES = [
        'Present',
        'Late Arrival',
        'Left Early',
        'Virtual Attendance',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $this->validatedFilters($request);
        $canViewAttendance = $user->can('attendance.manage');
        if ($filters['report'] === 'attendance' && ! $canViewAttendance) {
            $filters['report'] = 'meetings';
        }

        $visibleMeetings = $user->visibleBoardMeetings();
        $meetings = $this->applyMeetingFilters(clone $visibleMeetings, $filters);
        $meetingIds = fn () => (clone $meetings)->select('board_meetings.id');
        $today = CarbonImmutable::today();

        $meetingStats = (clone $meetings)
            ->selectRaw('count(*) as total')
            ->selectRaw("coalesce(sum(case when status = 'Completed' then 1 else 0 end), 0) as completed")
            ->selectRaw("coalesce(sum(case when status = 'Cancelled' then 1 else 0 end), 0) as cancelled")
            ->selectRaw("coalesce(sum(case when status = 'Pending Approval' then 1 else 0 end), 0) as pending_approval")
            ->first();

        $upcomingQuery = $this->applyMeetingFilters(clone $visibleMeetings, $filters)
            ->whereDate('meeting_date', '>=', $today->toDateString())
            ->whereNotIn('status', ['Completed', 'Cancelled']);
        $upcomingCount = (clone $upcomingQuery)->count();
        $nextMeeting = (clone $upcomingQuery)
            ->with('committee:id,name')
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->first(['id', 'reference_number', 'title', 'meeting_date', 'start_time', 'committee_id']);
        $upcomingMeetings = (clone $upcomingQuery)
            ->with('committee:id,name')
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->limit(5)
            ->get(['id', 'reference_number', 'title', 'meeting_type', 'meeting_date', 'start_time', 'venue', 'status', 'committee_id']);

        $resolutionQuery = BoardResolution::query()->whereIn('meeting_id', $meetingIds());
        $resolutionStats = (clone $resolutionQuery)
            ->selectRaw('count(*) as total')
            ->selectRaw("coalesce(sum(case when status = 'Completed' then 1 else 0 end), 0) as completed")
            ->selectRaw("coalesce(sum(case when status = 'Approved' then 1 else 0 end), 0) as approved")
            ->selectRaw("coalesce(sum(case when status not in ('Completed', 'Cancelled') then 1 else 0 end), 0) as outstanding")
            ->selectRaw("coalesce(sum(case when status not in ('Completed', 'Cancelled') and target_completion_date < ? then 1 else 0 end), 0) as overdue", [$today->toDateString()])
            ->first();

        $actionQuery = ActionItem::query()->whereIn('meeting_id', $meetingIds());
        $actionStats = (clone $actionQuery)
            ->selectRaw('count(*) as total')
            ->selectRaw("coalesce(sum(case when status = 'Completed' then 1 else 0 end), 0) as completed")
            ->selectRaw("coalesce(sum(case when status not in ('Completed', 'Cancelled') then 1 else 0 end), 0) as outstanding")
            ->selectRaw("coalesce(sum(case when status not in ('Completed', 'Cancelled') and target_completion_date < ? then 1 else 0 end), 0) as overdue", [$today->toDateString()])
            ->selectRaw("coalesce(sum(case when status not in ('Completed', 'Cancelled') and target_completion_date between ? and ? then 1 else 0 end), 0) as due_soon", [$today->toDateString(), $today->addDays(7)->toDateString()])
            ->first();

        $meetingTotal = (int) ($meetingStats->total ?? 0);
        $meetingCompleted = (int) ($meetingStats->completed ?? 0);
        $previousTotal = $this->previousPeriodMeetingCount($user, $filters);

        $trend = $this->meetingTrend($visibleMeetings, $filters);
        $byStatus = (clone $meetings)
            ->selectRaw('status as label, count(*) as count')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->count])
            ->values();
        $byType = (clone $meetings)
            ->selectRaw('meeting_type as label, count(*) as count')
            ->groupBy('meeting_type')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->count])
            ->values();
        $byCommittee = DB::table('board_meetings')
            ->leftJoin('board_committees', 'board_committees.id', '=', 'board_meetings.committee_id')
            ->whereIn('board_meetings.id', $meetingIds())
            ->selectRaw("coalesce(board_committees.name, 'No committee assigned') as label")
            ->selectRaw('count(*) as total')
            ->selectRaw("coalesce(sum(case when board_meetings.status = 'Completed' then 1 else 0 end), 0) as completed")
            ->selectRaw("coalesce(sum(case when board_meetings.status not in ('Completed', 'Cancelled') then 1 else 0 end), 0) as outstanding")
            ->groupBy('board_meetings.committee_id', 'board_committees.name')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->label,
                'total' => (int) $row->total,
                'completed' => (int) $row->completed,
                'outstanding' => (int) $row->outstanding,
            ])
            ->values();

        $resolutionByStatus = (clone $resolutionQuery)
            ->selectRaw('status as label, count(*) as count')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->count])
            ->values();
        $actionByStatus = (clone $actionQuery)
            ->selectRaw('status as label, count(*) as count')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->count])
            ->values();

        $attendanceQuery = MeetingAttendance::query()->whereIn('meeting_id', $meetingIds());
        $attendanceStats = (clone $attendanceQuery)
            ->selectRaw('count(*) as recorded')
            ->selectRaw(
                'coalesce(sum(case when status in (?, ?, ?, ?) then 1 else 0 end), 0) as attended',
                self::PRESENT_ATTENDANCE_STATUSES,
            )
            ->selectRaw("coalesce(sum(case when status = 'Absent' then 1 else 0 end), 0) as absent")
            ->first();
        $attendanceTotal = (int) ($attendanceStats->recorded ?? 0);
        $attendanceByStatus = (clone $attendanceQuery)
            ->selectRaw('status as label, count(*) as count')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->count])
            ->values();

        $recentMeetings = $this->applyMeetingFilters(clone $visibleMeetings, $filters)
            ->with(['committee:id,name', 'chairperson:id,full_name'])
            ->orderByDesc('meeting_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'reference_number', 'title', 'meeting_type', 'meeting_date', 'status', 'committee_id', 'chairperson_id']);

        $reportStatuses = $this->reportStatusOptions($filters['report'], $meetingIds(), $canViewAttendance);
        $chairpersonOptions = $this->chairpersonOptions(clone $visibleMeetings);

        return Inertia::render('board/reports/index', [
            'filters' => $filters,
            'filterOptions' => [
                'meetingTypes' => (clone $visibleMeetings)->whereNotNull('meeting_type')->distinct()->orderBy('meeting_type')->pluck('meeting_type')->values(),
                'categories' => (clone $visibleMeetings)->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category')->values(),
                'meetingStatuses' => (clone $visibleMeetings)->whereNotNull('status')->distinct()->orderBy('status')->pluck('status')->values(),
                'committees' => BoardCommittee::query()
                    ->whereIn('id', (clone $visibleMeetings)->whereNotNull('committee_id')->select('committee_id'))
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'chairpersons' => $chairpersonOptions,
                'reportStatuses' => $reportStatuses,
            ],
            'canViewAttendance' => $canViewAttendance,
            'summary' => [
                'meetings' => [
                    'total' => $meetingTotal,
                    'completed' => $meetingCompleted,
                    'cancelled' => (int) ($meetingStats->cancelled ?? 0),
                    'completionRate' => $meetingTotal > 0 ? round($meetingCompleted / $meetingTotal * 100, 1) : null,
                    'previousTotal' => $previousTotal,
                    'changePercent' => $previousTotal !== null && $previousTotal > 0
                        ? round(($meetingTotal - $previousTotal) / $previousTotal * 100, 1)
                        : null,
                    'upcoming' => $upcomingCount,
                    'pendingApproval' => (int) ($meetingStats->pending_approval ?? 0),
                    'next' => $nextMeeting,
                ],
                'resolutions' => [
                    'total' => (int) ($resolutionStats->total ?? 0),
                    'completed' => (int) ($resolutionStats->completed ?? 0),
                    'approved' => (int) ($resolutionStats->approved ?? 0),
                    'outstanding' => (int) ($resolutionStats->outstanding ?? 0),
                    'overdue' => (int) ($resolutionStats->overdue ?? 0),
                    'byStatus' => $resolutionByStatus,
                ],
                'actions' => [
                    'total' => (int) ($actionStats->total ?? 0),
                    'completed' => (int) ($actionStats->completed ?? 0),
                    'outstanding' => (int) ($actionStats->outstanding ?? 0),
                    'overdue' => (int) ($actionStats->overdue ?? 0),
                    'dueSoon' => (int) ($actionStats->due_soon ?? 0),
                    'byStatus' => $actionByStatus,
                ],
                'attendance' => [
                    'recorded' => $attendanceTotal,
                    'attended' => (int) ($attendanceStats->attended ?? 0),
                    'absent' => (int) ($attendanceStats->absent ?? 0),
                    'rate' => $attendanceTotal > 0
                        ? round((int) $attendanceStats->attended / $attendanceTotal * 100, 1)
                        : null,
                    'byStatus' => $attendanceByStatus,
                ],
                'byStatus' => $byStatus,
                'byType' => $byType,
                'byCommittee' => $byCommittee,
                'trend' => $trend,
                'upcomingMeetings' => $upcomingMeetings,
                'recentMeetings' => $recentMeetings,
            ],
            'reportRows' => $this->reportRows($user, $filters, $canViewAttendance, $meetingIds()),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        $user = $request->user();
        $filters = $this->validatedFilters($request);
        $format = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'excel', 'pdf'])],
        ])['format'] ?? 'csv';
        $canViewAttendance = $user->can('attendance.manage');
        abort_if($filters['report'] === 'attendance' && ! $canViewAttendance, 403);

        $meetings = $this->applyMeetingFilters($user->visibleBoardMeetings(), $filters);
        $meetingIds = fn () => (clone $meetings)->select('board_meetings.id');
        $report = $filters['report'];

        $query = match ($report) {
            'resolutions' => $this->resolutionRows($filters, $meetingIds()),
            'actions' => $this->actionRows($filters, $meetingIds()),
            'attendance' => $this->attendanceRows($filters, $meetingIds()),
            default => $this->meetingRows($user, $filters),
        };

        $headers = match ($report) {
            'resolutions' => ['Reference', 'Resolution', 'Meeting reference', 'Meeting', 'Decision date', 'Responsible', 'Department', 'Target date', 'Status'],
            'actions' => ['Reference', 'Action', 'Meeting reference', 'Meeting', 'Responsible', 'Department', 'Priority', 'Target date', 'Status'],
            'attendance' => ['Meeting reference', 'Meeting', 'Meeting date', 'Member ID', 'Board member', 'Attendance status'],
            default => ['Reference', 'Meeting', 'Type', 'Category', 'Date', 'Status', 'Committee', 'Chairperson'],
        };

        if ($format === 'pdf') {
            $htmlRows = '';
            foreach ($query->limit(2000)->get() as $row) {
                $values = $this->exportRowValues($row, $report);
                $htmlRows .= '<tr><td>'.implode('</td><td>', array_map(
                    fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'),
                    $values,
                )).'</td></tr>';
            }

            $period = $filters['period'] === 'custom'
                ? "{$filters['from']} to {$filters['to']}"
                : str_replace('_', ' ', $filters['period']);
            $htmlHeaders = implode('', array_map(
                fn ($header) => '<th>'.htmlspecialchars($header, ENT_QUOTES, 'UTF-8').'</th>',
                $headers,
            ));

            $html = '<!doctype html><html><head><meta charset="utf-8"><title>Board '.$report.' report</title>'
                .'<style>@page{margin:14mm}body{font-family:Arial,sans-serif;color:#18343A;font-size:11px}header{border-bottom:3px solid #00515F;margin-bottom:16px;padding-bottom:10px}h1{color:#00515F;margin:0 0 4px}.meta{color:#718087;margin:4px 0}table{width:100%;border-collapse:collapse}th{background:#E8EEF0;color:#18343A;text-align:left}th,td{border:1px solid #DDE7EA;padding:6px;vertical-align:top}tbody tr:nth-child(even){background:#F7F9FA}@media print{.no-print{display:none}}</style></head><body>'
                .'<header><h1>Board Meeting '.ucfirst($report).' Report</h1><p class="meta">Reporting period: '.htmlspecialchars($period).'</p><p class="meta">Generated: '.htmlspecialchars(now()->format('Y-m-d H:i')).'</p></header>'
                .'<table><thead><tr>'.$htmlHeaders.'</tr></thead><tbody>'.$htmlRows.'</tbody></table>'
                .'<script>window.onload=()=>window.print()</script></body></html>';

            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Disposition' => 'inline; filename="board-'.$report.'-report.html"',
            ]);
        }

        if ($format === 'excel') {
            $htmlRows = '';
            foreach ($query->cursor() as $row) {
                $values = $this->exportRowValues($row, $report);
                $htmlRows .= '<tr><td>'.implode('</td><td>', array_map(
                    fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'),
                    $values,
                )).'</td></tr>';
            }
            $htmlHeaders = implode('', array_map(
                fn ($header) => '<th>'.htmlspecialchars($header, ENT_QUOTES, 'UTF-8').'</th>',
                $headers,
            ));
            $html = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8"></head><body><table><thead><tr>'.$htmlHeaders.'</tr></thead><tbody>'.$htmlRows.'</tbody></table></body></html>';

            return response()->streamDownload(function () use ($html): void {
                echo "\xEF\xBB\xBF".$html;
            }, 'board-'.$report.'-report.xls', ['Content-Type' => 'application/vnd.ms-excel']);
        }

        return response()->streamDownload(function () use ($query, $report, $headers): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the report export stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers);
            $query->chunk(500, function ($rows) use ($output, $report): void {
                foreach ($rows as $row) {
                    $values = $this->exportRowValues($row, $report);
                    fputcsv($output, $values);
                }
            });
            fclose($output);
        }, 'board-'.$report.'-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function exportRowValues(object $row, string $report): array
    {
        return match ($report) {
            'resolutions' => [
                $row->reference_number,
                $row->title,
                $row->meeting?->reference_number,
                $row->meeting?->title,
                $row->decision_date?->toDateString(),
                $row->responsibleUser?->name,
                $row->responsible_department,
                $row->target_completion_date?->toDateString(),
                $row->status,
            ],
            'actions' => [
                $row->reference_number,
                $row->description,
                $row->meeting?->reference_number,
                $row->meeting?->title,
                $row->responsibleUser?->name,
                $row->responsible_department,
                $row->priority,
                $row->target_completion_date?->toDateString(),
                $row->status,
            ],
            'attendance' => [
                $row->reference_number,
                $row->meeting_title,
                $row->meeting_date,
                $row->member_id,
                $row->full_name,
                $row->status,
            ],
            default => [
                $row->reference_number,
                $row->title,
                $row->meeting_type,
                $row->category,
                $row->meeting_date?->toDateString(),
                $row->status,
                $row->committee?->name,
                $row->chairperson?->full_name
                    ?? $row->chairpersons->pluck('name')->implode(', '),
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['all', 'today', 'week', 'month', 'quarter', 'year', 'last12', 'custom'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'meeting_type' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:100'],
            'committee_id' => ['nullable', 'integer', 'exists:board_committees,id'],
            'chairperson_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'board_member')),
            ],
            'report' => ['nullable', Rule::in(['meetings', 'resolutions', 'actions', 'attendance'])],
            'detail_status' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['date', 'title', 'status', 'name'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $period = $validated['period'] ?? ((! empty($validated['from']) || ! empty($validated['to'])) ? 'custom' : 'all');
        $today = CarbonImmutable::today();
        [$from, $to] = match ($period) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'week' => [$today->startOfWeek()->toDateString(), $today->endOfWeek()->toDateString()],
            'month' => [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()],
            'quarter' => [$today->startOfQuarter()->toDateString(), $today->endOfQuarter()->toDateString()],
            'year' => [$today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()],
            'last12' => [$today->subMonths(11)->startOfMonth()->toDateString(), $today->toDateString()],
            'custom' => [$validated['from'] ?? '', $validated['to'] ?? ''],
            default => ['', ''],
        };

        return [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'meeting_type' => $validated['meeting_type'] ?? '',
            'category' => $validated['category'] ?? '',
            'status' => $validated['status'] ?? '',
            'committee_id' => $validated['committee_id'] ?? '',
            'chairperson_id' => $validated['chairperson_id'] ?? '',
            'report' => $validated['report'] ?? 'meetings',
            'detail_status' => $validated['detail_status'] ?? '',
            'search' => trim($validated['search'] ?? ''),
            'sort' => $validated['sort'] ?? 'date',
            'direction' => $validated['direction'] ?? 'desc',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return EloquentBuilder<BoardMeeting>
     */
    private function applyMeetingFilters(EloquentBuilder $query, array $filters): EloquentBuilder
    {
        return $query
            ->when($filters['from'], fn ($query, $from) => $query->whereDate('meeting_date', '>=', $from))
            ->when($filters['to'], fn ($query, $to) => $query->whereDate('meeting_date', '<=', $to))
            ->when($filters['meeting_type'], fn ($query, $type) => $query->where('meeting_type', $type))
            ->when($filters['category'], fn ($query, $category) => $query->where('category', $category))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['committee_id'], fn ($query, $committeeId) => $query->where('committee_id', $committeeId))
            ->when($filters['chairperson_id'], function ($query, $chairpersonId): void {
                $query->where(function ($query) use ($chairpersonId): void {
                    $query->whereHas('chairpersons', fn ($query) => $query->where('users.id', $chairpersonId))
                        ->orWhereHas('chairperson', fn ($query) => $query->where('user_id', $chairpersonId));
                });
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from: string, to: string, label: string, total: int, scheduled: int, completed: int, cancelled: int}[]
     */
    private function meetingTrend(EloquentBuilder $visibleMeetings, array $filters): array
    {
        $today = CarbonImmutable::today();
        $start = $filters['from']
            ? CarbonImmutable::parse($filters['from'])->startOfMonth()
            : $today->subMonths(11)->startOfMonth();
        $end = $filters['to']
            ? CarbonImmutable::parse($filters['to'])->startOfMonth()
            : max($today->startOfMonth(), $start);

        $counts = $this->applyMeetingFilters(clone $visibleMeetings, $filters)
            ->whereBetween('meeting_date', [$start->toDateString(), $end->endOfMonth()->toDateString()])
            ->selectRaw('substr(meeting_date, 1, 7) as period, status, count(*) as count')
            ->groupBy('period', 'status')
            ->get();
        $grouped = [];
        foreach ($counts as $row) {
            $grouped[$row->period][$row->status] = (int) $row->count;
        }

        $trend = [];
        for ($month = $start; $month <= $end; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $statuses = $grouped[$key] ?? [];
            $trend[] = [
                'from' => $month->startOfMonth()->toDateString(),
                'to' => $month->endOfMonth()->toDateString(),
                'label' => $month->format('M y'),
                'total' => array_sum($statuses),
                'scheduled' => (int) ($statuses['Scheduled'] ?? 0),
                'completed' => (int) ($statuses['Completed'] ?? 0),
                'cancelled' => (int) ($statuses['Cancelled'] ?? 0),
            ];
        }

        return $trend;
    }

    private function previousPeriodMeetingCount(User $user, array $filters): ?int
    {
        if (! $filters['from'] || ! $filters['to']) {
            return null;
        }

        $start = CarbonImmutable::parse($filters['from']);
        $end = CarbonImmutable::parse($filters['to']);
        $days = $start->diffInDays($end) + 1;
        $previousFilters = $filters;
        $previousFilters['from'] = $start->subDays($days)->toDateString();
        $previousFilters['to'] = $start->subDay()->toDateString();

        return $this->applyMeetingFilters($user->visibleBoardMeetings(), $previousFilters)->count();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function reportRows(User $user, array $filters, bool $canViewAttendance, EloquentBuilder $meetingIds): LengthAwarePaginator
    {
        return match ($filters['report']) {
            'resolutions' => $this->resolutionRows($filters, $meetingIds)->paginate(15)->withQueryString(),
            'actions' => $this->actionRows($filters, $meetingIds)->paginate(15)->withQueryString(),
            'attendance' => $canViewAttendance
                ? $this->attendanceRows($filters, $meetingIds)->paginate(15)->withQueryString()
                : $this->meetingRows($user, $filters)->paginate(15)->withQueryString(),
            default => $this->meetingRows($user, $filters)->paginate(15)->withQueryString(),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return EloquentBuilder<BoardMeeting>
     */
    private function meetingRows(User $user, array $filters): EloquentBuilder
    {
        $query = $this->applyMeetingFilters($user->visibleBoardMeetings(), $filters)
            ->with([
                'committee:id,name',
                'chairperson:id,user_id,full_name',
                'chairperson.user:id,name',
                'chairpersons:id,name',
            ])
            ->when($filters['search'], fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%");
            }));

        $column = match ($filters['sort']) {
            'title' => 'title',
            'status' => 'status',
            default => 'meeting_date',
        };

        return $query->orderBy($column, $filters['direction'])->orderBy('id', 'desc');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  EloquentBuilder<BoardMeeting>  $meetingIds
     * @return EloquentBuilder<BoardResolution>
     */
    private function resolutionRows(array $filters, EloquentBuilder $meetingIds): EloquentBuilder
    {
        $query = BoardResolution::query()
            ->whereIn('meeting_id', $meetingIds->select('board_meetings.id'))
            ->with(['meeting:id,reference_number,title,meeting_date', 'responsibleUser:id,name'])
            ->when($filters['detail_status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'], fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhereHas('meeting', fn ($meeting) => $meeting->where('title', 'like', "%{$search}%"));
            }));

        $column = match ($filters['sort']) {
            'title' => 'title',
            'status' => 'status',
            default => 'decision_date',
        };

        return $query->orderBy($column, $filters['direction'])->orderBy('id', 'desc');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  EloquentBuilder<BoardMeeting>  $meetingIds
     * @return EloquentBuilder<ActionItem>
     */
    private function actionRows(array $filters, EloquentBuilder $meetingIds): EloquentBuilder
    {
        $query = ActionItem::query()
            ->whereIn('meeting_id', $meetingIds->select('board_meetings.id'))
            ->with(['meeting:id,reference_number,title,meeting_date', 'responsibleUser:id,name'])
            ->when($filters['detail_status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'], fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('description', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhereHas('meeting', fn ($meeting) => $meeting->where('title', 'like', "%{$search}%"));
            }));

        $column = match ($filters['sort']) {
            'title' => 'description',
            'status' => 'status',
            default => 'target_completion_date',
        };

        return $query->orderBy($column, $filters['direction'])->orderBy('id', 'desc');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  EloquentBuilder<BoardMeeting>  $meetingIds
     * @return QueryBuilder
     */
    private function attendanceRows(array $filters, EloquentBuilder $meetingIds): QueryBuilder
    {
        $query = DB::table('meeting_attendance')
            ->join('board_meetings', 'board_meetings.id', '=', 'meeting_attendance.meeting_id')
            ->join('board_members', 'board_members.id', '=', 'meeting_attendance.member_id')
            ->whereIn('meeting_attendance.meeting_id', $meetingIds->select('board_meetings.id'))
            ->when($filters['detail_status'], fn ($query, $status) => $query->where('meeting_attendance.status', $status))
            ->when($filters['search'], fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('board_members.full_name', 'like', "%{$search}%")
                    ->orWhere('board_members.member_id', 'like', "%{$search}%")
                    ->orWhere('board_meetings.title', 'like', "%{$search}%");
            }))
            ->select([
                'meeting_attendance.id',
                'meeting_attendance.status',
                'board_meetings.id as meeting_id',
                'board_meetings.reference_number',
                'board_meetings.title as meeting_title',
                'board_meetings.meeting_date',
                'board_members.member_id',
                'board_members.full_name',
            ]);

        return match ($filters['sort']) {
            'title', 'name' => $query->orderBy('board_members.full_name', $filters['direction']),
            'status' => $query->orderBy('meeting_attendance.status', $filters['direction']),
            default => $query->orderBy('board_meetings.meeting_date', $filters['direction']),
        };
    }

    /**
     * @param  EloquentBuilder<BoardMeeting>  $meetingIds
     * @return list<string>
     */
    private function reportStatusOptions(string $report, EloquentBuilder $meetingIds, bool $canViewAttendance): array
    {
        $statuses = match ($report) {
            'resolutions' => BoardResolution::query()->whereIn('meeting_id', $meetingIds->select('board_meetings.id'))->distinct()->orderBy('status')->pluck('status'),
            'actions' => ActionItem::query()->whereIn('meeting_id', $meetingIds->select('board_meetings.id'))->distinct()->orderBy('status')->pluck('status'),
            'attendance' => $canViewAttendance
                ? MeetingAttendance::query()->whereIn('meeting_id', $meetingIds->select('board_meetings.id'))->distinct()->orderBy('status')->pluck('status')
                : collect(),
            default => collect(),
        };

        return $statuses->map(fn ($status) => (string) $status)->values()->all();
    }

    /**
     * @param  EloquentBuilder<BoardMeeting>  $visibleMeetings
     * @return array<int, array{id: int, name: string}>
     */
    private function chairpersonOptions(EloquentBuilder $visibleMeetings): array
    {
        $meetingIds = (clone $visibleMeetings)->select('board_meetings.id');
        $pivotUserIds = DB::table('board_meeting_chairpersons')
            ->whereIn('meeting_id', $meetingIds)
            ->select('user_id');
        $legacyUserIds = BoardMember::query()
            ->whereIn(
                'id',
                (clone $visibleMeetings)->whereNotNull('chairperson_id')->select('chairperson_id'),
            )
            ->whereNotNull('user_id')
            ->select('user_id');

        return User::query()
            ->where(function ($query) use ($pivotUserIds, $legacyUserIds): void {
                $query->whereIn('id', $pivotUserIds)->orWhereIn('id', $legacyUserIds);
            })
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->all();
    }
}
