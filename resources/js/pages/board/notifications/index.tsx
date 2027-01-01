import { Head, Link, router } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';

type BoardNotification = {
    id: string;
    read_at: string | null;
    created_at: string;
    data: { message?: string; title?: string; meeting_id?: number; action_id?: number; reference_number?: string; event?: string };
};

export default function NotificationsIndex({ notifications, unreadCount }: { notifications: { data: BoardNotification[] }; unreadCount: number }) {
    const destination = (notification: BoardNotification) => notification.data.meeting_id
        ? `/board/meetings/${notification.data.meeting_id}`
        : notification.data.action_id ? '/board/actions' : '/board/notifications';

    return (
        <>
            <Head title="Notifications" />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex items-center justify-between gap-3"><div><h1 className="text-2xl font-semibold text-[#00515F]">Notifications</h1><p className="text-sm text-muted-foreground">{unreadCount} unread notification{unreadCount === 1 ? '' : 's'}.</p></div>{unreadCount > 0 && <Button variant="outline" onClick={() => router.post('/board/notifications/read-all')}><CheckCheck className="mr-2 size-4" />Mark all as read</Button>}</div>
                <Card><CardHeader><CardTitle>Recent activity</CardTitle></CardHeader><CardContent className="space-y-2">
                    {notifications.data.map((notification) => <div key={notification.id} className={`flex items-center justify-between gap-3 rounded-lg border p-3 ${notification.read_at ? '' : 'border-cyan-200 bg-cyan-50/50'}`}>
                        <Link href={destination(notification)} className="flex min-w-0 items-start gap-3">
                            <Bell className="mt-1 size-4 shrink-0 text-[#00ADC5]" />
                            <span className="min-w-0"><span className="block font-medium">{notification.data.title ?? notification.data.reference_number ?? 'Board update'}</span><span className="block text-sm text-muted-foreground">{notification.data.message ?? 'There is a new board update.'}</span><span className="mt-1 block text-xs text-muted-foreground">{new Date(notification.created_at).toLocaleString()}</span></span>
                        </Link>
                        <div className="flex shrink-0 items-center gap-2">{!notification.read_at && <Badge variant="secondary">Unread</Badge>}{!notification.read_at && <Button size="sm" variant="ghost" onClick={() => router.patch(`/board/notifications/${notification.id}/read`)}>Mark read</Button>}</div>
                    </div>)}
                    {!notifications.data.length && <p className="py-10 text-center text-sm text-muted-foreground">No notifications yet.</p>}
                </CardContent></Card>
            </div>
        </>
    );
}
