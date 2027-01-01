import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            boardPermissions: string[];
            unreadBoardNotifications: number;
            recentBoardNotifications: {
                id: string;
                data: {
                    title?: string;
                    message?: string;
                    meeting_id?: number;
                    action_id?: number;
                    reference_number?: string;
                };
                read_at: string | null;
                created_at: string;
            }[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
