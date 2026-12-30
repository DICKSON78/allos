import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { customFields, customValues } from '@/components/office/crm';
import type { Custom, CustomField, Tag } from '@/components/office/crm';
import { DialogForm, FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { SubNav } from '@/components/office/sub-nav';
import { ActionButton, DataTable, Modal, Status } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney, toLocalInput } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

export const SalesNav = () => (
    <SubNav
        name="Sales"
        pages={[
            { path: '/office/crm', label: 'Overview', icon: 'Gauge' },
            { path: '/office/leads', label: 'Leads', icon: 'Funnel', also: ['/office/leads/'] },
            { path: '/office/deals', label: 'Deals', icon: 'Target', also: ['/office/deals/'] },
            { path: '/office/clients', label: 'Clients', icon: 'Handshake', also: ['/office/clients/'] },
            { path: '/office/contacts', label: 'Contacts', icon: 'AddressBook' },
            { path: '/office/follow-ups', label: 'Follow-ups', icon: 'Phone' },
            { path: '/office/crm/emails', label: 'Emails', icon: 'EnvelopeSimple', also: ['/office/crm/emails', '/office/crm/campaigns', '/office/crm/templates'] },
            { path: '/office/quotations', label: 'Quotations', icon: 'FileText', also: ['/office/quotations/', '/office/price-list'] },
            { path: '/office/sales-report', label: 'Report', icon: 'ChartLineUp' },
            { path: '/office/crm/setup', label: 'Set up', icon: 'GearSix', can: 'crm.admin', also: ['/office/crm/duplicates', '/office/crm/automation'] },
        ]}
    />
);

export type Lead = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    organization: string | null;
    service: string | null;
    message: string | null;
    notes: string | null;
    source: string;
    status: string;
    owner_id: number | null;
    owner: Person | null;
    client_id: number | null;
    client: Person | null;
    created_at: string;
    closed_at: string | null;
    value: number;
    expected_on: string | null;
    lost_reason: string | null;
    score: number;
    lost_note: string | null;
    custom: Custom;
    tags: Tag[];
    next_due?: string | null;
};

export type LeadChoices = {
    statuses: string[];
    /** Those somebody can choose. */
    open: string[];
    sources: string[];
    reasons: string[];
    services: string[];
    users: Option[];
    custom: CustomField[];
};

const named = (list: string[]): Option[] =>
    list.map((x) => ({ id: x, name: label(x) }));

/** Converting and losing have their own buttons, so the form offers the open statuses only. */
export const leadFields = (c: LeadChoices, lead?: Lead): FieldDef[] => [
    { name: 'name', label: 'Name', required: true, half: true },
    { name: 'organization', label: 'Organization', half: true },
    { name: 'email', label: 'Email', type: 'email', required: true, half: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'service', label: 'Interested in', half: true, placeholder: c.services[0] },
    { name: 'source', label: 'Where the lead came from', type: 'select', options: named(c.sources), half: true },
    {
        name: 'status',
        label: 'Status',
        type: 'select',
        options: named(lead && !c.open.includes(lead.status) ? [lead.status, ...c.open] : c.open),
        half: true,
    },
    { name: 'owner_id', label: 'Responsible', type: 'select', options: c.users, none: 'Nobody yet', half: true },
    { name: 'value', label: 'Expected value (TZS)', half: true, placeholder: '5,000,000' },
    { name: 'expected_on', label: 'Expected to close on', type: 'date', half: true },
    ...customFields(c.custom),
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 3 },
];

export const leadValues = (l: Lead, custom: CustomField[]) => ({
    ...customValues(custom, l.custom),
    name: l.name,
    organization: l.organization,
    email: l.email,
    phone: l.phone,
    service: l.service,
    source: l.source,
    status: l.status,
    owner_id: l.owner_id,
    value: l.value || null,
    expected_on: l.expected_on,
    notes: l.notes,
});

/** Asks why before a lead or a deal is marked as lost. */
export function LostDialog({
    lead,
    deal,
    reasons,
    onClose,
}: {
    lead: { id: number; name: string } | null;
    deal?: boolean;
    reasons: string[];
    onClose: () => void;
}) {
    return (
        <Modal
            open={!!lead}
            onClose={onClose}
            title={t('Mark as lost')}
            subtitle={lead?.name}
        >
            {lead && (
                <DialogForm
                    fields={[
                        { name: 'lost_reason', label: 'Why was it lost?', type: 'select', options: named(reasons), required: true },
                        { name: 'lost_note', label: 'Details', placeholder: t('Optional') },
                    ]}
                    extra={deal ? { to: 'lost' } : { status: 'lost' }}
                    action={`/office/${deal ? 'deals' : 'leads'}/${lead.id}/move`}
                    submit="Mark as lost"
                    onDone={onClose}
                />
            )}
        </Modal>
    );
}

export type Contact = {
    id: number;
    type: string;
    subject: string;
    notes: string | null;
    due_at: string | null;
    done_at: string | null;
    owner_id: number;
    owner: Person;
    lead_id: number | null;
    client_id: number | null;
    lead?: { id: number; name: string; organization: string | null } | null;
    client?: Person | null;
    deal_id: number | null;
    deal?: { id: number; title: string } | null;
};

const icons: Record<string, IconName> = {
    call: 'Phone',
    meeting: 'UsersThree',
    email: 'EnvelopeSimple',
    visit: 'MapPin',
    demo: 'Laptop',
    task: 'ListChecks',
    whatsapp: 'ChatCircleText',
    note: 'PencilSimple',
};

const contactFields = (types: string[], users: Option[], when: string, required = true): FieldDef[] => [
    { name: 'type', label: 'Type', type: 'select', options: named(types), half: true },
    { name: 'due_at', label: when, type: 'datetime-local', required, half: true },
    { name: 'subject', label: 'What is it about?', required: true },
    { name: 'owner_id', label: 'Who', type: 'select', options: users, none: 'Me' },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 3 },
];

/** Plan a follow-up, or write down a contact that already took place. */
export function ContactButtons({
    types,
    users,
    on,
}: {
    types: string[];
    users: Option[];
    on: { lead_id: number } | { client_id: number } | { deal_id: number };
}) {
    return (
        <span className="inline-flex flex-wrap gap-1.5">
            <FormDialog
                trigger={t('Log a contact')}
                icon="Check"
                small
                variant="outline"
                title={t('Log a contact')}
                subtitle={t('Something that already took place')}
                fields={contactFields(types, users, 'When', false)}
                initial={{ due_at: toLocalInput(new Date().toISOString()) }}
                extra={{ ...on, done: true }}
                action="/office/follow-ups"
            />
            <FormDialog
                trigger={t('Plan')}
                icon="Plus"
                small
                title={t('Plan a follow-up')}
                fields={contactFields(types, users, 'When')}
                extra={on}
                action="/office/follow-ups"
            />
        </span>
    );
}

export function ContactList({
    contacts,
    types,
    users,
    about,
}: {
    contacts: Contact[];
    types: string[];
    users: Option[];
    /** Show which lead or client each one is about. */
    about?: boolean;
}) {
    const [closing, setClosing] = useState<Contact | null>(null);
    const now = new Date().toISOString();

    return (
        <>
            <ul className="divide-y divide-(--o-border)">
                {contacts.map((c) => {
                    const late = !c.done_at && !!c.due_at && c.due_at < now;

                    return (
                        <li key={c.id} className="flex items-start gap-3 py-3">
                            <span className="icon-tile shrink-0">
                                <Icon name={icons[c.type] ?? 'ListChecks'} size={16} label={label(c.type)} />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="font-medium break-words">{c.subject}</p>
                                {about && <About contact={c} />}
                                {!about && c.deal && (
                                    <Link href={`/office/deals/${c.deal.id}`} className="text-xs font-medium text-(--o-primary-dark) hover:underline">{c.deal.title}</Link>
                                )}
                                {c.notes && (
                                    <p className="mt-0.5 break-words whitespace-pre-line">{c.notes}</p>
                                )}
                                <p className="mt-0.5 text-xs text-(--o-muted)">
                                    {late && (
                                        <span className="mr-1.5 font-medium text-(--o-danger)">{t('Overdue')}</span>
                                    )}
                                    {formatDateTime(c.done_at ?? c.due_at)} · {c.owner.name}
                                </p>
                            </div>
                            <span className="inline-flex shrink-0 gap-1.5">
                                {c.done_at ? (
                                    <ActionButton
                                        href={`/office/follow-ups/${c.id}/toggle`}
                                        icon="ArrowClockwise"
                                        title={t('Open again')}
                                    />
                                ) : (
                                    <button
                                        type="button"
                                        className="btn-primary btn-xs"
                                        onClick={() => setClosing(c)}
                                    >
                                        <Icon name="Check" size={14} />
                                        {t('Done')}
                                    </button>
                                )}
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit follow-up')}
                                    fields={contactFields(types, users, 'When')}
                                    initial={{
                                        type: c.type,
                                        subject: c.subject,
                                        notes: c.notes,
                                        owner_id: c.owner_id,
                                        due_at: toLocalInput(c.done_at ?? c.due_at),
                                    }}
                                    action={`/office/follow-ups/${c.id}`}
                                    method="put"
                                />
                                <ActionButton
                                    href={`/office/follow-ups/${c.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t('Remove this follow-up?')}
                                />
                            </span>
                        </li>
                    );
                })}
            </ul>
            <Modal
                open={!!closing}
                onClose={() => setClosing(null)}
                title={t('What came out of it?')}
                subtitle={closing?.subject}
            >
                {closing && (
                    <DialogForm
                        fields={[{ name: 'notes', label: 'Result', type: 'textarea', rows: 4 }]}
                        initial={{ notes: closing.notes }}
                        action={`/office/follow-ups/${closing.id}/toggle`}
                        submit="Mark as done"
                        onDone={() => setClosing(null)}
                    />
                )}
            </Modal>
        </>
    );
}

/** The client with the deal, or the lead when there is no client yet. */
function About({ contact: c }: { contact: Contact }) {
    const links: [string, string][] = [
        ...(c.client ? ([[`/office/clients/${c.client.id}`, c.client.name]] as [string, string][]) : []),
        ...(c.deal ? ([[`/office/deals/${c.deal.id}`, c.deal.title]] as [string, string][]) : []),
        ...(!c.client && c.lead ? ([[`/office/leads/${c.lead.id}`, c.lead.organization || c.lead.name]] as [string, string][]) : []),
    ];

    return (
        <span className="flex flex-wrap gap-x-2 text-xs font-medium text-(--o-primary-dark)">
            {links.map(([href, name]) => <Link key={href} href={href} className="hover:underline">{name}</Link>)}
        </span>
    );
}

export type QuoteSummary = {
    id: number;
    number: string;
    title: string;
    currency: string;
    total: number;
    issued_on: string;
    display_status: string;
};

export function QuoteTable({ quotations }: { quotations: QuoteSummary[] }) {
    return (
        <DataTable
            rows={quotations}
            empty={t('No quotations yet.')}
            icon="FileText"
            columns={[
                {
                    label: 'Quotation',
                    cell: (q) => (
                        <Link href={`/office/quotations/${q.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                            {q.number}
                            <span className="block text-xs font-normal text-(--o-muted)">{q.title}</span>
                        </Link>
                    ),
                },
                { label: 'Issued', cell: (q) => formatDate(q.issued_on) },
                {
                    label: 'Total',
                    className: 'text-right tabular-nums whitespace-nowrap',
                    cell: (q) => formatMoney(q.total, q.currency),
                },
                { label: 'Status', cell: (q) => <Status value={q.display_status} /> },
            ]}
        />
    );
}
