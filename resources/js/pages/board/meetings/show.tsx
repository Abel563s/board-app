import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    ClipboardCheck,
    FileText,
    ListOrdered,
    MapPin,
    NotebookPen,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export default function MeetingShow({
    meeting,
    canManageAttendance,
    myInvitation,
}: {
    meeting: any;
    canManageAttendance: boolean;
    myInvitation: {
        invitation_status: string;
        decline_reason: string | null;
        responded_at: string | null;
    } | null;
}) {
    const chairpersons = [
        ...(meeting.chairpersons?.map(
            (chairperson: { name: string }) => chairperson.name,
        ) || []),
        ...(meeting.chairperson?.full_name
            ? [meeting.chairperson.full_name]
            : []),
    ].filter(
        (name: string, index: number, names: string[]) =>
            names.indexOf(name) === index,
    );
    const invitationForm = useForm({
        invitation_status:
            myInvitation?.invitation_status === 'Declined'
                ? 'Declined'
                : 'Accepted',
        decline_reason: myInvitation?.decline_reason || '',
    });

    return (
        <>
            <Head title={meeting.title} />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-3">
                        <Button asChild variant="ghost" size="icon">
                            <Link href="/board/meetings">
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <div>
                            <p className="font-mono text-xs text-muted-foreground">
                                {meeting.reference_number}
                            </p>
                            <h1 className="text-2xl font-semibold text-[#00515F]">
                                {meeting.title}
                            </h1>
                        </div>
                    </div>
                    <Badge variant="secondary">{meeting.status}</Badge>
                </div>
                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Meeting Information</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Detail
                                    icon={CalendarDays}
                                    label="Date & Time"
                                    value={`${meeting.meeting_date?.substring(0, 10)} · ${meeting.start_time}${meeting.end_time ? ` - ${meeting.end_time}` : ''}`}
                                />
                                <Detail
                                    icon={MapPin}
                                    label="Venue"
                                    value={
                                        meeting.venue ||
                                        meeting.location ||
                                        'Not specified'
                                    }
                                />
                            </div>
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Description
                                </p>
                                <p className="mt-1 text-sm">
                                    {meeting.description ||
                                        'No description provided.'}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>Governance</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <DetailValue
                                label="Meeting type"
                                value={meeting.meeting_type}
                            />
                            <DetailValue
                                label="Format"
                                value={meeting.format}
                            />
                            <DetailValue
                                label="Priority"
                                value={meeting.priority}
                            />
                            <DetailValue
                                label="Chairpersons"
                                value={
                                    chairpersons.length
                                        ? chairpersons.join(', ')
                                        : 'Not assigned'
                                }
                            />
                        </CardContent>
                    </Card>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <Link href={`/board/meetings/${meeting.id}/agenda`}>
                            <ListOrdered className="mr-2 size-4" />
                            Manage agenda
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={`/board/meetings/${meeting.id}/documents`}>
                            <FileText className="mr-2 size-4" />
                            Meeting papers
                        </Link>
                    </Button>
                    {canManageAttendance && (
                        <Button asChild variant="outline">
                            <Link
                                href={`/board/meetings/${meeting.id}/attendance`}
                            >
                                <ClipboardCheck className="mr-2 size-4" />
                                Attendance
                            </Link>
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link href={`/board/meetings/${meeting.id}/minutes`}>
                            <NotebookPen className="mr-2 size-4" />
                            Minutes
                        </Link>
                    </Button>
                </div>
                {myInvitation && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Meeting invitation</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <p className="text-sm text-muted-foreground">
                                Current response:{' '}
                                <span className="font-medium text-foreground">
                                    {myInvitation.invitation_status}
                                </span>
                            </p>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    invitationForm.patch(
                                        `/board/meetings/${meeting.id}/invitation`,
                                    );
                                }}
                                className="max-w-lg space-y-3"
                            >
                                <label className="block space-y-1 text-sm font-medium">
                                    <span>Your response</span>
                                    <select
                                        value={
                                            invitationForm.data
                                                .invitation_status
                                        }
                                        onChange={(event) =>
                                            invitationForm.setData(
                                                'invitation_status',
                                                event.target.value,
                                            )
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2"
                                    >
                                        <option value="Accepted">
                                            Accept invitation
                                        </option>
                                        <option value="Declined">
                                            Decline invitation
                                        </option>
                                    </select>
                                </label>
                                {invitationForm.data.invitation_status ===
                                    'Declined' && (
                                    <label className="block space-y-1 text-sm font-medium">
                                        <span>Reason for declining</span>
                                        <textarea
                                            value={
                                                invitationForm.data
                                                    .decline_reason
                                            }
                                            onChange={(event) =>
                                                invitationForm.setData(
                                                    'decline_reason',
                                                    event.target.value,
                                                )
                                            }
                                            className="min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 font-normal"
                                            maxLength={2000}
                                            required
                                        />
                                        {invitationForm.errors
                                            .decline_reason && (
                                            <span className="text-sm text-destructive">
                                                {
                                                    invitationForm.errors
                                                        .decline_reason
                                                }
                                            </span>
                                        )}
                                    </label>
                                )}
                                <Button
                                    type="submit"
                                    disabled={invitationForm.processing}
                                >
                                    {invitationForm.processing
                                        ? 'Saving...'
                                        : 'Save response'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

function Detail({
    icon: Icon,
    label,
    value,
}: {
    icon: any;
    label: string;
    value: string;
}) {
    return (
        <div className="flex gap-3">
            <Icon className="mt-0.5 size-4 text-[#00ADC5]" />
            <div>
                <p className="text-xs font-medium text-muted-foreground">
                    {label}
                </p>
                <p className="text-sm">{value}</p>
            </div>
        </div>
    );
}

function DetailValue({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between gap-3 border-b pb-2 last:border-0">
            <span className="text-muted-foreground">{label}</span>
            <b className="text-right">{value}</b>
        </div>
    );
}
