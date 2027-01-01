import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ClipboardCheck, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';

type Member = { id: number; member_id: string; full_name: string; membership_type: string };
type AttendanceRecord = { status: string; arrival_time: string | null; departure_time: string | null; remarks: string | null };
const attendanceStatuses = ['Present', 'Absent', 'Apologies', 'Late Arrival', 'Left Early', 'Virtual Attendance'];

export default function MeetingAttendance({ meeting, members, attendance }: {
    meeting: { id: number; reference_number: string; title: string };
    members: Member[];
    attendance: Record<number, AttendanceRecord>;
}) {
    const form = useForm({
        records: members.map((member) => ({
            member_id: member.id,
            status: attendance[member.id]?.status ?? 'Absent',
            arrival_time: attendance[member.id]?.arrival_time ?? '',
            departure_time: attendance[member.id]?.departure_time ?? '',
            remarks: attendance[member.id]?.remarks ?? '',
        })),
    });

    const change = (index: number, field: 'status' | 'arrival_time' | 'departure_time' | 'remarks', value: string) => {
        form.setData('records', form.data.records.map((record, itemIndex) => itemIndex === index ? { ...record, [field]: value } : record));
    };

    return (
        <>
            <Head title={`Attendance · ${meeting.title}`} />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center gap-3">
                    <Button asChild size="icon" variant="ghost"><Link href={`/board/meetings/${meeting.id}`}><ArrowLeft className="size-4" /></Link></Button>
                    <div><p className="font-mono text-xs text-muted-foreground">{meeting.reference_number}</p><h1 className="text-2xl font-semibold text-[#00515F]">Attendance Register</h1></div>
                </div>
                <div className="flex justify-end"><Button type="button" variant="outline" onClick={() => window.print()}><Printer className="mr-2 size-4" />Print register</Button></div>
                <form onSubmit={(event) => { event.preventDefault(); form.put(`/board/meetings/${meeting.id}/attendance`); }}>
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><ClipboardCheck className="size-5 text-[#00ADC5]" />{meeting.title}</CardTitle></CardHeader>
                        <CardContent className="space-y-3">
                            {members.map((member, index) => (
                                <div key={member.id} className="grid gap-3 rounded-lg border p-3 md:grid-cols-[1.3fr_1fr_0.8fr_0.8fr_1.2fr] md:items-end">
                                    <div><p className="font-medium">{member.full_name}</p><p className="text-xs text-muted-foreground">{member.member_id} · {member.membership_type}</p></div>
                                    <Field label="Attendance"><select className="h-9 w-full rounded-md border bg-transparent px-3 text-sm" value={form.data.records[index].status} onChange={(event) => change(index, 'status', event.target.value)}>{attendanceStatuses.map((status) => <option key={status}>{status}</option>)}</select></Field>
                                    <Field label="Arrival"><input className="h-9 w-full rounded-md border bg-transparent px-3 text-sm" type="time" value={form.data.records[index].arrival_time} onChange={(event) => change(index, 'arrival_time', event.target.value)} /></Field>
                                    <Field label="Departure"><input className="h-9 w-full rounded-md border bg-transparent px-3 text-sm" type="time" value={form.data.records[index].departure_time} onChange={(event) => change(index, 'departure_time', event.target.value)} /></Field>
                                    <Field label="Remarks"><input className="h-9 w-full rounded-md border bg-transparent px-3 text-sm" value={form.data.records[index].remarks} onChange={(event) => change(index, 'remarks', event.target.value)} /></Field>
                                </div>
                            ))}
                            {!members.length && <p className="py-8 text-center text-sm text-muted-foreground">No active board members are registered.</p>}
                            <Button type="submit" disabled={form.processing} className="bg-[#00515F]">{form.processing ? 'Saving...' : 'Save attendance'}</Button>
                        </CardContent>
                    </Card>
                </form>
            </div>
        </>
    );
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
    return <div className="space-y-1"><Label className="text-xs">{label}</Label>{children}</div>;
}
