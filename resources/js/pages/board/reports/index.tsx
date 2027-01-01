import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    CalendarDays,
    CheckCircle2,
    ClipboardList,
    Download,
    FileText,
    Printer,
    RotateCcw,
    Search,
    Users,
} from 'lucide-react';
import { FormEvent, useEffect, useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Filters = {
    period: string;
    from: string;
    to: string;
    meeting_type: string;
    category: string;
    status: string;
    committee_id: string;
    chairperson_id: string;
    report: 'meetings' | 'resolutions' | 'actions' | 'attendance';
    detail_status: string;
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
};

type NamedOption = { id: number; name: string };
type TrendPoint = {
    label: string;
    total: number;
    scheduled: number;
    completed: number;
    cancelled: number;
};
type CountGroup = { label: string; count: number };
type CommitteeGroup = { label: string; total: number; completed: number; outstanding: number };
type MeetingSummary = {
    total: number;
    completed: number;
    cancelled: number;
    completionRate: number | null;
    previousTotal: number | null;
    changePercent: number | null;
    upcoming: number;
    pendingApproval: number;
    next: UpcomingMeeting | null;
};
type UpcomingMeeting = {
    id: number;
    reference_number: string | null;
    title: string;
    meeting_type: string | null;
    meeting_date: string;
    start_time: string | null;
    venue: string | null;
    status: string;
    committee?: { id: number; name: string } | null;
};
type MeetingRow = {
    id: number;
    reference_number: string | null;
    title: string;
    meeting_type: string | null;
    category: string | null;
    meeting_date: string;
    status: string;
    committee?: { name: string } | null;
    chairperson?: { full_name: string; user?: { name: string } | null } | null;
    chairpersons?: Array<{ name: string }>;
};
type RelatedMeeting = { id: number; reference_number: string | null; title: string; meeting_date: string };
type ResolutionRow = {
    id: number;
    reference_number: string | null;
    title: string;
    decision_date: string | null;
    target_completion_date: string | null;
    status: string;
    responsibleUser?: { name: string } | null;
    responsible_department: string | null;
    meeting?: RelatedMeeting | null;
};
type ActionRow = {
    id: number;
    reference_number: string | null;
    description: string;
    target_completion_date: string | null;
    status: string;
    priority: string | null;
    responsibleUser?: { name: string } | null;
    responsible_department: string | null;
    meeting?: RelatedMeeting | null;
};
type AttendanceRow = {
    id: number;
    meeting_id: number;
    reference_number: string | null;
    meeting_title: string;
    meeting_date: string;
    member_id: string;
    full_name: string;
    status: string;
};
type ReportRow = MeetingRow | ResolutionRow | ActionRow | AttendanceRow;
type PageLink = { url: string | null; label: string; active: boolean };
type PageData = { data: ReportRow[]; links: PageLink[]; total: number; current_page: number; last_page: number };
type Props = {
    filters: Filters;
    filterOptions: {
        meetingTypes: string[];
        categories: string[];
        meetingStatuses: string[];
        committees: NamedOption[];
        chairpersons: NamedOption[];
        reportStatuses: string[];
    };
    canViewAttendance: boolean;
    summary: {
        meetings: MeetingSummary;
        resolutions: { total: number; completed: number; approved: number; outstanding: number; overdue: number; byStatus: CountGroup[] };
        actions: { total: number; completed: number; outstanding: number; overdue: number; dueSoon: number; byStatus: CountGroup[] };
        attendance: { recorded: number; attended: number; absent: number; rate: number | null; byStatus: CountGroup[] };
        byStatus: CountGroup[];
        byType: CountGroup[];
        byCommittee: CommitteeGroup[];
        trend: TrendPoint[];
        upcomingMeetings: UpcomingMeeting[];
        recentMeetings: MeetingRow[];
    };
    reportRows: PageData;
};

const palette = ['#00515F', '#00ADC5', '#71C8B9', '#F2A65A', '#8A83D6', '#E67575', '#86A557'];

function number(value: number): string {
    return new Intl.NumberFormat().format(value);
}

function dateLabel(value?: string | null): string {
    if (!value) return '—';
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    if (!year || !month || !day) return value;
    return new Date(year, month - 1, day).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
}

function shortTime(value?: string | null): string {
    if (!value) return '';
    const [hour, minute] = value.slice(0, 5).split(':').map(Number);
    if (Number.isNaN(hour) || Number.isNaN(minute)) return value;
    return new Date(2000, 0, 1, hour, minute).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
}

function display(value?: string | null): string {
    return value?.trim() || '—';
}

function queryParams(filters: Filters): Record<string, string> {
    const params: Record<string, string> = {};
    for (const [key, value] of Object.entries(filters)) {
        if (value !== '') params[key] = value;
    }
    return params;
}

function statusStyle(status: string): string {
    const value = status.toLowerCase();
    if (value.includes('complete') || value === 'approved' || value.includes('present')) return 'bg-emerald-50 text-emerald-700 ring-emerald-600/15';
    if (value.includes('cancel') || value.includes('absent') || value.includes('overdue')) return 'bg-rose-50 text-rose-700 ring-rose-600/15';
    if (value.includes('pending') || value.includes('progress') || value.includes('scheduled')) return 'bg-amber-50 text-amber-700 ring-amber-600/15';
    return 'bg-slate-100 text-slate-700 ring-slate-600/10';
}

function StatusPill({ status }: { status: string }) {
    return <span className={`inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset ${statusStyle(status)}`}>{status}</span>;
}

function MetricCard({
    icon: Icon,
    label,
    value,
    detail,
    accent,
    onClick,
}: {
    icon: typeof CalendarDays;
    label: string;
    value: string;
    detail: string;
    accent: string;
    onClick?: () => void;
}) {
    const content = (
        <Card className={`h-full border-slate-200 shadow-sm transition hover:shadow-md ${onClick ? 'cursor-pointer hover:border-slate-300' : ''}`}>
            <CardContent className="flex items-start justify-between gap-3 p-4 sm:p-5">
                <div className="min-w-0">
                    <p className="text-sm font-medium text-slate-500">{label}</p>
                    <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">{value}</p>
                    <p className="mt-1 truncate text-xs text-slate-500">{detail}</p>
                </div>
                <span className={`rounded-xl p-2.5 ${accent}`}><Icon className="size-5" /></span>
            </CardContent>
        </Card>
    );
    return onClick ? <button className="text-left" onClick={onClick} type="button">{content}</button> : content;
}

function DonutChart({ title, groups }: { title: string; groups: CountGroup[] }) {
    const total = groups.reduce((sum, group) => sum + group.count, 0);
    const circumference = 2 * Math.PI * 43;
    let offset = 0;
    const segments = groups.filter((group) => group.count > 0).map((group, index) => {
        const length = total ? (group.count / total) * circumference : 0;
        const segment = { ...group, color: palette[index % palette.length], length, offset };
        offset += length;
        return segment;
    });

    return (
        <Card className="h-full border-slate-200 shadow-sm">
            <CardHeader className="pb-2"><CardTitle className="text-base font-semibold">{title}</CardTitle></CardHeader>
            <CardContent className="flex flex-col items-center gap-5 pt-1 sm:flex-row sm:items-center">
                <div className="relative size-36 shrink-0">
                    <svg viewBox="0 0 100 100" className="size-full -rotate-90">
                        <circle cx="50" cy="50" r="43" fill="none" stroke="#E8EEF0" strokeWidth="12" />
                        {segments.map((segment) => (
                            <circle
                                key={segment.label}
                                cx="50"
                                cy="50"
                                r="43"
                                fill="none"
                                stroke={segment.color}
                                strokeWidth="12"
                                strokeDasharray={`${segment.length} ${circumference - segment.length}`}
                                strokeDashoffset={-segment.offset}
                            >
                                <title>{`${segment.label}: ${number(segment.count)} (${total ? Math.round(segment.count / total * 100) : 0}%)`}</title>
                            </circle>
                        ))}
                    </svg>
                    <div className="absolute inset-0 flex flex-col items-center justify-center">
                        <span className="text-2xl font-semibold text-slate-900">{number(total)}</span>
                        <span className="text-xs text-slate-500">records</span>
                    </div>
                </div>
                <div className="w-full space-y-2.5">
                    {segments.length ? segments.map((segment) => (
                        <div key={segment.label} className="flex items-center justify-between gap-3 text-sm">
                            <span className="flex min-w-0 items-center gap-2 text-slate-600">
                                <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: segment.color }} />
                                <span className="truncate">{segment.label}</span>
                            </span>
                            <span className="font-medium tabular-nums text-slate-800">{number(segment.count)}</span>
                        </div>
                    )) : <p className="text-sm text-slate-500">No records for this period.</p>}
                </div>
            </CardContent>
        </Card>
    );
}

function TrendChart({ points }: { points: TrendPoint[] }) {
    const width = 600;
    const height = 190;
    const max = Math.max(1, ...points.flatMap((point) => [point.scheduled, point.completed, point.cancelled]));
    const series = [
        { key: 'scheduled' as const, label: 'Scheduled', color: '#00ADC5' },
        { key: 'completed' as const, label: 'Completed', color: '#00515F' },
        { key: 'cancelled' as const, label: 'Cancelled', color: '#E67575' },
    ];
    const pointFor = (index: number, value: number) => ({
        x: points.length > 1 ? 18 + index * ((width - 36) / (points.length - 1)) : width / 2,
        y: height - 20 - (value / max) * (height - 42),
    });

    return (
        <Card className="border-slate-200 shadow-sm">
            <CardHeader className="flex flex-row items-start justify-between gap-3 pb-0">
                <div><CardTitle className="text-base font-semibold">Meeting activity</CardTitle><p className="mt-1 text-xs text-slate-500">Monthly scheduled, completed and cancelled meetings</p></div>
                <CalendarDays className="size-5 text-[#00515F]" />
            </CardHeader>
            <CardContent className="pt-4">
                {points.length ? (
                    <>
                        <div className="w-full overflow-hidden">
                            <svg viewBox={`0 0 ${width} ${height}`} className="h-52 w-full overflow-visible" role="img" aria-label="Monthly meeting activity line chart">
                                {[0, 1, 2, 3].map((line) => {
                                    const y = 16 + line * ((height - 36) / 3);
                                    return <line key={line} x1="0" x2={width} y1={y} y2={y} stroke="#E8EEF0" strokeDasharray="4 5" />;
                                })}
                                {series.map((item) => {
                                    const coordinates = points.map((point, index) => pointFor(index, point[item.key]));
                                    return (
                                        <g key={item.key}>
                                            <polyline points={coordinates.map((point) => `${point.x},${point.y}`).join(' ')} fill="none" stroke={item.color} strokeWidth="3" strokeLinejoin="round" strokeLinecap="round" />
                                            {coordinates.map((point, index) => (
                                                <circle key={`${item.key}-${index}`} cx={point.x} cy={point.y} r="3" fill="white" stroke={item.color} strokeWidth="2">
                                                    <title>{`${points[index].label}: ${number(points[index][item.key])} ${item.label.toLowerCase()} meetings`}</title>
                                                </circle>
                                            ))}
                                        </g>
                                    );
                                })}
                            </svg>
                        </div>
                        <div className="mt-1 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap gap-x-4 gap-y-2">
                                {series.map((item) => <span key={item.key} className="inline-flex items-center gap-2 text-xs text-slate-600"><span className="h-0.5 w-4 rounded" style={{ backgroundColor: item.color }} />{item.label}</span>)}
                            </div>
                            <div className="flex gap-2 text-xs text-slate-500"><span>{points[0].label}</span>{points.length > 1 && <span>— {points[points.length - 1].label}</span>}</div>
                        </div>
                    </>
                ) : <p className="py-12 text-center text-sm text-slate-500">No meeting activity in this reporting period.</p>}
            </CardContent>
        </Card>
    );
}

function CommitteeChart({ groups }: { groups: CommitteeGroup[] }) {
    const max = Math.max(1, ...groups.map((group) => group.total));
    return (
        <Card className="h-full border-slate-200 shadow-sm">
            <CardHeader className="pb-2"><CardTitle className="text-base font-semibold">Meetings by committee</CardTitle></CardHeader>
            <CardContent className="space-y-4 pt-2">
                {groups.length ? groups.map((group) => (
                    <div key={group.label}>
                        <div className="mb-1.5 flex items-center justify-between gap-3 text-sm">
                            <span className="truncate text-slate-600">{group.label}</span>
                            <span className="shrink-0 font-medium tabular-nums text-slate-800">{number(group.total)}</span>
                        </div>
                        <div className="flex h-2 overflow-hidden rounded-full bg-slate-100" title={`${group.completed} completed, ${group.outstanding} outstanding, ${group.total} total`}>
                            <span className="bg-[#00515F]" style={{ width: `${(group.completed / max) * 100}%` }} />
                            <span className="bg-[#00ADC5]" style={{ width: `${(Math.max(0, group.total - group.completed) / max) * 100}%` }} />
                        </div>
                    </div>
                )) : <p className="py-8 text-center text-sm text-slate-500">No committee meeting records.</p>}
                <div className="flex gap-4 border-t pt-3 text-xs text-slate-500">
                    <span className="inline-flex items-center gap-1.5"><i className="size-2 rounded-full bg-[#00515F]" />Completed</span>
                    <span className="inline-flex items-center gap-1.5"><i className="size-2 rounded-full bg-[#00ADC5]" />Other status</span>
                </div>
            </CardContent>
        </Card>
    );
}

export default function BoardReports(props: Props) {
    const { filters, filterOptions, summary, reportRows, canViewAttendance } = props;
    const [draft, setDraft] = useState(filters);

    useEffect(() => setDraft(filters), [filters]);

    const navigate = (next: Filters) => {
        const params = queryParams(next);
        router.get('/board/reports', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        navigate(draft);
    };

    const changeReport = (report: Filters['report']) => {
        const next = { ...draft, report, detail_status: '', search: '' };
        setDraft(next);
        navigate(next);
    };

    const exportUrl = useMemo(() => {
        const params = new URLSearchParams(queryParams(filters));
        params.delete('page');
        return `/board/reports/export?${params.toString()}&format=csv`;
    }, [filters]);

    const excelExportUrl = useMemo(() => {
        const params = new URLSearchParams(queryParams(filters));
        params.delete('page');
        return `/board/reports/export?${params.toString()}&format=excel`;
    }, [filters]);

    const pdfExportUrl = useMemo(() => {
        const params = new URLSearchParams(queryParams(filters));
        params.delete('page');
        return `/board/reports/export?${params.toString()}&format=pdf`;
    }, [filters]);

    const setField = (field: keyof Filters, value: string) => setDraft((current) => ({ ...current, [field]: value }));
    const sortBy = (field: string) => {
        const direction = filters.sort === field && filters.direction === 'asc' ? 'desc' : 'asc';
        navigate({ ...filters, sort: field, direction });
    };

    const metricCards = [
        {
            icon: CalendarDays,
            label: 'Meetings',
            value: number(summary.meetings.total),
            detail: `${number(summary.meetings.upcoming)} upcoming · ${summary.meetings.completionRate === null ? 'No completion data' : `${summary.meetings.completionRate}% completed`}`,
            accent: 'bg-cyan-50 text-cyan-700',
            onClick: () => navigate({ ...filters, report: 'meetings', status: '', detail_status: '', search: '' }),
        },
        {
            icon: CheckCircle2,
            label: 'Resolutions',
            value: number(summary.resolutions.total),
            detail: `${number(summary.resolutions.completed)} completed · ${number(summary.resolutions.outstanding)} outstanding`,
            accent: 'bg-emerald-50 text-emerald-700',
            onClick: () => changeReport('resolutions'),
        },
        {
            icon: ClipboardList,
            label: 'Action items',
            value: number(summary.actions.total),
            detail: `${number(summary.actions.outstanding)} outstanding · ${number(summary.actions.overdue)} overdue`,
            accent: 'bg-amber-50 text-amber-700',
            onClick: () => changeReport('actions'),
        },
        {
            icon: AlertTriangle,
            label: 'Pending approval',
            value: number(summary.meetings.pendingApproval),
            detail: `${number(summary.meetings.cancelled)} cancelled in period`,
            accent: 'bg-orange-50 text-orange-700',
            onClick: () => {
                const next = { ...filters, report: 'meetings' as const, status: 'Pending Approval' };
                setDraft(next);
                navigate(next);
            },
        },
        {
            icon: Users,
            label: 'Attendance recorded',
            value: number(summary.attendance.recorded),
            detail: summary.attendance.rate === null ? 'Recorded entries · no attendance rate' : `${summary.attendance.rate}% attended rate`,
            accent: 'bg-violet-50 text-violet-700',
            onClick: canViewAttendance ? () => changeReport('attendance') : undefined,
        },
    ];

    const reportTabs: Array<{ key: Filters['report']; label: string }> = [
        { key: 'meetings', label: 'Meetings' },
        { key: 'resolutions', label: 'Resolutions' },
        { key: 'actions', label: 'Action items' },
        ...(canViewAttendance ? [{ key: 'attendance' as const, label: 'Attendance' }] : []),
    ];

    return (
        <>
            <Head title="Governance Reports" />
            <style>{`
                @page { margin: 14mm; }
                @media print {
                    body * { visibility: hidden !important; }
                    #report-print-area, #report-print-area * { visibility: visible !important; }
                    #report-print-area { position: absolute !important; left: 0 !important; top: 0 !important; width: 100% !important; padding: 0 !important; }
                    .report-no-print { display: none !important; }
                    #report-print-area .shadow-sm, #report-print-area .shadow-md { box-shadow: none !important; }
                    #report-print-area .overflow-x-auto { overflow: visible !important; }
                    #report-print-area table { min-width: 100% !important; font-size: 9pt !important; }
                    #report-print-area a { color: inherit !important; text-decoration: none !important; }
                }
            `}</style>
            <div id="report-print-area" className="space-y-6 p-4 md:p-6">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-[#00ADC5]">Board governance</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight text-[#00515F] md:text-3xl">Board Meeting Reports &amp; Analytics</h1>
                        <p className="mt-1 max-w-2xl text-sm text-slate-500">Comprehensive insights into board meetings, governance performance, resolutions and organizational activities.</p>
                        <p className="mt-2 text-xs font-medium text-slate-500">
                            Reporting date: {new Date().toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' })}
                            <span className="mx-2">·</span>
                            Period: {filters.period === 'all' ? 'All time' : filters.period === 'custom' ? `${dateLabel(filters.from)} – ${dateLabel(filters.to)}` : filters.period}
                        </p>
                    </div>
                    <div className="report-no-print flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => window.print()}><Printer className="mr-2 size-4" />Print / Save PDF</Button>
                        <Button variant="outline" asChild><a href={pdfExportUrl} target="_blank" rel="noreferrer"><FileText className="mr-2 size-4" />Export PDF</a></Button>
                        <Button asChild className="bg-[#00515F] hover:bg-[#003e49]"><a href={excelExportUrl}><Download className="mr-2 size-4" />Export Excel</a></Button>
                        <span className="sr-only"><a href={exportUrl}>CSV export</a></span>
                    </div>
                </header>

                <Card className="report-no-print border-slate-200 shadow-sm">
                    <CardContent className="p-4">
                        <form onSubmit={applyFilters} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                            <label className="text-xs font-medium text-slate-600">Reporting period
                                <select value={draft.period} onChange={(event) => setField('period', event.target.value)} className="mt-1.5 h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                                    <option value="all">All time</option><option value="today">Today</option><option value="week">This week</option><option value="month">This month</option><option value="quarter">This quarter</option><option value="year">This year</option><option value="last12">Last 12 months</option><option value="custom">Custom range</option>
                                </select>
                            </label>
                            <label className="text-xs font-medium text-slate-600">From
                                <Input className="mt-1.5" type="date" disabled={draft.period !== 'custom'} value={draft.from} onChange={(event) => setField('from', event.target.value)} />
                            </label>
                            <label className="text-xs font-medium text-slate-600">To
                                <Input className="mt-1.5" type="date" disabled={draft.period !== 'custom'} value={draft.to} onChange={(event) => setField('to', event.target.value)} />
                            </label>
                            <label className="text-xs font-medium text-slate-600">Meeting type
                                <select value={draft.meeting_type} onChange={(event) => setField('meeting_type', event.target.value)} className="mt-1.5 h-10 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">All types</option>{filterOptions.meetingTypes.map((option) => <option key={option} value={option}>{option}</option>)}</select>
                            </label>
                            <label className="text-xs font-medium text-slate-600">Category
                                <select value={draft.category} onChange={(event) => setField('category', event.target.value)} className="mt-1.5 h-10 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">All categories</option>{filterOptions.categories.map((option) => <option key={option} value={option}>{option}</option>)}</select>
                            </label>
                            <label className="text-xs font-medium text-slate-600">Committee
                                <select value={draft.committee_id} onChange={(event) => setField('committee_id', event.target.value)} className="mt-1.5 h-10 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">All committees</option>{filterOptions.committees.map((option) => <option key={option.id} value={option.id}>{option.name}</option>)}</select>
                            </label>
                            <div className="flex items-end gap-2">
                                <Button type="submit" className="flex-1 bg-[#00515F] hover:bg-[#003e49]">Apply filters</Button>
                                <Button type="button" variant="outline" size="icon" aria-label="Reset filters" title="Reset filters" onClick={() => {
                                    const reset: Filters = { ...filters, period: 'all', from: '', to: '', meeting_type: '', category: '', status: '', committee_id: '', chairperson_id: '', report: 'meetings', detail_status: '', search: '', sort: 'date', direction: 'desc' };
                                    setDraft(reset);
                                    navigate(reset);
                                }}><RotateCcw className="size-4" /></Button>
                            </div>
                            <label className="text-xs font-medium text-slate-600 sm:col-span-2 lg:col-span-4 xl:col-span-3">Meeting status
                                <select value={draft.status} onChange={(event) => setField('status', event.target.value)} className="mt-1.5 h-10 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">All statuses</option>{filterOptions.meetingStatuses.map((option) => <option key={option} value={option}>{option}</option>)}</select>
                            </label>
                            <label className="text-xs font-medium text-slate-600 sm:col-span-2 lg:col-span-4 xl:col-span-4">Chairperson
                                <select value={draft.chairperson_id} onChange={(event) => setField('chairperson_id', event.target.value)} className="mt-1.5 h-10 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">All chairpersons</option>{filterOptions.chairpersons.map((option) => <option key={option.id} value={option.id}>{option.name}</option>)}</select>
                            </label>
                        </form>
                    </CardContent>
                </Card>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-label="Governance key metrics">
                    {metricCards.map((metric) => <MetricCard key={metric.label} {...metric} />)}
                </section>

                <section className="grid gap-4 xl:grid-cols-5">
                    <div className="xl:col-span-3"><TrendChart points={summary.trend} /></div>
                    <div className="xl:col-span-2"><DonutChart title="Meeting status distribution" groups={summary.byStatus} /></div>
                </section>

                <section className="grid gap-4 lg:grid-cols-2">
                    <CommitteeChart groups={summary.byCommittee} />
                    <Card className="border-slate-200 shadow-sm">
                        <CardHeader className="pb-2"><CardTitle className="text-base font-semibold">Delivery overview</CardTitle><p className="text-xs text-slate-500">Current governance work linked to meetings in this period</p></CardHeader>
                        <CardContent className="grid gap-3 sm:grid-cols-2">
                            <div className="rounded-lg bg-slate-50 p-4"><p className="text-sm font-medium text-slate-700">Resolutions</p><p className="mt-2 text-2xl font-semibold text-[#00515F]">{number(summary.resolutions.completed)} <span className="text-sm font-normal text-slate-500">/ {number(summary.resolutions.total)} completed</span></p><p className="mt-1 text-xs text-slate-500">{number(summary.resolutions.outstanding)} outstanding · {number(summary.resolutions.overdue)} overdue</p></div>
                            <div className="rounded-lg bg-slate-50 p-4"><p className="text-sm font-medium text-slate-700">Action items</p><p className="mt-2 text-2xl font-semibold text-[#00515F]">{number(summary.actions.completed)} <span className="text-sm font-normal text-slate-500">/ {number(summary.actions.total)} completed</span></p><p className="mt-1 text-xs text-slate-500">{number(summary.actions.outstanding)} outstanding · {number(summary.actions.dueSoon)} due within 7 days</p></div>
                            <div className="rounded-lg bg-slate-50 p-4 sm:col-span-2"><div className="flex items-center justify-between gap-4"><div><p className="text-sm font-medium text-slate-700">Recorded attendance</p><p className="mt-1 text-xs text-slate-500">{number(summary.attendance.attended)} attended · {number(summary.attendance.absent)} absent · {number(summary.attendance.recorded)} total entries</p></div><p className="text-2xl font-semibold text-[#00515F]">{summary.attendance.rate === null ? '—' : `${summary.attendance.rate}%`}</p></div></div>
                        </CardContent>
                    </Card>
                </section>

                <section className="grid gap-4 lg:grid-cols-2">
                    <DonutChart title="Meeting types" groups={summary.byType} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <DonutChart title="Resolution status" groups={summary.resolutions.byStatus} />
                        <DonutChart title="Action item status" groups={summary.actions.byStatus} />
                    </div>
                </section>

                <section className="grid gap-4 lg:grid-cols-2">
                    <Card className="border-slate-200 shadow-sm">
                        <CardHeader className="flex flex-row items-center justify-between pb-2"><div><CardTitle className="text-base font-semibold">Upcoming meetings</CardTitle><p className="mt-1 text-xs text-slate-500">{number(summary.meetings.upcoming)} scheduled in this period</p></div><CalendarDays className="size-5 text-[#00515F]" /></CardHeader>
                        <CardContent className="divide-y pt-0">
                            {summary.upcomingMeetings.length ? summary.upcomingMeetings.map((meeting) => (
                                <Link key={meeting.id} href={`/board/meetings/${meeting.id}`} className="flex items-center justify-between gap-3 py-3 hover:bg-slate-50">
                                    <div className="min-w-0"><p className="truncate text-sm font-medium text-slate-800">{meeting.title}</p><p className="mt-1 truncate text-xs text-slate-500">{display(meeting.reference_number)} · {meeting.committee?.name ?? display(meeting.meeting_type)}</p><p className="mt-1 text-xs text-slate-500">{display(meeting.venue)}{meeting.start_time ? ` · ${shortTime(meeting.start_time)}` : ''}</p></div>
                                    <div className="shrink-0 text-right"><p className="text-sm font-medium text-[#00515F]">{dateLabel(meeting.meeting_date)}</p><StatusPill status={meeting.status} /></div>
                                </Link>
                            )) : <p className="py-8 text-center text-sm text-slate-500">No upcoming meetings found for these filters.</p>}
                        </CardContent>
                    </Card>
                    <Card className="border-slate-200 shadow-sm">
                        <CardHeader className="flex flex-row items-center justify-between pb-2"><div><CardTitle className="text-base font-semibold">Recent meetings</CardTitle><p className="mt-1 text-xs text-slate-500">Most recently scheduled records in this period</p></div><FileText className="size-5 text-[#00515F]" /></CardHeader>
                        <CardContent className="divide-y pt-0">
                            {summary.recentMeetings.length ? summary.recentMeetings.map((meeting) => (
                                <Link key={meeting.id} href={`/board/meetings/${meeting.id}`} className="flex items-center justify-between gap-3 py-3 hover:bg-slate-50">
                                    <div className="min-w-0"><p className="truncate text-sm font-medium text-slate-800">{meeting.title}</p><p className="mt-1 truncate text-xs text-slate-500">{display(meeting.reference_number)} · {meeting.committee?.name ?? display(meeting.meeting_type)}</p></div>
                                    <div className="shrink-0 text-right"><p className="mb-1 text-xs text-slate-500">{dateLabel(meeting.meeting_date)}</p><StatusPill status={meeting.status} /></div>
                                </Link>
                            )) : <p className="py-8 text-center text-sm text-slate-500">No meetings found for these filters.</p>}
                        </CardContent>
                    </Card>
                </section>

                <section className="space-y-3">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#00ADC5]">Detailed registers</p>
                        <h2 className="mt-1 text-xl font-semibold text-[#00515F]">Explore report records</h2>
                    </div>
                    <Card className="overflow-hidden border-slate-200 shadow-sm">
                        <div className="report-no-print flex flex-col justify-between gap-3 border-b px-4 pt-4 sm:flex-row sm:items-center">
                            <div className="flex gap-1 overflow-x-auto">
                                {reportTabs.map((tab) => <button key={tab.key} type="button" onClick={() => changeReport(tab.key)} className={`whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium transition ${filters.report === tab.key ? 'border-[#00515F] text-[#00515F]' : 'border-transparent text-slate-500 hover:text-slate-800'}`}>{tab.label}</button>)}
                            </div>
                            <form onSubmit={(event) => { event.preventDefault(); navigate({ ...draft, report: filters.report }); }} className="flex flex-wrap items-center gap-2 pb-3 sm:pb-2">
                                {filters.report !== 'meetings' && <select aria-label="Filter by record status" value={draft.detail_status} onChange={(event) => setField('detail_status', event.target.value)} className="h-9 rounded-md border border-input bg-background px-2 text-sm"><option value="">All statuses</option>{filterOptions.reportStatuses.map((status) => <option key={status} value={status}>{status}</option>)}</select>}
                                <div className="relative"><Search className="absolute left-2.5 top-2.5 size-4 text-slate-400" /><Input value={draft.search} onChange={(event) => setField('search', event.target.value)} className="h-9 w-48 pl-8" placeholder={`Search ${filters.report}...`} aria-label={`Search ${filters.report}`} /></div>
                                <Button type="submit" size="sm" variant="outline">Search</Button>
                            </form>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-left text-sm">
                                <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                                    {filters.report === 'meetings' && <tr><SortHeader label="Reference" field="title" filters={filters} onSort={sortBy} /><SortHeader label="Meeting" field="title" filters={filters} onSort={sortBy} /><th className="px-4 py-3">Type</th><SortHeader label="Date" field="date" filters={filters} onSort={sortBy} /><th className="px-4 py-3">Committee</th><SortHeader label="Status" field="status" filters={filters} onSort={sortBy} /></tr>}
                                    {filters.report === 'resolutions' && <tr><th className="px-4 py-3">Reference</th><SortHeader label="Resolution" field="title" filters={filters} onSort={sortBy} /><th className="px-4 py-3">Meeting</th><SortHeader label="Decision date" field="date" filters={filters} onSort={sortBy} /><th className="px-4 py-3">Responsible</th><SortHeader label="Status" field="status" filters={filters} onSort={sortBy} /></tr>}
                                    {filters.report === 'actions' && <tr><th className="px-4 py-3">Reference</th><SortHeader label="Action item" field="title" filters={filters} onSort={sortBy} /><th className="px-4 py-3">Meeting</th><th className="px-4 py-3">Responsible</th><SortHeader label="Target date" field="date" filters={filters} onSort={sortBy} /><SortHeader label="Status" field="status" filters={filters} onSort={sortBy} /></tr>}
                                    {filters.report === 'attendance' && <tr><th className="px-4 py-3">Meeting</th><SortHeader label="Board member" field="name" filters={filters} onSort={sortBy} /><th className="px-4 py-3">Member ID</th><SortHeader label="Date" field="date" filters={filters} onSort={sortBy} /><SortHeader label="Attendance" field="status" filters={filters} onSort={sortBy} /></tr>}
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {reportRows.data.map((row) => <ReportTableRow key={`${filters.report}-${row.id}`} row={row} report={filters.report} />)}
                                    {!reportRows.data.length && <tr><td className="px-4 py-12 text-center text-slate-500" colSpan={6}>No records match the selected filters.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                        <div className="flex flex-col gap-3 border-t px-4 py-3 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                            <p>Showing {reportRows.data.length ? number((reportRows.current_page - 1) * 15 + 1) : 0}–{number((reportRows.current_page - 1) * 15 + reportRows.data.length)} of {number(reportRows.total)} records</p>
                            <nav className="report-no-print flex flex-wrap gap-1" aria-label="Report pages">
                                {reportRows.links.map((link, index) => {
                                    const label = link.label.replace(/<[^>]*>/g, '').replace('&laquo;', '‹').replace('&raquo;', '›').replace('&amp;', '&');
                                    return link.url ? <Link key={`${index}-${label}`} href={link.url} preserveScroll className={`rounded-md border px-2.5 py-1.5 text-xs ${link.active ? 'border-[#00515F] bg-[#00515F] text-white' : 'border-slate-200 hover:bg-slate-50'}`}>{label}</Link> : <span key={`${index}-${label}`} className="rounded-md border border-slate-100 px-2.5 py-1.5 text-xs text-slate-300">{label}</span>;
                                })}
                            </nav>
                        </div>
                    </Card>
                </section>
            </div>
        </>
    );
}

function SortHeader({ label, field, filters, onSort }: { label: string; field: string; filters: Filters; onSort: (field: string) => void }) {
    const Icon = filters.sort === field ? filters.direction === 'asc' ? ArrowUp : ArrowDown : null;
    return <th className="px-4 py-3"><button type="button" onClick={() => onSort(field)} className="inline-flex items-center gap-1.5 font-semibold hover:text-[#00515F]">{label}{Icon && <Icon className="size-3.5" />}</button></th>;
}

function ReportTableRow({ row, report }: { row: ReportRow; report: Filters['report'] }) {
    if (report === 'meetings' && 'meeting_date' in row && 'meeting_type' in row) {
        const meeting = row as MeetingRow;
        return <tr className="hover:bg-slate-50/70"><td className="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{display(meeting.reference_number)}</td><td className="max-w-[260px] px-4 py-3"><Link href={`/board/meetings/${meeting.id}`} className="font-medium text-slate-800 hover:text-[#00515F]">{meeting.title}</Link><p className="mt-0.5 truncate text-xs text-slate-500">{display(meeting.category)}</p></td><td className="px-4 py-3">{display(meeting.meeting_type)}</td><td className="whitespace-nowrap px-4 py-3">{dateLabel(meeting.meeting_date)}</td><td className="px-4 py-3">{display(meeting.committee?.name)}</td><td className="px-4 py-3"><StatusPill status={meeting.status} /></td></tr>;
    }
    if (report === 'resolutions' && 'decision_date' in row) {
        const resolution = row as ResolutionRow;
        return <tr className="hover:bg-slate-50/70"><td className="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{display(resolution.reference_number)}</td><td className="max-w-[280px] px-4 py-3"><p className="font-medium text-slate-800">{resolution.title}</p><p className="mt-0.5 text-xs text-slate-500">Target: {dateLabel(resolution.target_completion_date)}</p></td><td className="max-w-[190px] px-4 py-3">{resolution.meeting ? <Link href={`/board/meetings/${resolution.meeting.id}`} className="truncate text-slate-700 hover:text-[#00515F]">{resolution.meeting.title}</Link> : '—'}</td><td className="whitespace-nowrap px-4 py-3">{dateLabel(resolution.decision_date)}</td><td className="px-4 py-3">{display(resolution.responsibleUser?.name ?? resolution.responsible_department)}</td><td className="px-4 py-3"><StatusPill status={resolution.status} /></td></tr>;
    }
    if (report === 'actions' && 'description' in row) {
        const action = row as ActionRow;
        return <tr className="hover:bg-slate-50/70"><td className="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{display(action.reference_number)}</td><td className="max-w-[280px] px-4 py-3"><p className="font-medium text-slate-800">{action.description}</p><p className="mt-0.5 text-xs text-slate-500">Priority: {display(action.priority)}</p></td><td className="max-w-[190px] px-4 py-3">{action.meeting ? <Link href={`/board/meetings/${action.meeting.id}`} className="truncate text-slate-700 hover:text-[#00515F]">{action.meeting.title}</Link> : '—'}</td><td className="px-4 py-3">{display(action.responsibleUser?.name ?? action.responsible_department)}</td><td className="whitespace-nowrap px-4 py-3">{dateLabel(action.target_completion_date)}</td><td className="px-4 py-3"><StatusPill status={action.status} /></td></tr>;
    }
    const attendance = row as AttendanceRow;
    return <tr className="hover:bg-slate-50/70"><td className="max-w-[250px] px-4 py-3"><Link href={`/board/meetings/${attendance.meeting_id}`} className="font-medium text-slate-800 hover:text-[#00515F]">{attendance.meeting_title}</Link><p className="mt-0.5 text-xs text-slate-500">{display(attendance.reference_number)}</p></td><td className="px-4 py-3">{attendance.full_name}</td><td className="px-4 py-3 text-slate-500">{attendance.member_id}</td><td className="whitespace-nowrap px-4 py-3">{dateLabel(attendance.meeting_date)}</td><td className="px-4 py-3"><StatusPill status={attendance.status} /></td></tr>;
}
