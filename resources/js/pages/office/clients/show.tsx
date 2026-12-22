import { Link } from '@inertiajs/react';
import { clientFields } from '@/components/office/client-fields';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    Empty,
    PageHeader,
    Panel,
    Status,
} from '@/components/office/ui';
import { formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';

type Props = {
    client: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
        address: string | null;
        tax_id: string | null;
        notes: string | null;
        contacts: {
            id: number;
            name: string;
            position: string | null;
            email: string | null;
            phone: string | null;
        }[];
        projects: { id: number; name: string; status: string }[];
    };
    canDelete: boolean;
    invoices: {
        id: number;
        number: string;
        currency: string;
        total: number;
        display_status: string;
    }[];
};

const contactFields: FieldDef[] = [
                                    {
                                        name: 'name',
                                        label: 'Name',
                                        required: true,
                                    },
                                    { name: 'position', label: 'Position' },
                                    {
                                        name: 'email',
                                        label: 'Email',
                                        type: 'email',
                                        half: true,
                                    },
                                    {
                                        name: 'phone',
                                        label: 'Phone',
                                        half: true,
                                    },
                                ];

export default function ClientPage({ client, invoices, canDelete }: Props) {
    const { name, email, phone, address, tax_id, notes } = client;

    return (
        <>
            <PageHeader
                title={name}
                subtitle={[email, phone].filter(Boolean).join(' · ')}
                icon="Handshake"
                back="/office/clients"
            >
                <FormDialog
                    trigger={t('Edit')}
                    icon="PencilSimple"
                    variant="outline"
                    title={t('Edit client')}
                    fields={clientFields}
                    initial={{ name, email, phone, address, tax_id, notes }}
                    action={`/office/clients/${client.id}`}
                    method="put"
                />
                {canDelete && (
                    <ActionButton
                        href={`/office/clients/${client.id}`}
                        method="delete"
                        icon="Trash"
                        title={t('Delete')}
                        confirm={t('Delete this client and its contacts?')}
                    />
                )}
            </PageHeader>
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <div className="grid gap-5">
                    <Panel title={t('Details')} icon="Info">
                        <dl className="space-y-3">
                            {[
                                ['Address', address],
                                ['TIN', tax_id],
                                ['Notes', notes],
                            ].map(([k, v]) => (
                                <div key={k}>
                                    <dt className="text-xs text-(--o-muted)">
                                        {t(k!)}
                                    </dt>
                                    <dd className="whitespace-pre-line">
                                        {v || '–'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Panel>
                    <Panel title={t('Projects')} icon="Kanban">
                        {client.projects.length === 0 && (
                            <Empty message={t('No projects.')} />
                        )}
                        <ul className="space-y-3">
                            {client.projects.map((p) => (
                                <li key={p.id} className="flex justify-between">
                                    <Link
                                        href={`/office/projects/${p.id}`}
                                        className="font-medium hover:text-(--o-primary)"
                                    >
                                        {p.name}
                                    </Link>
                                    <Status value={p.status} />
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel
                        title={t('Contacts')}
                        icon="AddressBook"
                        actions={
                            <FormDialog
                                trigger={t('Add')}
                                icon="Plus"
                                small
                                variant="outline"
                                title={t('Add contact')}
                                fields={contactFields}
                                action={`/office/clients/${client.id}/contacts`}
                            />
                        }
                    >
                        {client.contacts.length === 0 && (
                            <Empty message={t('No contacts.')} />
                        )}
                        <ul className="divide-y divide-(--o-border)">
                            {client.contacts.map((c) => (
                                <li
                                    key={c.id}
                                    className="flex items-center justify-between gap-3 py-3"
                                >
                                    <span>
                                        <span className="font-medium">
                                            {c.name}
                                        </span>
                                        <span className="block text-xs text-(--o-muted)">
                                            {[c.position, c.email, c.phone]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                    <span className="inline-flex shrink-0 gap-1.5">
                                        <FormDialog
                                            icon="PencilSimple"
                                            small
                                            variant="outline"
                                            triggerTitle={t('Edit')}
                                            title={t('Edit contact')}
                                            fields={contactFields}
                                            initial={{ name: c.name, position: c.position, email: c.email, phone: c.phone }}
                                            action={`/office/contacts/${c.id}`}
                                            method="put"
                                        />
                                        <ActionButton
                                            href={`/office/contacts/${c.id}`}
                                            method="delete"
                                            icon="Trash"
                                            title={t('Delete')}
                                            confirm={t('Delete this contact?')}
                                        />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    {invoices.length > 0 && (
                        <DataTable
                            rows={invoices}
                            empty=""
                            columns={[
                                {
                                    label: 'Invoice',
                                    cell: (i) => (
                                        <Link
                                            href={`/office/invoices/${i.id}`}
                                            className="font-medium"
                                        >
                                            {i.number}
                                        </Link>
                                    ),
                                },
                                {
                                    label: 'Total',
                                    cell: (i) =>
                                        formatMoney(i.total, i.currency),
                                },
                                {
                                    label: 'Status',
                                    cell: (i) => (
                                        <Status value={i.display_status} />
                                    ),
                                },
                            ]}
                        />
                    )}
                </div>
            </div>
        </>
    );
}
