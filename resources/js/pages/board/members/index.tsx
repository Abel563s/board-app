import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus, Pencil, Search, Trash2, Users } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useState } from 'react';

type Member = {
    id: number;
    name: string;
    email: string;
    role_label: string;
    department: string | null;
    board_member: { id: number; member_id: string; position: string | null; department: string | null; status: string; phone: string | null; appointment_date: string | null } | null;
};

type PaginatedUsers = {
    data: Member[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Tab = 'all' | 'admin' | 'board_member';

const STATUS_COLORS: Record<string, string> = {
    Active: '#059669',
    Inactive: '#6B7280',
    Admin: '#00515F',
    'Board Member': '#00ADC5',
};

export default function BoardMembersIndex({ users, filters }: { users: PaginatedUsers; filters: { search?: string } }) {
    const [createOpen, setCreateOpen] = useState(false);
    const [tab, setTab] = useState<Tab>('all');
    const search = (value: string) => router.get('/board/members', { ...filters, search: value }, { preserveState: true, replace: true });
    const removeMember = (member: Member) => {
        if (window.confirm(`Delete the account "${member.name}"?`)) {
            router.delete(`/board/members/${member.id}`, { preserveScroll: true });
        }
    };

    const createForm = useForm({
        name: '',
        email: '',
        role: 'board_member' as 'admin' | 'board_member',
        department: '',
        position: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });

    const createSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        createForm.post('/board/members', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setCreateOpen(false);
            },
            onError: (errors) => {
                console.error('Create error:', errors);
            },
        });
    };

    const filteredMembers = users.data.filter((member) => {
        if (tab === 'all') return true;
        return member.role_label === (tab === 'admin' ? 'Admin' : 'Board Member');
    });

    return (
        <>
            <Head title="Board Members" />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold text-[#00515F]">Board Members</h1>
                        <p className="text-sm text-muted-foreground">Manage board member accounts and roles.</p>
                    </div>
                    <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                        <DialogTrigger asChild>
                            <Button className="bg-[#00ADC5] text-white hover:bg-[#008FA3] shadow-lg hover:shadow-[0_0_20px_rgba(0,173,197,0.5)] transition-all duration-300 transform hover:scale-105">
                                <Plus className="mr-2 size-4 text-white" />New Member
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                            <DialogHeader><DialogTitle>Create board member</DialogTitle></DialogHeader>
                            <form onSubmit={createSubmit} className="grid gap-4 sm:grid-cols-2">
                                <Field label="Full name" error={createForm.errors.name}>
                                    <Input value={createForm.data.name} onChange={(e) => createForm.setData('name', e.target.value)} required />
                                </Field>
                                <Field label="Email" error={createForm.errors.email}>
                                    <Input type="email" autoComplete="email" value={createForm.data.email} onChange={(e) => createForm.setData('email', e.target.value)} required />
                                </Field>
                                <Field label="Role" error={createForm.errors.role}>
                                    <select className="h-9 w-full rounded-md border bg-background px-3 text-sm" value={createForm.data.role} onChange={(e) => createForm.setData('role', e.target.value === 'admin' ? 'admin' : 'board_member')}>
                                        <option value="board_member">Board Member</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </Field>
                                <Field label="Department" error={createForm.errors.department}>
                                    <Input value={createForm.data.department} onChange={(e) => createForm.setData('department', e.target.value)} />
                                </Field>
                                {createForm.data.role === 'board_member' && <>
                                    <Field label="Position" error={createForm.errors.position}>
                                        <Input value={createForm.data.position} onChange={(e) => createForm.setData('position', e.target.value)} />
                                    </Field>
                                    <Field label="Phone" error={createForm.errors.phone}>
                                        <Input type="tel" value={createForm.data.phone} onChange={(e) => createForm.setData('phone', e.target.value)} />
                                    </Field>
                                </>}
                                <Field label="Initial password (at least 12 characters)" error={createForm.errors.password}>
                                    <Input type="password" autoComplete="new-password" value={createForm.data.password} onChange={(e) => createForm.setData('password', e.target.value)} minLength={12} required />
                                </Field>
                                <Field label="Confirm password" error={createForm.errors.password_confirmation}>
                                    <Input type="password" autoComplete="new-password" value={createForm.data.password_confirmation} onChange={(e) => createForm.setData('password_confirmation', e.target.value)} minLength={12} required />
                                </Field>
                                <div className="flex justify-end gap-2 sm:col-span-2">
                                    <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>Cancel</Button>
                                    <Button type="submit" disabled={createForm.processing} className="bg-[#00515F]">
                                        {createForm.processing ? 'Creating...' : 'Create member'}
                                    </Button>
                                </div>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                <div className="flex justify-center w-full">
                    <ToggleGroup type="single" value={tab} onValueChange={(value) => setTab(value as Tab)} className="w-full sm:w-auto rounded-xl bg-white/70 backdrop-blur-sm border border-[#E1E9EA] shadow-lg p-1">
                        <ToggleGroupItem value="all" className="rounded-lg hover:bg-[#00ADC5]/10 hover:text-[#00ADC5] transition-all duration-200 data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white">All Members</ToggleGroupItem>
                        <ToggleGroupItem value="admin" className="rounded-lg hover:bg-[#00ADC5]/10 hover:text-[#00ADC5] transition-all duration-200 data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white">Admin</ToggleGroupItem>
                        <ToggleGroupItem value="board_member" className="rounded-lg hover:bg-[#00ADC5]/10 hover:text-[#00ADC5] transition-all duration-200 data-[state=on]:bg-[#00ADC5] data-[state=on]:text-white">Board Member</ToggleGroupItem>
                    </ToggleGroup>
                </div>

                <div className="relative mb-4 max-w-sm mx-auto sm:mx-0">
                    <Search className="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                    <Input defaultValue={filters.search} onChange={(event) => search(event.target.value)} className="pl-9" placeholder="Search members..." />
                </div>

                <Card className="border-[#E1E9EA] shadow-sm py-0">
                    <div className="rounded-xl overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="border-b text-left text-xs" style={{ background: "linear-gradient(to right, #00adc5, #000000)", color: "white" }}>
                                    <tr><th className="py-3 px-4">#</th><th className="py-3 px-4">Name</th><th className="py-3 px-4">Email</th><th className="py-3 px-4">Role</th><th className="py-3 px-4">Department</th><th className="py-3 px-4">Status</th><th className="py-3 px-4 text-right">Actions</th></tr>
                                </thead>
                                <tbody>
                                    {filteredMembers.map((member, index) => (
                                        <tr key={member.id} className="border-b last:border-0">
                                            <td className="py-3 px-4 font-mono text-xs text-muted-foreground">{index + 1}</td>
                                            <td className="py-3 px-4"><p className="font-medium text-[#00515F]">{member.name}</p></td>
                                            <td className="py-3 px-4 font-mono text-xs">{member.email}</td>
                                            <td className="py-3 px-4"><Badge variant="outline" className={`border-[${STATUS_COLORS[member.role_label] ?? '#6B7280'}] text-[${STATUS_COLORS[member.role_label] ?? '#6B7280'}] bg-[${STATUS_COLORS[member.role_label] ?? '#6B7280'}]/10`}>{member.role_label}</Badge></td>
                                            <td className="py-3 px-4">{member.board_member?.department || '—'}</td>
                                            <td className="py-3 px-4"><Badge variant="outline" className={`border-[${STATUS_COLORS[member.board_member?.status ?? 'Inactive'] ?? '#6B7280'}] text-[${STATUS_COLORS[member.board_member?.status ?? 'Inactive'] ?? '#6B7280'}] bg-[${STATUS_COLORS[member.board_member?.status ?? 'Inactive'] ?? '#6B7280'}]/10`}>{member.board_member?.status || '—'}</Badge></td>
                                            <td className="py-2 px-4 text-right">
                                                <div className="flex justify-end gap-1">
                                                    <MemberEditDialog member={member} />
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() => removeMember(member)}
                                                        aria-label={`Delete ${member.name}`}
                                                        title="Delete member"
                                                    >
                                                        <Trash2 className="size-4 text-destructive" />
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                    {!filteredMembers.length && <tr><td colSpan={7} className="py-12 text-center text-muted-foreground">No members found.</td></tr>}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </Card>

                <div className="mt-4 flex items-center justify-between text-sm">
                    {users.prev_page_url ? <Button asChild size="sm" variant="outline"><Link href={users.prev_page_url}>Previous</Link></Button> : <span />}
                    <span className="text-muted-foreground">Page {users.current_page} of {users.last_page}</span>
                    {users.next_page_url ? <Button asChild size="sm" variant="outline"><Link href={users.next_page_url}>Next</Link></Button> : <span />}
                </div>
            </div>
        </>
    );
}

type MemberEditData = {
    member_id: string;
    full_name: string;
    position: string;
    department: string;
    email: string;
    phone: string;
    status: string;
    role: string;
    password: string;
    password_confirmation: string;
};

function MemberEditDialog({ member }: { member: Member }) {
    const [open, setOpen] = useState(false);
    const form = useForm<MemberEditData>({
        member_id: member.board_member?.member_id || '',
        full_name: member.name,
        position: member.board_member?.position || '',
        department: member.board_member?.department || '',
        email: member.email,
        phone: member.board_member?.phone || '',
        status: member.board_member?.status || 'Active',
        role: member.role_label === 'Admin' ? 'admin' : 'board_member',
        password: '',
        password_confirmation: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        if (!member.board_member?.id) {
            window.alert('This member has no board member record to edit.');
            setOpen(false);
            return;
        }
        form.patch(`/board/members/${member.board_member.id}`, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="ghost" size="icon" aria-label={`Edit ${member.name}`} title="Edit member">
                    <Pencil className="size-4" />
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                <DialogHeader><DialogTitle>Edit member details</DialogTitle></DialogHeader>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <Field label="Member ID" error={form.errors.member_id}>
                        <Input value={form.data.member_id} onChange={(e) => form.setData('member_id', e.target.value)} required />
                    </Field>
                    <Field label="Full name" error={form.errors.full_name}>
                        <Input value={form.data.full_name} onChange={(e) => form.setData('full_name', e.target.value)} required />
                    </Field>
                    <Field label="Position" error={form.errors.position}>
                        <Input value={form.data.position} onChange={(e) => form.setData('position', e.target.value)} />
                    </Field>
                    <Field label="Department" error={form.errors.department}>
                        <Input value={form.data.department} onChange={(e) => form.setData('department', e.target.value)} />
                    </Field>
                    <Field label="Email" error={form.errors.email}>
                        <Input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required />
                    </Field>
                    <Field label="Role" error={form.errors.role}>
                        <select className="h-9 w-full rounded-md border bg-background px-3 text-sm" value={form.data.role} onChange={(e) => form.setData('role', e.target.value === 'admin' ? 'admin' : 'board_member')}>
                            <option value="board_member">Board Member</option>
                            <option value="admin">Admin</option>
                        </select>
                    </Field>
                    <Field label="Phone" error={form.errors.phone}>
                        <Input type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                    </Field>
                    {form.data.role === 'board_member' && <>
                        <Field label="Password (leave blank to keep current)" error={form.errors.password}>
                            <Input type="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} minLength={12} />
                        </Field>
                        <Field label="Confirm password" error={form.errors.password_confirmation}>
                            <Input type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} minLength={12} />
                        </Field>
                    </>}
                    <Field label="Status" error={form.errors.status}>
                        <select className="h-9 w-full rounded-md border bg-background px-3 text-sm" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </Field>
                    <div className="flex justify-end gap-2 sm:col-span-2">
                        <Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
                        <Button type="submit" disabled={form.processing} className="bg-[#00515F]">
                            {form.processing ? 'Saving...' : 'Save changes'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return (
        <div className="space-y-2">
            <Label>{label}</Label>
            {children}
            {error && <p className="text-xs text-red-600">{error}</p>}
        </div>
    );
}
