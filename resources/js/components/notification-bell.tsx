import { router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { markAllRead, read } from '@/routes/notifications';

function formattedTime(value: string): string {
    return new Date(value).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function NotificationBell() {
    const { notifications, unread_notifications_count } = usePage().props;
    const items = notifications ?? [];

    const openNotification = (id: string, url: string) => {
        router.post(
            read(id).url,
            {},
            {
                preserveScroll: true,
                onFinish: () => router.visit(url),
            },
        );
    };

    const markEverythingAsRead = () => {
        router.post(markAllRead().url, {}, { preserveScroll: true });
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative h-9 w-9 cursor-pointer"
                    aria-label="Notifikasi"
                >
                    <Bell className="!size-5 opacity-80" />
                    {unread_notifications_count > 0 && (
                        <span className="absolute top-0.5 right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-medium text-white">
                            {unread_notifications_count > 9
                                ? '9+'
                                : unread_notifications_count}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-80" align="end">
                <DropdownMenuLabel>Notifikasi</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {items.length === 0 ? (
                    <p className="px-2 py-4 text-center text-sm text-muted-foreground">
                        Belum ada notifikasi.
                    </p>
                ) : (
                    items.map((notification) => (
                        <DropdownMenuItem
                            key={notification.id}
                            className={cn(
                                'flex cursor-pointer flex-col items-start gap-1 py-2',
                                notification.read_at === null &&
                                    'bg-neutral-100 dark:bg-neutral-800',
                            )}
                            onClick={() =>
                                openNotification(
                                    notification.id,
                                    notification.data.url,
                                )
                            }
                        >
                            <span className="text-sm font-medium">
                                Pengajuan {notification.data.module_label} Baru
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {notification.data.requester_name}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {formattedTime(notification.created_at)}
                            </span>
                        </DropdownMenuItem>
                    ))
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    className="cursor-pointer justify-center text-sm"
                    disabled={unread_notifications_count === 0}
                    onClick={markEverythingAsRead}
                >
                    Tandai semua dibaca
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
