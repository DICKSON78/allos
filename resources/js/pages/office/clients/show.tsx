import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { ContractTable } from '@/components/office/contracts';
import type { ContractRow } from '@/components/office/contracts';
import { TicketTable } from '@/components/office/support';
import type { TicketRow } from '@/components/office/support';
import { clientFields } from '@/components/office/client-fields';
import { FilesPanel } from '@/components/office/files-panel';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ContactButtons,
    ContactList,
    QuoteTable,
} from '@/components/office/sales';
import type { Contact, QuoteSummary } from '@/components/office/sales';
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
import type { Attachment, Option, Person } from '@/types/office';
import { StatementButtons } from '../finance/ageing';

type Props = {
    client: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
        address: string | null;
        tax_id: string | null;
        notes: string | null;
        status: string;
        industry: string | null;
        website: string | null;
        owner_id: number | null;
        owner: Person | null;
        attachments: Attachment[];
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
    activities: Contact[];
    quotations: QuoteSummary[];
    /** Null for people who may not read contracts. */
    contracts: ContractRow[] | null;
    /** Null for people who have nothing to see in support. */
    tickets: TicketRow[] | null;
    types: string[];
    users: Option[];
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

export default function ClientPage({
    client,
    invoices,
    canDelete,
    activities,
    quotations,
    types,
    users,
    contracts,
    tickets,
}: Props) {
    const { can } = usePage().props.auth;
    const { name, email, phone, address, tax_id, notes } = client;
    const { status, industry, website, owner_id } = client;

    return (
        <>
            <PageHeader
                title={name}
                subtitle={[email, phone].filter(Boolean).join(' · ')}
                icon="Handshake"
                back="/office/clients"
                badge={<Status value={status} />}
            >
                <Link
                    href={`/office/quotations/create?client=${client.id}`}
                    className="btn-primary"
                >
                    {t('New quotation')}
                </Link>
                <FormDialog
                    trigger={t('Edit')}
                    icon="PencilSimple"
                    variant="outline"
                    title={t('Edit client')}
                    fields={clientFields(users)}
                    initial={{ name, email, phone, address, tax_id, notes, status, industry, website, owner_id }}
                    action={`/office/clients/${client.id}`}
                    method="put"
                />
                {invoices.length > 0 && can.includes('finance.view') && <StatementButtons client={client} currency={invoices[0].currency} />}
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
                                ['Industry', industry],
                                ['Website', website],
                                ['Responsible', client.owner?.name],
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
                    <FilesPanel
                        files={client.attachments}
                        action={`/office/clients/${client.id}/files`}
                    />
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel
                        title={t('Follow-ups')}
                        icon="Phone"
                        actions={
                            <ContactButtons
                                types={types}
                                users={users}
                                on={{ client_id: client.id }}
                            />
                        }
                    >
                        {activities.length === 0 && (
                            <Empty
                                icon="Phone"
                                message={t('No contact yet.')}
                            />
                        )}
                        <ContactList
                            contacts={activities}
                            types={types}
                            users={users}
                        />
                    </Panel>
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
                    {contracts && (
                        <Panel title={t('Contracts')} icon="Signature" actions={<Link href={`/office/contracts/create?client=${client.id}`} className="btn-outline btn-xs"><Icon name="Plus" size={14} /> {t('Add')}</Link>}>
                            <ContractTable short contracts={contracts} empty={t('No contracts.')} />
                        </Panel>
                    )}
                    {tickets && (
                        <Panel title={t('Support')} icon="Lifebuoy" actions={<Link href={`/office/support?queue=all&client=${client.id}`} className="btn-outline btn-xs">{t('See all')}</Link>}>
                            <TicketTable short tickets={tickets} empty={t('No tickets.')} />
                        </Panel>
                    )}
                    <QuoteTable quotations={quotations} />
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
