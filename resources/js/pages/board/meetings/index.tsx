import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    Clock3,
    LayoutGrid,
    MapPin,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
    UserRound,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useState } from 'react';
import { toast } from 'sonner';

type Meeting = {
    id: number;
    reference_number: string;
    title: string;
    meeting_date: string;
    start_time: string;
    end_time: string | null;
    format: string;
    priority: string;
    status: string;
    meeting_type: string;
    venue: string | null;
    location: string | null;
    meeting_link: string | null;
    cancellation_reason: string | null;
    committee?: { name: string } | null;
    chairperson?: { full_name: string } | null;
    chairpersons?: { name: string }[];
};

type Tab = 'all' | 'upcoming' | 'today' | 'ongoing' | 'completed';

const STATUS_COLORS: Record<string, string> = {
    Draft: '#6B7280',
    'Pending Approval': '#00ADC5',
    Approved: '#00ADC5',
    Scheduled: '#00515F',
    'Invitations Sent': '#00ADC5',
    'In Progress': '#00ADC5',
    Completed: '#059669',
    Postponed: '#D97706',
    Cancelled: '#EF4444',
};

function meetingCategory(
    meeting: Meeting,
    today: string,
): Exclude<Tab, 'all'> | null {
    const date = meeting.meeting_date?.slice(0, 10);

    if (meeting.status === 'Completed') {
        return 'completed';
    }

    if (meeting.status === 'In Progress') {
        return 'ongoing';
    }

    if (meeting.status === 'Cancelled') {
        return null;
    }

    if (date === today) {
        return 'today';
    }

    if (date && date > today) {
        return 'upcoming';
    }

    return null;
}

function MeetingCard({ meeting }: { meeting: Meeting }) {
    const dateParts = meeting.meeting_date?.slice(0, 10).split('-').map(Number);
    const date =
        dateParts?.length === 3 && dateParts.every(Number.isFinite)
            ? new Date(dateParts[0], dateParts[1] - 1, dateParts[2])
            : null;
    const day = date ? date.getDate() : null;
    const month = date
        ? date.toLocaleDateString(undefined, { month: 'short' })
        : '';
    const weekday = date
        ? date.toLocaleDateString(undefined, { weekday: 'long' })
        : '';
    const year = date
        ? date.toLocaleDateString(undefined, { year: 'numeric' })
        : '';
    const timeRange = meeting.start_time
        ? `${meeting.start_time.slice(0, 5)}${meeting.end_time ? ` – ${meeting.end_time.slice(0, 5)}` : ''}`
        : null;
    const color = STATUS_COLORS[meeting.status] ?? '#6B7280';
    const venue = meeting.venue || meeting.location;
    const chairpersons = [
        ...(meeting.chairpersons?.map((chairperson) => chairperson.name) ?? []),
        ...(meeting.chairperson?.full_name
            ? [meeting.chairperson.full_name]
            : []),
    ].filter((name, index, names) => names.indexOf(name) === index);

    return (
        <Link
            href={`/board/meetings/${meeting.id}`}
            className="group block h-full rounded-xl focus-visible:ring-2 focus-visible:ring-[#00ADC5] focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            <Card className="h-full border border-[#E1E9EA] bg-white shadow-sm transition-all duration-200 group-hover:-translate-y-0.5 group-hover:border-[#00ADC5]/60 group-hover:shadow-md">
                <CardContent className="flex h-full flex-col p-5">
                    <div className="flex items-start gap-4">
                        <div className="flex min-w-16 flex-col items-center rounded-lg border border-[#D7EAEC] bg-[#F3FAFA] px-3 py-2">
                            {day !== null && (
                                <span className="text-3xl leading-none font-bold text-[#00515F]">
                                    {day}
                                </span>
                            )}
                            {month && (
                                <span className="mt-1 text-xs font-semibold tracking-wide text-[#00ADC5] uppercase">
                                    {month}
                                </span>
                            )}
                        </div>
                        <div className="min-w-0 flex-1">
                            {date && (
                                <p className="mb-1 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <CalendarDays className="size-3.5 shrink-0 text-[#00515F]" />
                                    <span>
                                        {weekday}, {month} {day}, {year}
                                    </span>
                                </p>
                            )}
                            <h3 className="line-clamp-2 text-base leading-snug font-semibold text-[#163B40] group-hover:text-[#00515F]">
                                {meeting.title}
                            </h3>
                            {meeting.reference_number && (
                                <p className="mt-1 truncate font-mono text-xs text-muted-foreground">
                                    {meeting.reference_number}
                                </p>
                            )}
                        </div>
                    </div>

                    <Separator className="my-4" />

                    <div className="flex-1 space-y-2.5">
                        {timeRange && (
                            <MeetingDetail icon={Clock3} value={timeRange} />
                        )}
                        {meeting.meeting_type && (
                            <MeetingDetail
                                icon={LayoutGrid}
                                value={meeting.meeting_type}
                            />
                        )}
                        {venue && <MeetingDetail icon={MapPin} value={venue} />}
                        {meeting.committee?.name && (
                            <MeetingDetail
                                icon={Users}
                                value={meeting.committee.name}
                            />
                        )}
                        {chairpersons.length > 0 && (
                            <MeetingDetail
                                icon={UserRound}
                                value={chairpersons.join(', ')}
                            />
                        )}
                    </div>

                    <div className="mt-5 flex items-center justify-between gap-2 border-t border-[#E8EFF0] pt-3">
                        <Badge
                            variant="outline"
                            className="text-xs"
                            style={{
                                borderColor: `${color}66`,
                                color,
                                backgroundColor: `${color}14`,
                            }}
                        >
                            {meeting.status}
                        </Badge>
                        <span className="inline-flex items-center text-xs font-semibold text-[#00515F] group-hover:underline">
                            View details{' '}
                            <ArrowRight className="ml-1 size-3.5" />
                        </span>
                    </div>
                </CardContent>
            </Card>
        </Link>
    );
}

function MeetingDetail({
    icon: Icon,
    value,
}: {
    icon: typeof Clock3;
    value: string;
}) {
    return (
        <div className="flex min-w-0 items-center gap-2 text-sm">
            <Icon className="size-4 shrink-0 text-[#00515F]" />
            <span className="truncate text-foreground" title={value}>
                {value}
            </span>
        </div>
    );
}

type PaginationLink = { url: string | null; label: string; active: boolean };

export default function MeetingsIndex({
    meetings,
    overviewMeetings,
    today,
    filters,
    canManage,
}: {
    meetings: { data: Meeting[]; links: PaginationLink[] };
    overviewMeetings: Meeting[];
    today: string;
    filters: { search?: string; status?: string };
    canManage: boolean;
}) {
    const [tab, setTab] = useState<Tab>('all');
    const [meetingToDelete, setMeetingToDelete] = useState<Meeting | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);
    const search = (value: string) =>
        router.get(
            '/board/meetings',
            { ...filters, search: value },
            { preserveState: true, replace: true },
        );
    const confirmDeleteMeeting = () => {
        if (!meetingToDelete || isDeleting) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/board/meetings/${meetingToDelete.id}`, {
            preserveScroll: true,
            onSuccess: () => setMeetingToDelete(null),
            onHttpException: () => {
                toast.error(
                    'The meeting could not be deleted. Please try again.',
                );
            },
            onNetworkError: () => {
                toast.error(
                    'Unable to reach the server. The meeting was not deleted.',
                );
            },
            onFinish: () => setIsDeleting(false),
        });
    };

    const filteredMeetings = overviewMeetings.filter((meeting) => {
        if (tab === 'all') {
            return true;
        }
        return meetingCategory(meeting, today) === tab;
    });

    return (
        <>
            <Head title="Board Meetings" />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold text-[#00515F]">
                            Board Meetings
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Organize and monitor board meeting activities.
                        </p>
                    </div>
                    {canManage && (
                        <Button
                            asChild
                            className="transform bg-[#00ADC5] text-white shadow-lg transition-all duration-300 hover:scale-105 hover:bg-[#008FA3] hover:shadow-[0_0_20px_rgba(0,173,197,0.5)]"
                        >
                            <Link href="/board/meetings/create">
                                <Plus className="mr-2 size-4 text-white" />
                                New Meeting
                            </Link>
                        </Button>
                    )}
                </div>

                <section aria-label="Meeting schedule" className="space-y-4">
                    <div className="flex justify-center">
                        <ToggleGroup
                            type="single"
                            value={tab}
                            onValueChange={(value) =>
                                value && setTab(value as Tab)
                            }
                            aria-label="Filter meeting schedule"
                            className="w-full flex-wrap justify-center rounded-lg border border-[#E1E9EA] bg-white p-1 shadow-sm lg:w-fit"
                        >
                            <ToggleGroupItem
                                value="all"
                                className="rounded-md text-xs data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white sm:text-sm"
                            >
                                All Meetings
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="upcoming"
                                className="rounded-md text-xs data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white sm:text-sm"
                            >
                                Upcoming
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="today"
                                className="rounded-md text-xs data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white sm:text-sm"
                            >
                                Today
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="ongoing"
                                className="rounded-md text-xs data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white sm:text-sm"
                            >
                                Ongoing
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="completed"
                                className="rounded-md text-xs data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white sm:text-sm"
                            >
                                Completed
                            </ToggleGroupItem>
                        </ToggleGroup>
                    </div>

                    <div className="relative max-w-sm">
                        <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                        <Input
                            defaultValue={filters.search}
                            onChange={(event) => search(event.target.value)}
                            className="border-[#DCE7E8] bg-white pl-9"
                            placeholder="Search meetings..."
                        />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {filteredMeetings.length ? (
                            filteredMeetings.map((meeting) => (
                                <MeetingCard
                                    key={meeting.id}
                                    meeting={meeting}
                                />
                            ))
                        ) : (
                            <div className="col-span-full rounded-xl border border-dashed border-[#DCE7E8] bg-white py-12 text-center">
                                <CalendarDays className="mx-auto mb-3 size-8 text-[#00ADC5]" />
                                <p className="text-sm text-muted-foreground">
                                    {overviewMeetings.length
                                        ? 'No meetings found for this schedule filter.'
                                        : 'No meetings available for this schedule.'}
                                </p>
                            </div>
                        )}
                    </div>
                </section>

                <Card className="border-[#E1E9EA] py-0 shadow-sm">
                    <div className="overflow-hidden rounded-xl">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead
                                    className="border-b border-[#00515F] text-left text-xs text-white"
                                    style={{
                                        background:
                                            'linear-gradient(to right, #00ADC5, #000000)',
                                    }}
                                >
                                    <tr>
                                        <th className="px-4 py-3 whitespace-nowrap">
                                            #
                                        </th>
                                        <th className="px-4 py-3 whitespace-nowrap">
                                            Reference
                                        </th>
                                        <th className="px-4 py-3">Meeting</th>
                                        <th className="px-4 py-3 whitespace-nowrap">
                                            Date &amp; Time
                                        </th>
                                        <th className="px-4 py-3 whitespace-nowrap">
                                            Format
                                        </th>
                                        <th className="px-4 py-3 whitespace-nowrap">
                                            Status
                                        </th>
                                        {canManage && (
                                            <th className="px-4 py-3 text-right whitespace-nowrap">
                                                Actions
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody>
                                    {meetings.data.map((meeting, index) => {
                                        const color =
                                            STATUS_COLORS[meeting.status] ??
                                            '#6B7280';

                                        return (
                                            <tr
                                                key={meeting.id}
                                                className="border-b border-[#E8EFF0] last:border-0 hover:bg-[#F6FAFA]"
                                            >
                                                <td className="px-4 py-3 font-mono text-xs whitespace-nowrap text-muted-foreground">
                                                    {index + 1}
                                                </td>
                                                <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                    {meeting.reference_number}
                                                </td>
                                                <td className="min-w-52 px-4 py-3">
                                                    <Link
                                                        href={`/board/meetings/${meeting.id}`}
                                                        className="font-medium text-[#00515F] hover:underline"
                                                    >
                                                        {meeting.title}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    {meeting.meeting_date?.substring(
                                                        0,
                                                        10,
                                                    )}{' '}
                                                    ·{' '}
                                                    {meeting.start_time?.slice(
                                                        0,
                                                        5,
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    {meeting.format}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    <Badge
                                                        variant="outline"
                                                        style={{
                                                            borderColor: `${color}66`,
                                                            color,
                                                            backgroundColor: `${color}14`,
                                                        }}
                                                    >
                                                        {meeting.status}
                                                    </Badge>
                                                </td>
                                                {canManage && (
                                                    <td className="px-4 py-2 text-right whitespace-nowrap">
                                                        <div className="flex justify-end gap-1">
                                                            <MeetingEditDialog
                                                                meeting={
                                                                    meeting
                                                                }
                                                            />
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="icon"
                                                                onClick={() =>
                                                                    setMeetingToDelete(
                                                                        meeting,
                                                                    )
                                                                }
                                                                aria-label={`Delete ${meeting.title}`}
                                                                title="Delete meeting"
                                                            >
                                                                <Trash2 className="size-4 text-destructive" />
                                                            </Button>
                                                        </div>
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                            {!meetings.data.length && (
                                <div className="py-12 text-center">
                                    <CalendarDays className="mx-auto mb-3 size-8 text-muted-foreground" />
                                    <p className="text-sm text-muted-foreground">
                                        No board meetings found.
                                    </p>
                                </div>
                            )}
                        </div>
                        {meetings.links.length > 3 && (
                            <nav
                                aria-label="Meetings pagination"
                                className="flex flex-wrap justify-center gap-1 border-t border-[#E8EFF0] px-4 py-3"
                            >
                                {meetings.links.map((paginationLink, index) => {
                                    const label = paginationLink.label
                                        .replace(/&laquo;|&raquo;/g, '')
                                        .trim();
                                    const className = `inline-flex min-w-9 items-center justify-center rounded-md border px-3 py-1.5 text-sm transition-colors ${
                                        paginationLink.active
                                            ? 'border-[#00515F] bg-[#00515F] text-white'
                                            : 'border-[#E1E9EA] bg-white text-[#00515F] hover:bg-[#F3FAFA]'
                                    }`;

                                    return paginationLink.url ? (
                                        <Link
                                            key={`${label}-${index}`}
                                            href={paginationLink.url}
                                            preserveScroll
                                            aria-current={
                                                paginationLink.active
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={className}
                                        >
                                            {label}
                                        </Link>
                                    ) : (
                                        <span
                                            key={`${label}-${index}`}
                                            aria-disabled="true"
                                            className={`${className} cursor-not-allowed opacity-50`}
                                        >
                                            {label}
                                        </span>
                                    );
                                })}
                            </nav>
                        )}
                    </div>
                </Card>
                <Dialog
                    open={meetingToDelete !== null}
                    onOpenChange={(open) => {
                        if (!open && !isDeleting) {
                            setMeetingToDelete(null);
                        }
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Are you sure?</DialogTitle>
                            <DialogDescription>
                                {meetingToDelete
                                    ? `Delete "${meetingToDelete.title}"? It will be removed from the meetings list.`
                                    : 'Delete this meeting?'}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={isDeleting}
                                onClick={() => setMeetingToDelete(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={isDeleting}
                                onClick={confirmDeleteMeeting}
                            >
                                {isDeleting ? 'Deleting...' : 'Delete meeting'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

type MeetingEditData = {
    title: string;
    meeting_type: string;
    meeting_date: string;
    start_time: string;
    end_time: string;
    format: string;
    priority: string;
    status: string;
    venue: string;
    location: string;
    meeting_link: string;
    cancellation_reason: string;
};

function MeetingEditDialog({ meeting }: { meeting: Meeting }) {
    const [open, setOpen] = useState(false);
    const form = useForm<MeetingEditData>({
        title: meeting.title,
        meeting_type: meeting.meeting_type,
        meeting_date: meeting.meeting_date?.substring(0, 10) || '',
        start_time: meeting.start_time?.substring(0, 5) || '',
        end_time: meeting.end_time?.substring(0, 5) || '',
        format: meeting.format,
        priority: meeting.priority,
        status: meeting.status,
        venue: meeting.venue || '',
        location: meeting.location || '',
        meeting_link: meeting.meeting_link || '',
        cancellation_reason: meeting.cancellation_reason || '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.patch(`/board/meetings/${meeting.id}`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Edit ${meeting.title}`}
                    title="Edit meeting"
                >
                    <Pencil className="size-4" />
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Edit meeting details</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <Field label="Meeting title" error={form.errors.title}>
                        <Input
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Field
                        label="Meeting type"
                        error={form.errors.meeting_type}
                    >
                        <Input
                            value={form.data.meeting_type}
                            onChange={(event) =>
                                form.setData('meeting_type', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Field
                        label="Meeting date"
                        error={form.errors.meeting_date}
                    >
                        <Input
                            type="date"
                            value={form.data.meeting_date}
                            onChange={(event) =>
                                form.setData('meeting_date', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field
                            label="Start time"
                            error={form.errors.start_time}
                        >
                            <Input
                                type="time"
                                value={form.data.start_time}
                                onChange={(event) =>
                                    form.setData(
                                        'start_time',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                        <Field label="End time" error={form.errors.end_time}>
                            <Input
                                type="time"
                                value={form.data.end_time}
                                onChange={(event) =>
                                    form.setData('end_time', event.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <Field label="Format" error={form.errors.format}>
                        <select
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            value={form.data.format}
                            onChange={(event) =>
                                form.setData('format', event.target.value)
                            }
                        >
                            {['Physical', 'Virtual', 'Hybrid'].map((value) => (
                                <option key={value}>{value}</option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Priority" error={form.errors.priority}>
                        <select
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            value={form.data.priority}
                            onChange={(event) =>
                                form.setData('priority', event.target.value)
                            }
                        >
                            {['Low', 'Normal', 'High', 'Urgent'].map(
                                (value) => (
                                    <option key={value}>{value}</option>
                                ),
                            )}
                        </select>
                    </Field>
                    <Field label="Status" error={form.errors.status}>
                        <select
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            value={form.data.status}
                            onChange={(event) =>
                                form.setData('status', event.target.value)
                            }
                        >
                            {[
                                'Draft',
                                'Pending Approval',
                                'Approved',
                                'Scheduled',
                                'Invitations Sent',
                                'In Progress',
                                'Completed',
                                'Postponed',
                                'Cancelled',
                            ].map((value) => (
                                <option key={value}>{value}</option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Venue" error={form.errors.venue}>
                        <Input
                            value={form.data.venue}
                            onChange={(event) =>
                                form.setData('venue', event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Location" error={form.errors.location}>
                        <Input
                            value={form.data.location}
                            onChange={(event) =>
                                form.setData('location', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Virtual meeting link"
                        error={form.errors.meeting_link}
                    >
                        <Input
                            type="url"
                            value={form.data.meeting_link}
                            onChange={(event) =>
                                form.setData('meeting_link', event.target.value)
                            }
                        />
                    </Field>
                    {form.data.status === 'Cancelled' && (
                        <div className="sm:col-span-2">
                            <Field
                                label="Cancellation reason"
                                error={form.errors.cancellation_reason}
                            >
                                <textarea
                                    className="min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                                    value={form.data.cancellation_reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'cancellation_reason',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                            </Field>
                        </div>
                    )}
                    <div className="flex justify-end gap-2 sm:col-span-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="bg-[#00515F]"
                        >
                            {form.processing ? 'Saving...' : 'Save changes'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="space-y-2">
            <Label>{label}</Label>
            {children}
            {error && <p className="text-xs text-destructive">{error}</p>}
        </div>
    );
}

MeetingsIndex.layout = {
    breadcrumbs: [{ title: 'Board Meetings', href: '/board/meetings' }],
};
