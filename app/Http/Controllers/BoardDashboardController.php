<?php

namespace App\Http\Controllers;

use App\Models\ActionItem;
use App\Models\BoardResolution;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BoardDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $today = CarbonImmutable::today();
        $user = $request->user();

        $visibleMeetings = fn () => $user->visibleBoardMeetings();
        $meetingIds = fn () => $visibleMeetings()->select('id');

        // Meeting activity over last 30 days
        $startDate = $today->copy()->subDays(29);
        $period = CarbonPeriod::create($startDate, $today);
        $activityData = [];
        foreach ($period as $date) {
            $activityData[$date->format('Y-m-d')] = 0;
        }
        $dailyCounts = $visibleMeetings()
            ->whereBetween('meeting_date', [$startDate, $today])
            ->selectRaw('meeting_date, count(*) as count')
            ->groupBy('meeting_date')
            ->pluck('count', 'meeting_date')
            ->map(fn ($count) => (int) $count)
            ->all();
        foreach ($dailyCounts as $date => $count) {
            $activityData[$date] = $count;
        }
        $activityChart = array_values(array_map(fn ($date) => [
            'date' => $date,
            'count' => $activityData[$date] ?? 0,
        ], array_keys($activityData)));

        // Meeting type distribution
        $typeDistribution = $visibleMeetings()
            ->selectRaw('meeting_type, count(*) as count')
            ->groupBy('meeting_type')
            ->orderByDesc('count')
            ->pluck('count', 'meeting_type')
            ->map(fn ($count) => (int) $count)
            ->all();

        $kpis = [
            'totalMeetings' => $visibleMeetings()->count(),
            'upcomingMeetings' => $visibleMeetings()->where('meeting_date', '>=', $today)->whereNotIn('status', ['Cancelled', 'Completed'])->count(),
            'completedMeetings' => $visibleMeetings()->where('status', 'Completed')->count(),
            'pendingMinutes' => $visibleMeetings()->where('status', 'Completed')->whereDoesntHave(
                'minutes',
                fn ($query) => $query->where('status', 'Approved'),
            )->count(),
            'pendingResolutions' => BoardResolution::whereIn('meeting_id', $meetingIds())->whereIn('status', ['Draft', 'Approved', 'Assigned', 'In Progress', 'On Hold'])->count(),
            'outstandingActions' => ActionItem::whereIn('meeting_id', $meetingIds())->whereNotIn('status', ['Completed', 'Cancelled'])->count(),
            'overdueActions' => ActionItem::whereIn('meeting_id', $meetingIds())->whereNotIn('status', ['Completed', 'Cancelled'])->whereDate('target_completion_date', '<', $today)->count(),
            'pendingApprovals' => $visibleMeetings()->where('status', 'Pending Approval')->count(),
            'meetingsThisMonth' => $visibleMeetings()->whereBetween('meeting_date', [$today->copy()->startOfMonth(), $today])->count(),
            'totalMembers' => $user->role === 'system_administrator' ? \App\Models\BoardMember::count() : null,
        ];

        $statusDistribution = $visibleMeetings()->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('count', 'status')
            ->map(fn ($count, $status) => ['name' => (string) $status, 'value' => (int) $count])
            ->values();

        $typeDistributionData = array_map(fn ($count, $type) => ['name' => (string) $type, 'value' => (int) $count], $typeDistribution, array_keys($typeDistribution));

        $upcoming = $visibleMeetings()->with(['chairperson', 'committee'])
            ->where('meeting_date', '>=', $today)
            ->whereNotIn('status', ['Cancelled', 'Completed'])
            ->orderBy('meeting_date')
            ->orderBy('start_time')
            ->limit(5)
            ->get();

        $recentlyCompleted = $visibleMeetings()->with(['chairperson'])
            ->where('status', 'Completed')
            ->latest('meeting_date')
            ->limit(5)
            ->get();

        $overdueActions = ActionItem::with(['meeting', 'responsibleUser'])
            ->whereIn('meeting_id', $meetingIds())
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->whereDate('target_completion_date', '<', $today)
            ->orderBy('target_completion_date')
            ->limit(5)
            ->get();

        $recentResolutions = BoardResolution::with(['meeting'])
            ->whereIn('meeting_id', $meetingIds())
            ->latest()
            ->limit(5)
            ->get();

        $role = $user->role;
        $canManageMeetings = $user->hasBoardPermission('meetings.manage') === true;
        $canManageMembers = $user->hasBoardPermission('roles.manage') === true;
        $canViewActions = $user->hasBoardPermission('actions.view') === true;
        $canViewResolutions = $user->hasBoardPermission('resolutions.view') === true;
        $canViewReports = $user->hasBoardPermission('reports.view') === true;
        $canViewNotifications = $user->hasBoardPermission('notifications.view') === true;

        return Inertia::render('dashboard', [
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $role,
                'department' => $user->department,
            ],
            'today' => $today->format('Y-m-d'),
            'currentDate' => $today->format('F d, Y'),
            'kpis' => $kpis,
            'statusDistribution' => $statusDistribution,
            'typeDistribution' => $typeDistributionData,
            'activityChart' => $activityChart,
            'upcomingMeetings' => $upcoming,
            'recentlyCompleted' => $recentlyCompleted,
            'overdueActions' => $overdueActions,
            'recentResolutions' => $recentResolutions,
            'permissions' => [
                'canManageMeetings' => $canManageMeetings,
                'canManageMembers' => $canManageMembers,
                'canViewActions' => $canViewActions,
                'canViewResolutions' => $canViewResolutions,
                'canViewReports' => $canViewReports,
                'canViewNotifications' => $canViewNotifications,
            ],
        ]);
    }
}
