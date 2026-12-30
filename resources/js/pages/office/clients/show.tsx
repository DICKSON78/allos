import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { ContractTable } from '@/components/office/contracts';
import type { ContractRow } from '@/components/office/contracts';
import { TicketTable } from '@/components/office/support';
import type { TicketRow } from '@/components/office/support';
import { clientFields } from '@/components/office/client-fields';
import { DealTable, History, Tags, customFacts, customValues, sums } from '@/components/office/crm';
import type { Custom, CustomField, DealRow, HistoryPage, Tag } from '@/components/office/crm';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { EmailsPanel } from '@/components/office/mail';
import type { MailPanel } from '@/components/office/mail';
import {
    ContactButtons,
    ContactList,
    QuoteTable,
    SalesNav,
} from '@/components/office/sales';
import type { Contact, QuoteSummary } from '@/components/office/sales';
import {
    ActionButton,
    DataTable,
    Empty,
    PageHeader,
    Panel,
    StatTile,
    Status,
} from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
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
            is_primary: boolean;
        }[];
        source: string | null;
        custom: Custom;
        tags: Tag[];
        created_at: string;
        projects: { id: number; name: string; status: string }[];
    };
    canDelete: boolean;
    planned: Contact[];
    lastContact: string | null;
    mail: MailPanel;
    history: HistoryPage;
    kinds: string[];
    deals: DealRow[];
    sources: string[];
    custom: CustomField[];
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
    { name: 'name', label: 'Name', required: true },
    { name: 'position', label: 'Position' },
    { name: 'email', label: 'Email', type: 'email', half: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'is_primary', label: 'The first person to talk to', type: 'checkbox' },
];

export default function ClientPage(props: Props) {
    const { client, invoices, canDelete, planned, history, kinds, deals, quotations, types, users, contracts, tickets, custom } = props;
    const { can } = usePage().props.auth;
    const { name, email, phone, address, tax_id, notes } = client;
    const { status, industry, website, owner_id, source } = client;
    const open = deals.filter((d) => d.status === 'open');

    return (
        <>
            <PageHeader title={name} subtitle={[email, phone].filter(Boolean).join(' · ')} icon="Handshake" back="/office/clients" badge={<Status value={status} />}>
                <Link href={`/office/quotations/create?client=${client.id}`} className="btn-primary">{t('New quotation')}</Link>
                <FormDialog
                    trigger={t('Edit')}
                    icon="PencilSimple"
                    variant="outline"
                    title={t('Edit client')}
                    fields={clientFields(props)}
                    initial={{ name, email, phone, address, tax_id, notes, status, industry, website, owner_id, source, ...customValues(custom, client.custom) }}
                    action={`/office/clients/${client.id}`}
                    method="put"
                />
                {invoices.length > 0 && can.includes('finance.view') && <StatementButtons client={client} currency={invoices[0].currency} />}
                {canDelete && <ActionButton href={`/office/clients/${client.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this client and its contacts?')} />}
            </PageHeader>
            <SalesNav />
            <Tags on="client" id={client.id} tags={client.tags} />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Open deals')} value={open.length ? sums(open) || open.length : '–'} icon="Target" />
                <StatTile name={t('Won so far')} value={sums(deals.filter((d) => d.status === 'won')) || '–'} icon="CheckCircle" />
                <StatTile name={t('Last contact')} value={formatDate(props.lastContact)} icon="Phone" />
                <StatTile name={t('Client since')} value={formatDate(client.created_at)} icon="CalendarBlank" />
            </div>
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_420px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Next steps')} icon="CalendarCheck" actions={<ContactButtons types={types} users={users} on={{ client_id: client.id }} />}>
                        {planned.length === 0 && <Empty icon="CalendarCheck" message={t('Nothing planned. Plan the next step.')} />}
                        <ContactList contacts={planned} types={types} users={users} />
                    </Panel>
                    <EmailsPanel mail={props.mail} on="client" id={client.id} />
                    <DealTable deals={deals} empty={t('No deals yet.')} />
                    <Panel title={t('Everything that happened')} icon="Clock">
                        <History first={history} kinds={kinds} url={`/office/clients/${client.id}/history`} />
                    </Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Contacts')} icon="AddressBook" actions={<FormDialog trigger={t('Add')} icon="Plus" small variant="outline" title={t('Add contact')} fields={contactFields} action={`/office/clients/${client.id}/contacts`} />}>
                        {client.contacts.length === 0 && <Empty icon="AddressBook" message={t('No contacts.')} />}
                        <ul className="divide-y divide-(--o-border)">
                            {client.contacts.map((c) => (
                                <li key={c.id} className="flex items-center justify-between gap-3 py-3">
                                    <span className="min-w-0">
                                        <span className="font-medium">{c.name}</span>
                                        {c.is_primary && <span className="ml-2 text-xs text-(--o-muted)">{t('First contact')}</span>}
                                        {c.position && <span className="block text-xs text-(--o-muted)">{c.position}</span>}
                                        <span className="flex flex-wrap gap-x-3 text-xs text-(--o-primary-dark)">
                                            {c.email && <a href={`mailto:${c.email}`} className="break-all hover:underline">{c.email}</a>}
                                            {c.phone && <a href={`tel:${c.phone.replaceAll(' ', '')}`} className="hover:underline">{c.phone}</a>}
                                        </span>
                                    </span>
                                    <span className="inline-flex shrink-0 gap-1.5">
                                        <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit contact')} fields={contactFields} initial={{ name: c.name, position: c.position, email: c.email, phone: c.phone, is_primary: c.is_primary }} action={`/office/contacts/${c.id}`} method="put" />
                                        <ActionButton href={`/office/contacts/${c.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this contact?')} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title={t('Details')} icon="Info">
                        <Facts
                            rows={[
                                ['Responsible', client.owner?.name],
                                ['Industry', industry],
                                ['Website', website && <a href={website} target="_blank" rel="noopener noreferrer" className="break-all text-(--o-primary-dark) hover:underline">{website.replace(/^https?:\/\//, '')}</a>],
                                ['Address', address && <span className="whitespace-pre-line">{address}</span>],
                                ['TIN', tax_id],
                                ['Source', source && label(source)],
                                ...customFacts(custom, client.custom),
                            ]}
                        />
                        {notes && <p className="mt-4 border-t border-(--o-border) pt-4 break-words whitespace-pre-line">{notes}</p>}
                    </Panel>
                    {client.projects.length > 0 && (
                        <Panel title={t('Projects')} icon="Kanban">
                            <ul className="space-y-3">
                                {client.projects.map((p) => (
                                    <li key={p.id} className="flex justify-between gap-3">
                                        <Link href={`/office/projects/${p.id}`} className="font-medium hover:text-(--o-primary)">{p.name}</Link>
                                        <Status value={p.status} />
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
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
                    {quotations.length > 0 && <QuoteTable quotations={quotations} />}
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
                    <FilesPanel files={client.attachments} action={`/office/clients/${client.id}/files`} />
                </div>
            </div>
        </>
    );
}
