import type { Auth } from '@/types/auth';
import type { NotificationResource } from '@/types/notification';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            notifications: NotificationResource[];
            unread_notifications_count: number;
            [key: string]: unknown;
        };
    }
}
