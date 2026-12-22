import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { clientFields } from '@/components/office/client-fields';
import { FormDialog } from '@/components/office/form';
import { DataTable, PageHeader, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Client = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    projects_count: number;
    contacts_count: number;
    industry: string | null;
    status: string;
    owner: Person | null;
    last_contact: string | null;
};

export default function Clients({
    clients,
    users,
}: {
    clients: Client[];
    users: Option[];
}) {
    const [text, setText] = useState('');
    const shown = clients.filter((c) =>
        [c.name, c.email, c.phone, c.industry]
            .join(' ')
            .toLowerCase()
            .includes(text.toLowerCase()),
    );

    return (
        <>
            <PageHeader
                title={t('Clients')}
                subtitle={t('Organizations Allos works for')}
                icon="Handshake"
            >
                <FormDialog
                    trigger={t('Add client')}
                    icon="Plus"
                    title={t('Add client')}
                    fields={clientFields(users)}
                    action="/office/clients"
                />
            </PageHeader>
            <input
                type="search"
                className="form-input mb-4 max-w-64"
                placeholder={t('Find a client')}
                aria-label={t('Find a client')}
                value={text}
                onChange={(e) => setText(e.target.value)}
            />
            <DataTable
                rows={shown}
                empty={t('No clients found.')}
                icon="Handshake"
                columns={[
                    {
                        label: 'Name',
                        cell: (c) => (
                            <Link
                                href={`/office/clients/${c.id}`}
                                className="font-medium text-(--o-primary-dark) hover:underline"
                            >
                                {c.name}
                            </Link>
                        ),
                    },
                    { label: 'Phone', cell: (c) => c.phone ?? '–' },
                    { label: 'Industry', cell: (c) => c.industry ?? '–' },
                    { label: 'Responsible', cell: (c) => c.owner?.name ?? '–' },
                    {
                        label: 'Last contact',
                        cell: (c) => formatDate(c.last_contact),
                    },
                    { label: 'Projects', cell: (c) => c.projects_count },
                    {
                        label: 'Status',
                        cell: (c) => <Status value={c.status} />,
                    },
                ]}
            />
        </>
    );
}
