import { Link } from '@inertiajs/react';
import { clientFields } from '@/components/office/client-fields';
import { FormDialog } from '@/components/office/form';
import { DataTable, PageHeader } from '@/components/office/ui';
import { t } from '@/lib/i18n';

type Client = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    projects_count: number;
    contacts_count: number;
};

export default function Clients({ clients }: { clients: Client[] }) {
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
                    fields={clientFields}
                    action="/office/clients"
                />
            </PageHeader>
            <DataTable
                rows={clients}
                empty={t('No clients yet.')}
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
                    { label: 'Email', cell: (c) => c.email ?? '–' },
                    { label: 'Phone', cell: (c) => c.phone ?? '–' },
                    { label: 'Contacts', cell: (c) => c.contacts_count },
                    { label: 'Projects', cell: (c) => c.projects_count },
                ]}
            />
        </>
    );
}
