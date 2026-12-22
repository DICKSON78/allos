import { Link } from '@inertiajs/react';
import {
    ActionButton,
    Empty,
    PageHeader,
    Pagination,
} from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Item = {
    id: string;
    title: string;
    body: string;
    read_at: string | null;
    created_at: string;
};

export default function Notifications({
    notifications,
}: {
    notifications: Paginated<Item>;
}) {
    return (
        <>
            <PageHeader title={t('Notifications')} icon="Bell">
                {notifications.data.some((n) => !n.read_at) && (
                    <ActionButton
                        href="/office/notifications/read"
                        icon="Check"
                    >
                        {t('Mark all as read')}
                    </ActionButton>
                )}
            </PageHeader>
            <div className="card max-w-3xl p-2!">
                {notifications.data.length === 0 && (
                    <Empty icon="Bell" message={t('No notifications yet.')} />
                )}
                {notifications.data.map((n) => (
                    <Link
                        key={n.id}
                        href={`/office/notifications/${n.id}`}
                        className={`notification-item ${n.read_at ? '' : 'unread'} grid-cols-[1fr_auto]!`}
                    >
                        {!n.read_at && <span className="notification-dot" />}
                        <span className="notification-copy">
                            <strong>{n.title}</strong>
                            <span>{n.body}</span>
                        </span>
                        <span className="notification-time">
                            {formatDateTime(n.created_at)}
                        </span>
                    </Link>
                ))}
            </div>
            <Pagination page={notifications} />
        </>
    );
}
