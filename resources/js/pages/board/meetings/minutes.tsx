import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, FileCheck2, Printer } from 'lucide-react';
import { useEffect } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';

type Minute = {
    id: number;
    reference_number: string;
    content: string;
    closing_remarks: string | null;
    status: string;
    version: number;
    submitted_by: number | null;
    versions: Array<{ version: number; created_at: string; changed_by: number | null }>;
    approvals: Array<{ decision: string; comments: string | null; decided_at: string; user: { name: string } | null }>;
};

export default function MeetingMinutes({ meeting, minute, canManage, canReview, currentUserId }: {
    meeting: { id: number; reference_number: string; title: string; meeting_date: string; venue: string | null };
    minute: Minute | null;
    canManage: boolean;
    canReview: boolean;
    currentUserId: number;
}) {
    const form = useForm({ content: minute?.content ?? '', closing_remarks: minute?.closing_remarks ?? '' });
    useEffect(() => {
        form.setData({ content: minute?.content ?? '', closing_remarks: minute?.closing_remarks ?? '' });
    // The server replaces the minute after saves and workflow transitions.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [minute?.id, minute?.version, minute?.status]);

    const base = `/board/meetings/${meeting.id}/minutes`;
    const saved = Boolean(minute);
    const approved = minute?.status === 'Approved';
    const waitingForReview = minute?.status === 'Submitted for Review';

    return (
        <>
            <Head title={`Minutes · ${meeting.title}`} />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <Button asChild size="icon" variant="ghost"><Link href={`/board/meetings/${meeting.id}`}><ArrowLeft className="size-4" /></Link></Button>
                        <div><p className="font-mono text-xs text-muted-foreground">{meeting.reference_number}</p><h1 className="text-2xl font-semibold text-[#00515F]">Official Meeting Minutes</h1></div>
                    </div>
                    {minute && <Badge variant={approved ? 'default' : 'secondary'}>{minute.status}</Badge>}
                </div>
                {!minute && !canManage && <Card><CardContent className="py-10 text-center text-sm text-muted-foreground">Approved minutes are not yet available for this meeting.</CardContent></Card>}
                {(!minute || canManage || canReview) && (
                    <Card>
                        <CardHeader><CardTitle>{meeting.title}</CardTitle><p className="text-sm text-muted-foreground">{meeting.meeting_date} · {meeting.venue || 'Venue not recorded'}{minute ? ` · Version ${minute.version} · ${minute.reference_number}` : ''}</p></CardHeader>
                        <CardContent>
                            <form onSubmit={(event) => { event.preventDefault(); form.post(base); }} className="space-y-4">
                                <Field label="Minutes and discussion notes"><textarea className="min-h-72 w-full rounded-md border bg-transparent px-3 py-2 text-sm" value={form.data.content} onChange={(event) => form.setData('content', event.target.value)} readOnly={!canManage || approved} required /></Field>
                                <Field label="Closing remarks"><textarea className="min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm" value={form.data.closing_remarks} onChange={(event) => form.setData('closing_remarks', event.target.value)} readOnly={!canManage || approved} /></Field>
                                <div className="flex flex-wrap gap-2">
                                    {canManage && !approved && <Button type="submit" disabled={form.processing} className="bg-[#00515F]">{form.processing ? 'Saving...' : 'Save draft'}</Button>}
                                    {canManage && saved && !approved && !waitingForReview && <Button type="button" variant="outline" onClick={() => router.post(`${base}/submit`)}>Submit for review</Button>}
                                    {canReview && waitingForReview && minute?.submitted_by !== currentUserId && (
                                        <>
                                            <Button type="button" onClick={() => router.post(`${base}/review`, { decision: 'Approved' }, { onBefore: () => window.confirm('Approve and lock these minutes?') })}><FileCheck2 className="mr-2 size-4" />Approve and lock</Button>
                                            <Button type="button" variant="outline" onClick={() => { const comments = window.prompt('Enter the correction required:'); if (comments) router.post(`${base}/review`, { decision: 'Returned for Correction', comments }); }}>Return for correction</Button>
                                        </>
                                    )}
                                    {approved && <Button type="button" variant="outline" onClick={() => window.print()}><Printer className="mr-2 size-4" />Print / Save PDF</Button>}
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}
                {minute && (canManage || canReview) && (
                    <Card><CardHeader><CardTitle>Version and approval history</CardTitle></CardHeader><CardContent className="grid gap-5 md:grid-cols-2">
                        <div className="space-y-2"><h3 className="text-sm font-semibold">Versions</h3>{minute.versions.map((version) => <p key={version.version} className="text-xs text-muted-foreground">Version {version.version} · {new Date(version.created_at).toLocaleString()}</p>)}</div>
                        <div className="space-y-2"><h3 className="text-sm font-semibold">Review decisions</h3>{minute.approvals.map((approval, index) => <div key={index} className="text-xs"><b>{approval.decision}</b> · {approval.user?.name ?? 'Former user'} · {new Date(approval.decided_at).toLocaleString()}{approval.comments && <p className="text-muted-foreground">{approval.comments}</p>}</div>)}</div>
                    </CardContent></Card>
                )}
            </div>
        </>
    );
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
    return <div className="space-y-2"><Label>{label}</Label>{children}</div>;
}
