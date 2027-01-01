import { Head } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

type Log = {
    id: number;
    activity: string;
    subject_type: string | null;
    subject_id: number | null;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string;
    user: { name: string; email: string } | null;
};

export default function AuditLogs({ logs }: { logs: { data: Log[] } }) {
    return (
        <>
            <Head title="Audit Logs" />
            <div className="space-y-5 p-4 md:p-6">
                <div><h1 className="text-2xl font-semibold text-[#00515F]">Audit Logs</h1><p className="text-sm text-muted-foreground">Read-only record of board governance changes.</p></div>
                <Card><CardHeader><CardTitle>Activity history</CardTitle></CardHeader><CardContent className="space-y-3">
                    {logs.data.map((log) => <div key={log.id} className="rounded-lg border p-3">
                        <div className="flex flex-wrap items-center justify-between gap-2"><div className="flex items-center gap-2"><Badge variant="secondary">{log.activity}</Badge><span className="text-sm font-medium">{log.user?.name ?? 'System'}</span></div><time className="text-xs text-muted-foreground">{new Date(log.created_at).toLocaleString()}</time></div>
                        <p className="mt-2 text-xs text-muted-foreground">{log.subject_type ? `${log.subject_type} #${log.subject_id}` : 'System event'}{log.ip_address ? ` · ${log.ip_address}` : ''}</p>
                        {(log.before || log.after) && <details className="mt-2 text-xs"><summary className="cursor-pointer">Change details</summary><pre className="mt-2 overflow-auto rounded bg-muted p-2">{JSON.stringify({ before: log.before, after: log.after }, null, 2)}</pre></details>}
                    </div>)}
                    {!logs.data.length && <p className="py-8 text-center text-sm text-muted-foreground">No activity has been recorded.</p>}
                </CardContent></Card>
            </div>
        </>
    );
}
