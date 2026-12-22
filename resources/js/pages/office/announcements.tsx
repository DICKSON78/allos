import { usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    Empty,
    PageHeader,
    Pagination,
} from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated, Person } from '@/types/office';

type Announcement = {
    id: number;
    title: string;
    body: string;
    pinned: boolean;
    user: Person;
    created_at: string;
};

const fields: FieldDef[] = [
    { name: 'title', label: 'Title', required: true },
    {
        name: 'body',
        label: 'Message',
        type: 'textarea',
        rows: 6,
        required: true,
    },
    { name: 'pinned', label: 'Keep at the top', type: 'checkbox' },
];

export default function Announcements({
    announcements,
}: {
    announcements: Paginated<Announcement>;
}) {
    const manage = usePage().props.auth.can.includes('office.manage');

    return (
        <>
            <PageHeader
                title={t('Announcements')}
                subtitle={t('News for the whole office')}
                icon="Megaphone"
            >
                {manage && (
                    <FormDialog
                        trigger={t('New announcement')}
                        icon="Plus"
                        title={t('New announcement')}
                        subtitle={t(
                            'Everyone is notified in the office and by email.',
                        )}
                        fields={fields}
                        action="/office/announcements"
                        submit="Publish"
                    />
                )}
            </PageHeader>
            {announcements.data.length === 0 && (
                <div className="card">
                    <Empty icon="Megaphone" message={t('No announcements.')} />
                </div>
            )}
            <div className="grid max-w-3xl gap-4">
                {announcements.data.map((a) => (
                    <article key={a.id} className="card">
                        <div className="flex items-start gap-3">
                            <h2 className="flex-1 text-lg font-semibold">
                                {a.title}
                            </h2>
                            {a.pinned && (
                                <Icon
                                    name="PushPin"
                                    size={18}
                                    label={t('Pinned')}
                                    className="text-(--o-primary)"
                                />
                            )}
                            {manage && (
                                <>
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit announcement')}
                                        fields={fields}
                                        initial={{
                                            title: a.title,
                                            body: a.body,
                                            pinned: a.pinned,
                                        }}
                                        action={`/office/announcements/${a.id}`}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={`/office/announcements/${a.id}`}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Delete')}
                                        confirm={t('Delete this announcement?')}
                                    />
                                </>
                            )}
                        </div>
                        <p className="mt-2 break-words whitespace-pre-line">
                            {a.body}
                        </p>
                        <p className="mt-4 text-xs text-(--o-muted)">
                            {a.user.name} · {formatDateTime(a.created_at)}
                        </p>
                    </article>
                ))}
            </div>
            <Pagination page={announcements} />
        </>
    );
}
