import { formatDateTime } from '@/lib/format';
import { label } from '@/lib/i18n';
import type { OfficeActivity } from '@/types/office';

/** What was done to a record, by whom and when. */
export function ActivityList({
    items,
}: {
    items: OfficeActivity[];
}) {
    return (
        <ul className="space-y-2 text-sm">
            {items.map((a) => (
                <li key={a.id}>
                    <strong className="font-medium">
                        {a.user?.name ?? label('system')}
                    </strong>{' '}
                    {a.description}
                    <span className="block text-xs text-(--o-muted)">
                        {formatDateTime(a.created_at)}
                    </span>
                </li>
            ))}
        </ul>
    );
}
