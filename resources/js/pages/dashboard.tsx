import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    Clock3,
    CheckCircle2,
    FileText,
    Vote,
    FileCheck2,
    Users,
    Mail,
    LayoutGrid,
    ArrowRight,
    MoreHorizontal,
    ChevronsUpDown,
    Bell,
    ClipboardList,
} from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { dashboard } from '@/routes';

type StatusItem = { name: string; value: number };
type TypeItem = { name: string; value: number };
type ActivityItem = { date: string; count: number };
type Meeting = {
    id: number;
    title: string;
    meeting_date: string;
    start_time: string;
    end_time?: string | null;
    format: string;
    status: string;
    meeting_type: string;
    venue?: string | null;
    committee?: { name: string } | null;
};
type ActionItem = {
    id: number;
    description: string;
    target_completion_date: string;
    status: string;
    meeting?: { title: string } | null;
    responsibleUser?: { name: string } | null;
};
type Resolution = {
    id: number;
    title: string;
    reference_number: string;
    status: string;
    meeting?: { title: string } | null;
};
type Permissions = {
    canManageMeetings: boolean;
    canManageMembers: boolean;
    canViewActions: boolean;
    canViewResolutions: boolean;
    canViewReports: boolean;
    canViewNotifications: boolean;
};

type Props = {
    user: { name: string; email: string; avatar?: string | null | undefined; role: string; department?: string | null };
    today: string;
    currentDate: string;
    kpis: Record<string, number | null>;
    statusDistribution: StatusItem[];
    typeDistribution: TypeItem[];
    activityChart: ActivityItem[];
    upcomingMeetings: Meeting[];
    recentlyCompleted: Meeting[];
    overdueActions: ActionItem[];
    recentResolutions: Resolution[];
    permissions: Permissions;
};

const TEAL_DARK = '#00515F';
const CYAN = '#00ADC5';
const BG_LIGHT = '#F7F9FA';
const BORDER_VAL = '#E8EEF0';
const TEXT_MAIN = '#18343A';
const TEXT_SECONDARY = '#718087';

const STATUS_COLORS: Record<string, string> = {
    Draft: '#6B7280',
    'Pending Approval': CYAN,
    Scheduled: TEAL_DARK,
    'Invitations Sent': CYAN,
    'In Progress': CYAN,
    Completed: '#059669',
    Postponed: '#D97706',
    Cancelled: '#EF4444',
};

function ActivityChart({ data }: { data: ActivityItem[] }) {
    if (data.length === 0) return null;

    const maxCount = Math.max(1, ...data.map((d) => d.count));
    const width = 340;
    const height = 160;
    const padding = { top: 20, right: 20, bottom: 30, left: 40 };
    const chartWidth = width - padding.left - padding.right;
    const chartHeight = height - padding.top - padding.bottom;

    const points = data.map((d, i) => {
        const x = padding.left + (i / (data.length - 1)) * chartWidth;
        const y = padding.top + chartHeight - (d.count / maxCount) * chartHeight;
        return { x, y, count: d.count, date: d.date };
    });

    const areaPath = points
        .map((p, i) => (i === 0 ? `M ${p.x} ${p.y}` : `L ${p.x} ${p.y}`))
        .join(' ') +
        ` L ${padding.left + chartWidth} ${padding.top + chartHeight} L ${padding.left} ${padding.top + chartHeight} Z`;

    const linePath = points
        .map((p, i) => (i === 0 ? `M ${p.x} ${p.y}` : `L ${p.x} ${p.y}`))
        .join(' ');

    const labels = data.filter((_, i) => i % Math.max(1, Math.floor(data.length / 6)) === 0);

    return (
        <Card className="border-[#E8EEF0] shadow-sm">
            <CardHeader>
                <CardTitle className="text-base flex items-center gap-2">
                    <CalendarDays className="size-4" /> Meeting Activity (Last 30 Days)
                </CardTitle>
            </CardHeader>
            <CardContent className="p-4 pt-2">
                <svg width={width} height={height} className="mb-3" role="img" aria-label="Meeting activity chart">
                    <defs>
                        <linearGradient id="grad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor={CYAN} stopOpacity={0.3} />
                            <stop offset="100%" stopColor={CYAN} stopOpacity={0.05} />
                        </linearGradient>
                    </defs>
                    <path d={areaPath} fill="url(#grad)" />
                    <path d={linePath} fill="none" stroke={CYAN} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" />
                    {points.map((p) => (
                        <circle key={p.date} cx={p.x} cy={p.y} r={3} fill={CYAN} />
                    ))}
                </svg>
                <div className="flex items-end justify-between mt-1 px-2 text-xs text-[#718087]">
                    {labels.map((d) => (
                        <span key={d.date} className="text-center w-full">{new Date(d.date).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })}</span>
                    ))}
                </div>
                <div className="flex items-center justify-between mt-3 text-xs font-medium">
                    <span className="text-[#718087]">Max: {maxCount} meetings</span>
                    <span className={`text-[#00515F] font-bold`}>{data[data.length - 1]?.count || 0} today</span>
                </div>
            </CardContent>
        </Card>
    );
}

function DonutChart({ data, title, color }: { data: StatusItem[]; title: string; color: string }) {
    const total = data.reduce((sum, d) => sum + d.value, 0);
    if (total === 0) return null;

    const cx = 100;
    const cy = 100;
    const r = 80;
    const thickness = 16;

    const slices = data.map((d) => {
        const percentage = d.value / total;
        const angle = percentage * 360;
        const startAngle = -90;
        const endAngle = startAngle + angle;

        const startRad = (startAngle * Math.PI) / 180;
        const endRad = (endAngle * Math.PI) / 180;

        const x1 = cx + r * Math.cos(startRad);
        const y1 = cy + r * Math.sin(startRad);
        const x2 = cx + r * Math.cos(endRad);
        const y2 = cy + r * Math.sin(endRad);

        const largeArc = angle > 180 ? 1 : 0;

        return `
            <path d="M ${x1} ${y1} A ${r} ${r} 0 ${largeArc} 1 ${x2} ${y2}" 
                  fill="none" stroke="${STATUS_COLORS[d.name] || color}" strokeWidth="${thickness}" strokeLinecap="round" />
        `;
    }).join('');

    const centerValue = (
        <text x={cx} y={cy - 8} textAnchor="middle" fill={TEAL_DARK} fontSize="20" fontWeight="700">{total}</text>
    );
    const centerLabel = (
        <text x={cx} y={cy + 12} textAnchor="middle" fill={TEXT_SECONDARY} fontSize="12">{title}</text>
    );

    return (
        <Card className="border-[#E8EEF0] shadow-sm">
            <CardContent className="p-4 pt-2">
                <div className="flex items-center justify-center gap-6">
                    <svg width={200} height={200} viewBox="0 0 200 200" role="img" aria-label={`${title} chart`}>
                        <circle cx={cx} cy={cy} r={r} fill="none" stroke={BORDER_VAL} strokeWidth={thickness} />
                        {slices && <g>{slices}</g>}
                        {centerValue}
                        {centerLabel}
                    </svg>
                    <div className="space-y-1">
                        {data.slice(0, 4).map((d) => {
                            const percentage = total > 0 ? ((d.value / total) * 100).toFixed(1) : '0';
                            return (
                                <div key={d.name} className="flex items-center gap-2 text-sm">
                                    <span className="w-3 h-3 rounded-full" style={{ backgroundColor: STATUS_COLORS[d.name] || color }} />
                                    <span className="text-[#718087]">{d.name}</span>
                                    <span className="ml-auto text-[#18343A] font-medium">{d.value} ({percentage}%)</span>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}

function StatCard({ label, value, icon: Icon, color, subtitle }: { label: string; value: number | null; icon: any; color: string; subtitle?: string }) {
    return (
        <Card className="border-[#E8EEF0] shadow-sm hover:shadow-md transition-shadow duration-200">
            <CardContent className="p-5">
                <div className="flex items-start justify-between">
                    <div>
                        <p className="text-xs font-medium text-[#718087]">{label}</p>
                        <p className="mt-1.5 text-2xl font-bold text-[#18343A]">{value ?? 0}</p>
                        {subtitle && <p className="mt-1 text-xs text-[#718087]">{subtitle}</p>}
                    </div>
                    <div className="w-10 h-10 rounded-lg flex items-center justify-center" style={{ backgroundColor: color + '10', color }}>
                        <Icon className="size-5" />
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}

function MeetingCard({ meeting }: { meeting: Meeting }) {
    const date = new Date(meeting.meeting_date);
    const day = date.getDate();
    const month = date.toLocaleDateString(undefined, { month: 'short' }).toUpperCase();
    const weekday = date.toLocaleDateString(undefined, { weekday: 'short' });

    return (
        <Link href={`/board/meetings/${meeting.id}`} className="group flex items-center gap-4 p-3 rounded-lg border border-transparent hover:border-[#E8EEF0] hover:bg-[#F7F9FA] transition-all duration-200">
            <div className="flex flex-col items-center min-w-[56px]">
                <span className="text-2xl font-bold text-[#00515F] leading-none">{day}</span>
                <span className="text-[10px] font-semibold uppercase tracking-wider text-[#718087]">{month}</span>
                <span className="text-[10px] text-[#718087]">{weekday}</span>
            </div>
            <div className="flex-1 min-w-0">
                <p className="font-semibold text-[#18343A] leading-tight">{meeting.title}</p>
                <p className="mt-0.5 text-xs text-[#718087]">
                    {meeting.meeting_type} · {meeting.start_time}
                </p>
            </div>
            <Badge variant="outline" className={`border-[{STATUS_COLORS[meeting.status] || '#6B7280'}] text-[{STATUS_COLORS[meeting.status] || '#6B7280'}] bg-[{STATUS_COLORS[meeting.status] || '#6B7280'}]/10 text-xs`}>
                {meeting.status}
            </Badge>
            <ArrowRight className="size-4 text-[#718087] group-hover:text-[#00ADC5]" />
        </Link>
    );
}

function QuickAction({ icon: Icon, label, href, onClick }: { icon: any; label: string; href?: string; onClick?: () => void }) {
    const handleClick = (e: React.MouseEvent) => {
        e.preventDefault();
        if (href) {
            // Inertia navigation handled by Link, but we support onClick fallback
        }
        onClick?.();
    };

    return (
        <div className="flex items-center gap-3 p-3 rounded-lg border border-transparent hover:border-[#E8EEF0] hover:bg-[#F7F9FA] transition-all duration-200 cursor-pointer">
            <div className="w-9 h-9 rounded-lg flex items-center justify-center" style={{ backgroundColor: CYAN + '10', color: CYAN }}>
                <Icon className="size-4" />
            </div>
            {href ? (
                <Link href={href} className="flex flex-col gap-0.5">
                    <span className="text-sm font-medium text-[#18343A]">{label}</span>
                    <span className="text-[10px] text-[#718087]">View details</span>
                </Link>
            ) : (
                <div className="flex flex-col gap-0.5" onClick={handleClick} role="button" tabIndex={0}>
                    <span className="text-sm font-medium text-[#18343A]">{label}</span>
                    <span className="text-[10px] text-[#718087]">View details</span>
                </div>
            )}
        </div>
    );
}

export default function Dashboard({ user, today, currentDate, kpis, statusDistribution, typeDistribution, activityChart, upcomingMeetings, recentlyCompleted, overdueActions, recentResolutions, permissions }: Props) {
    const canManageMeetings = permissions.canManageMeetings;
    const canManageMembers = permissions.canManageMembers;
    const canViewActions = permissions.canViewActions;
    const canViewResolutions = permissions.canViewResolutions;
    const canViewReports = permissions.canViewReports;
    const canViewNotifications = permissions.canViewNotifications;

    return (
        <>
            <Head title="Dashboard – EEC Board Meeting Tracker" />
            <div className="min-h-[calc(100vh-4rem)] bg-[#F7F9FA] p-4 md:p-6">
                {/* Welcome Header */}
                <div className="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 mb-6">
                    <div className="flex flex-col">
                        <h1 className="text-2xl font-bold text-[#00515F]">Welcome back, {user.name}</h1>
                        <p className="mt-1 text-sm text-[#718087]">
                            {currentDate} · {user.role.replace('_', ' ').toUpperCase()}
                        </p>
                    </div>
                </div>
                {/* KPI Cards */}
                <div className="grid gap-4 mb-6 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6">
                    <StatCard label="Total Meetings" value={kpis.totalMeetings as number} icon={CalendarDays} color={TEAL_DARK} subtitle="All recorded meetings" />
                    <StatCard label="Upcoming" value={kpis.upcomingMeetings as number} icon={Clock3} color={CYAN} subtitle="Scheduled meetings ahead" />
                    <StatCard label="Completed" value={kpis.completedMeetings as number} icon={CheckCircle2} color="#059669" subtitle="Successfully concluded" />
                    <StatCard label="Pending Approval" value={kpis.pendingApprovals as number} icon={FileText} color={CYAN} subtitle="Awaiting your review" />
                    {canViewActions && (
                        <StatCard label="Outstanding Actions" value={kpis.outstandingActions as number} icon={Vote} color="#D97706" subtitle="Items requiring follow-up" />
                    )}
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Activity Chart (spans 6 columns on lg+) */}
                    <div className="lg:col-span-6 xl:col-span-6">
                        <ActivityChart data={activityChart} />
                    </div>

                    {/* Status Distribution Donut (spans 3 columns on lg+) */}
                    <div className="lg:col-span-3 xl:col-span-3">
                        <DonutChart data={statusDistribution} title="Meeting Status" color={TEAL_DARK} />
                    </div>

                    {/* Type Distribution Donut (spans 3 columns on lg+) */}
                    <div className="lg:col-span-3 xl:col-span-3">
                        <DonutChart data={typeDistribution} title="Meeting Type" color={CYAN} />
                    </div>
                </div>

                {/* Upcoming Meetings */}
                <div className="mt-6 grid gap-6 lg:grid-cols-12">
                    <div className="lg:col-span-8 xl:col-span-8">
                        <Card className="border-[#E8EEF0] shadow-sm">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base flex items-center gap-2">
                                    <Clock3 className="size-4" /> Upcoming Meetings
                                </CardTitle>
                                {upcomingMeetings.length > 0 && (
                                    <Link href="/board/meetings" className="text-xs font-medium text-[#00ADC5] hover:text-[#008FA3] underline underline-offset-2">
                                        View all
                                    </Link>
                                )}
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="divide-y divide-[{BORDER}]">
                                    {upcomingMeetings.length ? (
                                        upcomingMeetings.map((meeting) => (
                                            <MeetingCard key={meeting.id} meeting={meeting} />
                                        ))
                                    ) : (
                                        <div className="p-6 text-center">
                                            <CalendarDays className="mx-auto mb-3 size-8 text-[#E2E8F0]" />
                                            <p className="text-sm text-[#718087]">No upcoming meetings scheduled.</p>
                                            {canManageMeetings && (
                                                <Link
                                                    href="/board/meetings/create"
                                                    className="mt-4 inline-flex items-center gap-2 px-3 py-1.5 text-xs font-medium text-white bg-[#00515F] rounded-md hover:bg-[#003d47] transition-colors"
                                                >
                                                    <Plus className="size-3 mr-1" /> Schedule a Meeting
                                                </Link>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Quick Actions / Recent Activities */}
                    <div className="lg:col-span-4 xl:col-span-4">
                        <Card className="border-[#E8EEF0] shadow-sm">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base flex items-center gap-2">
                                    <MoreHorizontal className="size-4" /> Quick Actions
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="divide-y divide-[{BORDER}]">
                                    {canManageMeetings && (
                                        <QuickAction
                                            icon={CalendarDays}
                                            label="Schedule New Meeting"
                                            href="/board/meetings/create"
                                        />
                                    )}
                                    <QuickAction
                                        icon={LayoutGrid}
                                        label="View All Meetings"
                                        href="/board/meetings"
                                    />
                                    {canManageMembers && (
                                        <QuickAction
                                            icon={Users}
                                            label="Manage Board Members"
                                            href="/board/members"
                                        />
                                    )}
                                    {canViewResolutions && (
                                        <QuickAction
                                            icon={Vote}
                                            label="View Resolutions"
                                            href="/board/resolutions"
                                        />
                                    )}
                                    {canViewActions && (
                                        <QuickAction
                                            icon={ClipboardList}
                                            label="Manage Action Items"
                                            href="/board/actions"
                                        />
                                    )}
                                    {canViewReports && (
                                        <QuickAction
                                            icon={FileBarChart}
                                            label="View Reports"
                                            href="/board/reports"
                                        />
                                    )}
                                    {canViewNotifications && (
                                        <QuickAction
                                            icon={Bell}
                                            label="View Notifications"
                                            href="/board/notifications"
                                        />
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Recent Activities */}
                    <div className="mt-6 lg:col-span-4 xl:col-span-4">
                        <Card className="border-[#E8EEF0] shadow-sm">
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base flex items-center gap-2">
                                    <Mail className="size-4" /> Recent Activities
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="divide-y divide-[{BORDER}]">
                                    {recentlyCompleted.length ? (
                                        recentlyCompleted.map((meeting) => (
                                            <Link
                                                key={meeting.id}
                                                href={`/board/meetings/${meeting.id}`}
                                                className="flex items-center justify-between p-3"
                                            >
                                                <div>
                                                    <p className="text-sm font-medium text-[#18343A]">{meeting.title}</p>
                                                    <p className="text-xs text-[#718087]">{new Date(meeting.meeting_date).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })}</p>
                                                </div>
                                                <Badge variant="outline" className={`border-[#059669] text-[#059669] bg-[#059669]/10 text-xs`}>
                                                    Completed
                                                </Badge>
                                            </Link>
                                        ))
                                    ) : (
                                        <p className="p-6 text-center text-sm text-[#718087]">No recent activities.</p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
            </>
    );
}

function Plus(props: React.SVGProps<SVGSVGElement>) {
    return (
        <svg {...props} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
            <path d="M12 5v14M5 12h14" />
        </svg>
    );
}

function FileBarChart(props: React.SVGProps<SVGSVGElement>) {
    return (
        <svg {...props} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
            <polyline points="14 2 14 8 20 8" />
            <line x1="16" y1="13" x2="16" y2="18" />
            <line x1="18" y1="13" x2="18" y2="18" />
            <line x1="20" y1="13" x2="20" y2="18" />
        </svg>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
