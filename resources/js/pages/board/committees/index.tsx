import { Head, router, useForm } from '@inertiajs/react';
import { Plus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Member = { id: number; full_name: string };
type Committee = { id: number; name: string; responsibilities: string | null; status: string; chairperson: Member | null; members_count: number; members: Member[] };

export default function CommitteesIndex({ committees, members, canManage }: { committees: { data: Committee[] }; members: Member[]; canManage: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', responsibilities: '', chairperson_id: '', status: 'Active', member_ids: [] as number[] });
    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post('/board/committees', { onSuccess: () => { form.reset(); setOpen(false); } });
    };
    const toggleMember = (id: number) => form.setData('member_ids', form.data.member_ids.includes(id) ? form.data.member_ids.filter((member) => member !== id) : [...form.data.member_ids, id]);

    return (
        <>
            <Head title="Board Committees" />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center justify-between gap-3">
                    <div><h1 className="text-2xl font-semibold text-[#00515F]">Board Committees</h1><p className="text-sm text-muted-foreground">Manage committee membership and responsibilities.</p></div>
                    {canManage && <Dialog open={open} onOpenChange={setOpen}>
                        <DialogTrigger asChild><Button className="bg-[#00515F]"><Plus className="mr-2 size-4" />New Committee</Button></DialogTrigger>
                        <DialogContent className="max-h-[90vh] overflow-y-auto">
                            <DialogHeader><DialogTitle>Create committee</DialogTitle></DialogHeader>
                            <form onSubmit={submit} className="space-y-4">
                                <FormField label="Committee name" error={form.errors.name}><Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required /></FormField>
                                <FormField label="Responsibilities" error={form.errors.responsibilities}><textarea className="min-h-20 w-full rounded-md border px-3 py-2 text-sm" value={form.data.responsibilities} onChange={(e) => form.setData('responsibilities', e.target.value)} /></FormField>
                                <FormField label="Chairperson" error={form.errors.chairperson_id}><select className="h-9 w-full rounded-md border bg-transparent px-3 text-sm" value={form.data.chairperson_id} onChange={(e) => form.setData('chairperson_id', e.target.value)}><option value="">Select chairperson</option>{members.map((member) => <option key={member.id} value={member.id}>{member.full_name}</option>)}</select></FormField>
                                <div className="space-y-2"><Label>Members</Label><div className="max-h-40 space-y-2 overflow-auto rounded-md border p-3">{members.map((member) => <label key={member.id} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.member_ids.includes(member.id)} onChange={() => toggleMember(member.id)} />{member.full_name}</label>)}</div></div>
                                <Button type="submit" disabled={form.processing} className="w-full bg-[#00515F]">Create committee</Button>
                            </form>
                        </DialogContent>
                    </Dialog>}
                </div>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {committees.data.map((committee) => (
                        <Card key={committee.id}>
                            <CardHeader className="flex flex-row items-start justify-between space-y-0">
                                <CardTitle className="text-base">{committee.name}</CardTitle>
                                <Badge variant={committee.status === 'Active' ? 'default' : 'secondary'}>{committee.status}</Badge>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <p className="min-h-10 text-sm text-muted-foreground">{committee.responsibilities || 'No responsibilities defined.'}</p>
                                <div className="flex items-center gap-2 text-sm"><UsersRound className="size-4 text-[#00ADC5]" />{committee.members_count} members</div>
                                {committee.chairperson && <p className="text-xs text-muted-foreground">Chair: {committee.chairperson.full_name}</p>}
                                <div className="flex flex-wrap gap-1">{committee.members.slice(0, 5).map((member) => <Badge key={member.id} variant="outline">{member.full_name}</Badge>)}</div>
                                {canManage && <Button variant="outline" size="sm" onClick={() => { if (window.confirm(`Archive ${committee.name}?`)) router.delete(`/board/committees/${committee.id}`); }}>Archive</Button>}
                            </CardContent>
                        </Card>
                    ))}
                    {!committees.data.length && <Card className="md:col-span-2 xl:col-span-3"><CardContent className="py-12 text-center text-sm text-muted-foreground">No committees are registered.</CardContent></Card>}
                </div>
            </div>
        </>
    );
}

function FormField({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return <div className="space-y-2"><Label>{label}</Label>{children}{error && <p className="text-xs text-red-600">{error}</p>}</div>;
}
