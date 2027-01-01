import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type AgendaItem = {
    id: number;
    reference_number: string;
    title: string;
    description: string | null;
    sequence: number;
    category: string | null;
    presenting_department: string | null;
    estimated_duration: number | null;
    status: 'Pending' | 'Discussed' | 'Deferred';
    discussion_summary: string | null;
    requires_decision: boolean;
};

export default function MeetingAgenda({ meeting, agendas }: { meeting: { id: number; title: string; reference_number: string }; agendas: AgendaItem[] }) {
    const form = useForm({ title: '', description: '', category: '', presenting_department: '', estimated_duration: '', status: 'Pending', requires_decision: false });
    const addItem = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(`/board/meetings/${meeting.id}/agenda`, { onSuccess: () => form.reset() });
    };

    const move = (index: number, direction: -1 | 1) => {
        const reordered = [...agendas];
        const target = index + direction;
        if (target < 0 || target >= reordered.length) return;
        [reordered[index], reordered[target]] = [reordered[target], reordered[index]];
        router.patch(`/board/meetings/${meeting.id}/agenda/reorder`, { agenda_ids: reordered.map((item) => item.id) });
    };

    return (
        <>
            <Head title={`Agenda · ${meeting.title}`} />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center gap-3">
                    <Button asChild size="icon" variant="ghost"><Link href={`/board/meetings/${meeting.id}`}><ArrowLeft className="size-4" /></Link></Button>
                    <div><p className="font-mono text-xs text-muted-foreground">{meeting.reference_number}</p><h1 className="text-2xl font-semibold text-[#00515F]">Meeting Agenda</h1></div>
                </div>
                <Card>
                    <CardHeader><CardTitle>{meeting.title}</CardTitle></CardHeader>
                    <CardContent className="space-y-3">
                        {agendas.map((item, index) => (
                            <AgendaEditor key={item.id} meetingId={meeting.id} item={item} index={index} count={agendas.length} onMove={move} />
                        ))}
                        {!agendas.length && <p className="py-5 text-center text-sm text-muted-foreground">No agenda items have been added.</p>}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2"><Plus className="size-4" />Add agenda item</CardTitle></CardHeader>
                    <CardContent>
                        <form onSubmit={addItem} className="grid gap-4 md:grid-cols-2">
                            <FormField label="Agenda title" error={form.errors.title}><Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required /></FormField>
                            <FormField label="Category" error={form.errors.category}><Input value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} placeholder="e.g. Financial Reports" /></FormField>
                            <FormField label="Presenting department" error={form.errors.presenting_department}><Input value={form.data.presenting_department} onChange={(e) => form.setData('presenting_department', e.target.value)} /></FormField>
                            <FormField label="Estimated minutes" error={form.errors.estimated_duration}><Input type="number" min="1" value={form.data.estimated_duration} onChange={(e) => form.setData('estimated_duration', e.target.value)} /></FormField>
                            <div className="md:col-span-2"><FormField label="Description" error={form.errors.description}><textarea className="min-h-20 w-full rounded-md border bg-transparent px-3 py-2 text-sm" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></FormField></div>
                            <label className="flex items-center gap-2 text-sm md:col-span-2"><input type="checkbox" checked={form.data.requires_decision} onChange={(e) => form.setData('requires_decision', e.target.checked)} />This item requires a board decision</label>
                            <div className="md:col-span-2"><Button type="submit" disabled={form.processing} className="bg-[#00515F]">{form.processing ? 'Saving...' : 'Add agenda item'}</Button></div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

function AgendaEditor({ meetingId, item, index, count, onMove }: { meetingId: number; item: AgendaItem; index: number; count: number; onMove: (index: number, direction: -1 | 1) => void }) {
    const form = useForm({
        title: item.title,
        description: item.description ?? '',
        sequence: item.sequence,
        category: item.category ?? '',
        presenting_department: item.presenting_department ?? '',
        estimated_duration: item.estimated_duration ?? '',
        status: item.status,
        discussion_summary: item.discussion_summary ?? '',
        requires_decision: item.requires_decision,
    });

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        form.patch(`/board/meetings/${meetingId}/agenda/${item.id}`, { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div><p className="font-mono text-xs text-muted-foreground">{item.reference_number} · Item {index + 1}</p><p className="mt-1 font-medium">{item.title}</p></div>
                <div className="flex gap-1">
                    <Button type="button" variant="outline" size="icon" disabled={index === 0} onClick={() => onMove(index, -1)} aria-label="Move item up"><ArrowUp className="size-4" /></Button>
                    <Button type="button" variant="outline" size="icon" disabled={index === count - 1} onClick={() => onMove(index, 1)} aria-label="Move item down"><ArrowDown className="size-4" /></Button>
                    <Button type="button" variant="outline" size="icon" onClick={() => router.delete(`/board/meetings/${meetingId}/agenda/${item.id}`, { preserveScroll: true })} aria-label="Delete agenda item"><Trash2 className="size-4 text-red-600" /></Button>
                </div>
            </div>
            <div className="mt-3 grid gap-3 sm:grid-cols-3">
                <FormField label="Title"><Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required /></FormField>
                <FormField label="Status"><select className="h-9 rounded-md border bg-transparent px-3 text-sm" value={form.data.status} onChange={(e) => form.setData('status', e.target.value as AgendaItem['status'])}><option>Pending</option><option>Discussed</option><option>Deferred</option></select></FormField>
                <FormField label="Discussion summary"><Input value={form.data.discussion_summary} onChange={(e) => form.setData('discussion_summary', e.target.value)} /></FormField>
            </div>
            <div className="mt-3 flex items-center justify-between">
                <label className="flex items-center gap-2 text-xs"><input type="checkbox" checked={form.data.requires_decision} onChange={(e) => form.setData('requires_decision', e.target.checked)} />Requires decision</label>
                <Button type="submit" size="sm" variant="outline" disabled={form.processing}>Save changes</Button>
            </div>
        </form>
    );
}

function FormField({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return <div className="space-y-2"><Label>{label}</Label>{children}{error && <p className="text-xs text-red-600">{error}</p>}</div>;
}
