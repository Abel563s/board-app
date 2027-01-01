import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { NavUser } from '@/components/nav-user';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const {
        boardPermissions,
        unreadBoardNotifications,
        recentBoardNotifications,
    } = usePage().props;

    return (
        <header className="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <div className="min-w-0 truncate">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>
            <div className="ml-auto flex shrink-0 items-center gap-1">
                {boardPermissions.includes('notifications.view') && (
                    <DropdownMenu
                        onOpenChange={(open) => {
                            if (open) {
                                router.reload({
                                    only: [
                                        'recentBoardNotifications',
                                        'unreadBoardNotifications',
                                    ],
                                });
                            }
                        }}
                    >
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="relative size-9"
                                aria-label={`Notifications, ${unreadBoardNotifications} unread`}
                            >
                                <Bell className="size-5 opacity-80" />
                                {unreadBoardNotifications > 0 && (
                                    <span className="absolute -right-0.5 -top-0.5 min-w-4 rounded-full bg-[#00ADC5] px-1 text-[10px] leading-4 text-white">
                                        {unreadBoardNotifications > 99
                                            ? '99+'
                                            : unreadBoardNotifications}
                                    </span>
                                )}
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            className="max-h-[min(28rem,calc(100vh-6rem))] w-80 overflow-y-auto"
                        >
                            <DropdownMenuLabel>
                                Notifications
                                {unreadBoardNotifications > 0 && (
                                    <span className="ml-2 text-xs font-normal text-muted-foreground">
                                        {unreadBoardNotifications} unread
                                    </span>
                                )}
                            </DropdownMenuLabel>
                            <DropdownMenuSeparator />
                            {recentBoardNotifications.length > 0 ? (
                                recentBoardNotifications.map((notification) => {
                                    const destination = notification.data.meeting_id
                                        ? `/board/meetings/${notification.data.meeting_id}`
                                        : notification.data.action_id
                                          ? '/board/actions'
                                          : '/board/notifications';

                                    return (
                                        <DropdownMenuItem
                                            key={notification.id}
                                            asChild
                                            className="items-start whitespace-normal"
                                        >
                                            <Link
                                                href={destination}
                                                className="flex flex-col items-start gap-1"
                                                onClick={(event) => {
                                                    if (!notification.read_at) {
                                                        event.preventDefault();
                                                        router.patch(
                                                            `/board/notifications/${notification.id}/read`,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                                onSuccess: () =>
                                                                    router.visit(
                                                                        destination,
                                                                    ),
                                                            },
                                                        );
                                                    }
                                                }}
                                            >
                                                <span className="flex w-full items-center gap-2">
                                                    {!notification.read_at && (
                                                        <span className="size-2 shrink-0 rounded-full bg-[#00ADC5]" />
                                                    )}
                                                    <span className="truncate font-medium">
                                                        {notification.data.title ??
                                                            notification.data.reference_number ??
                                                            'Board update'}
                                                    </span>
                                                </span>
                                                <span className="line-clamp-2 text-xs text-muted-foreground">
                                                    {notification.data.message ??
                                                        'There is a new board update.'}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {new Date(
                                                        notification.created_at,
                                                    ).toLocaleString()}
                                                </span>
                                            </Link>
                                        </DropdownMenuItem>
                                    );
                                })
                            ) : (
                                <p className="px-2 py-4 text-center text-sm text-muted-foreground">
                                    No notifications yet.
                                </p>
                            )}
                            <DropdownMenuSeparator />
                            {unreadBoardNotifications > 0 && (
                                <>
                                    <DropdownMenuItem
                                        className="justify-center text-[#00515F]"
                                        onSelect={() =>
                                            router.post(
                                                '/board/notifications/read-all',
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Mark all as read
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                </>
                            )}
                            <DropdownMenuItem asChild>
                                <Link
                                    href="/board/notifications"
                                    className="justify-center font-medium text-[#00515F]"
                                >
                                    View all notifications
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
                <NavUser />
            </div>
        </header>
    );
}
