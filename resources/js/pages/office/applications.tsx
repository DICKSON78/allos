import { FormDialog } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    FileLinks,
    PageHeader,
    Status,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Attachment } from '@/types/office';

type Application = {
    id: number;
    name: string;
    email: string;
    phone: string;
    message: string | null;
    status: string;
    notes: string | null;
    created_at: string;
    attachments: Attachment[];
};

export default function Applications({
    vacancy,
    applications,
    statuses,
}: {
    vacancy: { id: number; title: string };
    applications: Application[];
    statuses: string[];
}) {
    return (
        <>
            <PageHeader
                title={t('Applications')}
                subtitle={vacancy.title}
                icon="Briefcase"
                back="/office/vacancies"
            />
            <DataTable
                rows={applications}
                empty={t('Nobody has applied yet.')}
                icon="Users"
                columns={[
                    {
                        label: 'Name',
                        cell: (a) => (
                            <>
                                <span className="font-medium">{a.name}</span>
                                {a.message && (
                                    <details className="text-xs">
                                        <summary className="cursor-pointer text-(--o-muted)">
                                            {t('Message')}
                                        </summary>
                                        <p className="mt-1 max-w-md break-words whitespace-pre-line">
                                            {a.message}
                                        </p>
                                    </details>
                                )}
                                {a.notes && (
                                    <p className="mt-1 max-w-md text-xs whitespace-pre-line text-(--o-muted)">
                                        {t('Notes')}: {a.notes}
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'Contact',
                        cell: (a) => (
                            <>
                                <a
                                    href={`mailto:${a.email}`}
                                    className="block hover:text-(--o-primary)"
                                >
                                    {a.email}
                                </a>
                                <a
                                    href={`tel:${a.phone}`}
                                    className="text-xs text-(--o-muted)"
                                >
                                    {a.phone}
                                </a>
                            </>
                        ),
                    },
                    {
                        label: 'CV',
                        cell: (a) => <FileLinks files={a.attachments} />,
                    },
                    { label: 'Date', cell: (a) => formatDate(a.created_at) },
                    {
                        label: 'Status',
                        cell: (a) => <Status value={a.status} />,
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (a) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={a.name}
                                    fields={[
                                        {
                                            name: 'status',
                                            label: 'Status',
                                            type: 'select',
                                            options: statuses.map((s) => ({
                                                id: s,
                                                name: label(s),
                                            })),
                                        },
                                        {
                                            name: 'notes',
                                            label: 'Notes',
                                            type: 'textarea',
                                            hint: 'Only seen in the office.',
                                        },
                                    ]}
                                    initial={{
                                        status: a.status,
                                        notes: a.notes,
                                    }}
                                    action={`/office/applications/${a.id}`}
                                    method="put"
                                />
                                <ActionButton
                                    href={`/office/applications/${a.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t(
                                        'Delete this application and its CV?',
                                    )}
                                />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
