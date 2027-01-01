import { Head, useForm } from '@inertiajs/react';
import { KeyRound, Save } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Permission = { id: number; key: string; name: string };
type RoleRecord = { id: number; key: string; name: string; description: string | null; permissions: Permission[] };

export default function RolesPermissions({ roles, permissions }: { roles: RoleRecord[]; permissions: Permission[] }) {
    return (
        <>
            <Head title="Roles & Permissions" />
            <div className="space-y-5 p-4 md:p-6">
                <div><h1 className="text-2xl font-semibold text-[#00515F]">Roles & Permissions</h1><p className="text-sm text-muted-foreground">Configure access permissions for each governance role.</p></div>
                <div className="grid gap-4 xl:grid-cols-2">
                    {roles.map((role) => <RolePermissionsEditor key={role.id} role={role} permissions={permissions} />)}
                </div>
            </div>
        </>
    );
}

function RolePermissionsEditor({ role, permissions }: { role: RoleRecord; permissions: Permission[] }) {
    const form = useForm({ permission_ids: role.permissions.map((permission) => permission.id) });
    const toggle = (id: number) => form.setData('permission_ids', form.data.permission_ids.includes(id)
        ? form.data.permission_ids.filter((permissionId) => permissionId !== id)
        : [...form.data.permission_ids, id]);

    return (
        <Card>
            <CardHeader><CardTitle className="flex items-center gap-2 text-base"><KeyRound className="size-4 text-[#00ADC5]" />{role.name}</CardTitle><p className="text-xs text-muted-foreground">{role.key}</p></CardHeader>
            <CardContent className="space-y-4">
                <div className="grid gap-2 sm:grid-cols-2">
                    {permissions.map((permission) => (
                        <label key={permission.id} className="flex cursor-pointer items-start gap-2 rounded-md border p-2 text-sm hover:bg-muted/50">
                            <input type="checkbox" className="mt-1 accent-[#00515F]" checked={form.data.permission_ids.includes(permission.id)} onChange={() => toggle(permission.id)} />
                            <span><span className="block font-medium">{permission.name}</span><span className="text-xs text-muted-foreground">{permission.key}</span></span>
                        </label>
                    ))}
                </div>
                <Button onClick={() => form.put(`/admin/roles-permissions/${role.id}`, { preserveScroll: true })} disabled={form.processing} className="bg-[#00515F]">
                    <Save className="mr-2 size-4" />{form.processing ? 'Saving...' : 'Save permissions'}
                </Button>
            </CardContent>
        </Card>
    );
}
