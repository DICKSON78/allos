import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { FilesPanel } from '@/components/office/files-panel';
import { DealTable, Tags, customFacts, typed } from '@/components/office/crm';
import type { DealRow } from '@/components/office/crm';
import { FormDialog, FormFields } from '@/components/office/form';
import type { FieldDef, FormValues } from '@/components/office/form';
import { EmailsPanel } from '@/components/office/mail';
import type { MailPanel } from '@/components/office/mail';
import { ContactButtons, ContactList, LostDialog, SalesNav, leadFields, leadValues } from '@/components/office/sales';
import type { Contact, Lead, LeadChoices } from '@/components/office/sales';
import { ActionButton, Empty, Modal, PageHeader, Panel, Status, showErrors } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, OfficeActivity, Option, Person } from '@/types/office';

type Props = LeadChoices & {
    lead: Lead & { attachments: Attachment[] };
    contacts: Contact[];
    deals: DealRow[];
    clients: Person[];
    pipelines: Option[];
    currencies: string[];
    activities: OfficeActivity[];
    similar: { leads: { id: number; name: string; organization: string | null; status: string }[]; clients: Person[] };
    mail: MailPanel;
    types: string[];
};

export default function LeadPage(props: Props) {
    const { lead, contacts, deals, activities, similar, types, users, reasons, custom } = props;
    const [losing, setLosing] = useState(false);
    const [converting, setConverting] = useState(() => lead.status !== 'converted' && new URLSearchParams(window.location.search).has('convert'));
    const url = `/office/leads/${lead.id}`;
    const open = props.open.includes(lead.status);
    const stages = props.open;
    const name = lead.organization || lead.name;
    const move = (status: string) => router.post(`${url}/move`, { status }, { preserveScroll: true, onError: showErrors });
    const facts: [string, React.ReactNode][] = [
        ['Contact person', lead.name],
        ['Email', <a key="e" href={`mailto:${lead.email}`} className="break-all text-(--o-primary-dark) hover:underline">{lead.email}</a>],
        ['Phone', lead.phone ? <a key="p" href={`tel:${lead.phone.replaceAll(' ', '')}`} className="text-(--o-primary-dark) hover:underline">{lead.phone}</a> : '–'],
        ['Interested in', lead.service ?? '–'],
        ['Score', lead.score],
        ['Source', label(lead.source)],
        ['Responsible', lead.owner?.name ?? t('Nobody yet')],
        ['Expected value', lead.value ? formatMoney(lead.value, 'TZS') : '–'],
        ['Expected to close on', formatDate(lead.expected_on)],
        ['Added', formatDate(lead.created_at)],
        ...customFacts(custom, lead.custom),
        ...(lead.closed_at ? ([['Closed', formatDate(lead.closed_at)]] as [string, string][]) : []),
    ];

    return (
        <>
            <PageHeader title={name} subtitle={lead.service ?? lead.email} icon="Funnel" back="/office/leads" badge={<Status value={lead.status} />}>
                <FormDialog
                    trigger={t('Edit')}
                    icon="PencilSimple"
                    variant="outline"
                    title={t('Edit lead')}
                    fields={leadFields(props, lead)}
                    initial={leadValues(lead, custom)}
                    action={url}
                    method="put"
                />
                {lead.status !== 'converted' && (
                    <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this lead with its follow-ups and files?')} />
                )}
                {lead.client ? (
                    <Link href={`/office/clients/${lead.client.id}`} className="btn-outline">
                        <Icon name="Handshake" size={16} /> {t('Open client')}
                    </Link>
                ) : (
                    open && (
                        <>
                            <button type="button" className="btn-outline" onClick={() => setLosing(true)}>
                                <Icon name="XCircle" size={16} /> {t('Lost')}
                            </button>
                            <button type="button" className="btn-primary" onClick={() => setConverting(true)}>
                                <Icon name="Handshake" size={16} /> {t('Convert')}
                            </button>
                        </>
                    )
                )}
            </PageHeader>
            <SalesNav />
            <Tags on="lead" id={lead.id} tags={lead.tags} />
            {open ? (
                <ol className="mb-5 flex flex-wrap gap-2" aria-label={t('Status')}>
                    {stages.map((s, i) => {
                        const at = stages.indexOf(lead.status);

                        return (
                            <li key={s} className="min-w-32 flex-1">
                                <button
                                    type="button"
                                    aria-current={s === lead.status ? 'step' : undefined}
                                    onClick={() => s !== lead.status && move(s)}
                                    className={cn(
                                        'w-full rounded-full border px-4 py-2 text-xs font-medium',
                                        i <= at ? 'border-(--o-primary) bg-(--o-primary) text-white' : 'border-(--o-border) bg-white hover:border-(--o-primary)',
                                    )}
                                >
                                    {label(s)}
                                </button>
                            </li>
                        );
                    })}
                </ol>
            ) : (
                lead.status === 'lost' && (
                    <p className="mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl bg-red-50 px-4 py-3 text-red-900">
                        <Icon name="XCircle" size={18} />
                        {t('Lost: :reason', { reason: label(lead.lost_reason ?? 'other') })}
                        {lead.lost_note && ` · ${lead.lost_note}`}
                        <button type="button" className="ml-auto font-medium underline" onClick={() => move('contacted')}>
                            {t('Open again')}
                        </button>
                    </p>
                )
            )}
            {(similar.leads.length > 0 || similar.clients.length > 0) && (
                <p className="mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900">
                    <Icon name="Info" size={18} />
                    {t('Same email or phone:')}
                    {similar.clients.map((c) => (
                        <Link key={`c${c.id}`} href={`/office/clients/${c.id}`} className="font-medium underline">
                            {c.name} ({t('client')})
                        </Link>
                    ))}
                    {similar.leads.map((l) => (
                        <Link key={l.id} href={`/office/leads/${l.id}`} className="font-medium underline">
                            {l.organization || l.name} ({label(l.status)})
                        </Link>
                    ))}
                </p>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Follow-ups')} icon="Phone" actions={<ContactButtons types={types} users={users} on={{ lead_id: lead.id }} />}>
                        {contacts.length === 0 && <Empty icon="Phone" message={t('No contact yet. Plan the first call.')} />}
                        <ContactList contacts={contacts} types={types} users={users} />
                    </Panel>
                    <EmailsPanel mail={props.mail} on="lead" id={lead.id} />
                    {deals.length > 0 && <DealTable deals={deals} empty="" />}
                    <Panel title={t('History')} icon="Clock">
                        <ActivityList items={activities} />
                    </Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Details')} icon="Info">
                        <dl className="space-y-3">
                            {facts.map(([k, v]) => (
                                <div key={k} className="flex justify-between gap-4">
                                    <dt className="shrink-0 text-(--o-muted)">{t(k)}</dt>
                                    <dd className="text-right font-medium">{v}</dd>
                                </div>
                            ))}
                        </dl>
                        {(['message', 'notes'] as const).map(
                            (k) =>
                                lead[k] && (
                                    <div key={k} className="mt-4 border-t border-(--o-border) pt-4">
                                        <p className="text-xs text-(--o-muted)">{label(k)}</p>
                                        <p className="mt-1 break-words whitespace-pre-line">{lead[k]}</p>
                                    </div>
                                ),
                        )}
                    </Panel>
                    <FilesPanel files={lead.attachments} action={`${url}/files`} />
                </div>
            </div>
            <LostDialog lead={losing ? { id: lead.id, name } : null} reasons={reasons} onClose={() => setLosing(false)} />
            <Modal open={converting} onClose={() => setConverting(false)} title={t('Convert the lead')} subtitle={t('The person becomes a contact of a client. Follow-ups, tags and answers move along.')}>
                <Convert {...props} />
            </Modal>
        </>
    );
}

/** To a new client or one that is there already, and with a deal or without. */
function Convert({ lead, clients, similar, pipelines, currencies }: Props) {
    const form = useForm<FormValues>({
        client_id: similar.clients[0]?.id ?? '',
        client_name: lead.organization || lead.name,
        deal: true,
        title: lead.service ?? '',
        pipeline_id: pipelines[0]?.id ?? '',
        currency: currencies[0],
        value: typed(lead.value, 'TZS') ?? '',
        expected_on: lead.expected_on ?? '',
    });
    const fields: FieldDef[] = [
        { name: 'client_id', label: 'Client', type: 'select', options: clients, none: 'A new client', hint: similar.clients.length ? 'Found by the same email or phone.' : undefined },
        ...(form.data.client_id ? [] : [{ name: 'client_name', label: 'Name of the client', required: true }]),
        { name: 'deal', label: 'Start a deal too', type: 'checkbox' },
        ...(form.data.deal
            ? ([
                  { name: 'title', label: 'What could be sold', required: true, placeholder: t('School management system') },
                  ...(pipelines.length > 1 ? [{ name: 'pipeline_id', label: 'Pipeline', type: 'select', options: pipelines }] : []),
                  { name: 'currency', label: 'Currency', type: 'select', options: currencies.map((c) => ({ id: c, name: c })), half: true },
                  { name: 'value', label: 'Expected value', half: true, placeholder: '5,000,000' },
                  { name: 'expected_on', label: 'Expected to close on', type: 'date', half: true },
              ] as FieldDef[])
            : []),
    ];
    const send = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/office/leads/${lead.id}/convert`);
    };

    return (
        <form onSubmit={send}>
            <FormFields fields={fields} data={form.data} errors={form.errors as Partial<Record<string, string>>} onChange={(name, value) => form.setData(name, value)} />
            <div className="modal-footer">
                <button type="submit" className="btn-primary" disabled={form.processing}>{t('Convert')}</button>
            </div>
        </form>
    );
}
