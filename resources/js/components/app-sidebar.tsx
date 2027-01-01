import { Link, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    LayoutGrid,
    Users,
    FileBarChart,
    BookOpen,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Board Meetings',
        href: '/board/meetings',
        icon: CalendarDays,
    },
    {
        title: 'Calendar',
        href: '/board/calendar',
        icon: CalendarDays,
    },
    {
        title: 'Roles & Users',
        href: '/board/members',
        icon: Users,
    },
    {
        title: 'Reports',
        href: '/board/reports',
        icon: FileBarChart,
    },
    {
        title: 'Guidelines & Resources',
        href: '/board/guidelines',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { boardPermissions } = usePage().props;
    const permissionByHref: Record<string, string> = {
        [dashboard().url]: 'dashboard.view',
        '/board/meetings': 'meetings.view',
        '/board/members': 'roles.manage',
        '/board/calendar': 'calendar.view',
        '/board/reports': 'reports.view',
        '/board/guidelines': 'guidelines.view',
    };
    const visibleMainNavItems = mainNavItems.filter((item) => {
        const href = typeof item.href === 'string' ? item.href : item.href.url;
        const permission = permissionByHref[href];

        return !permission || boardPermissions.includes(permission);
    });

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={visibleMainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavMain items={[]} />
            </SidebarFooter>
        </Sidebar>
    );
}
