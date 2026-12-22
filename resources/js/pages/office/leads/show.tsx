import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { FilesPanel } from '@/components/office/files-panel';
import { FormDialog } from '@/components/office/form';
import { ContactButtons, ContactList, LostDialog, QuoteTable, SalesNav, leadFields, leadValues } from '@/components/office/sales';
import type { Contact, Lead, LeadChoices, QuoteSummary } from '@/components/office/sales';
import { ActionButton, Empty, PageHeader, Panel, Status, showErrors } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, OfficeActivity, Person } from '@/types/office';

type Props = LeadChoices & {
    lead: Lead & { attachments: Attachment[] };
    contacts: Contact[];
    quotations: QuoteSummary[];
    activities: OfficeActivity[];
    similar: { leads: { id: number; name: string; organization: string | null; status: string }[]; clients: Person[] };
    types: string[];
};

export default function LeadPage(props: Props) {
    const { lead, contacts, quotations, activities, similar, types, users, chance, reasons } = props;
    const [losing, setLosing] = useState(false);
    const url = `/office/leads/${lead.id}`;
    const open = lead.status in chance;
    const stages = Object.keys(chance);
    const name = lead.organization || lead.name;
    const move = (status: string) => router.post(`${url}/move`, { status }, { preserveScroll: true, onError: showErrors });
    const facts: [string, React.ReactNode][] = [
        ['Contact person', lead.name],
        ['Email', <a key="e" href={`mailto:${lead.email}`} className="break-all text-(--o-primary-dark) hover:underline">{lead.email}</a>],
        ['Phone', lead.phone ? <a key="p" href={`tel:${lead.phone.replaceAll(' ', '')}`} className="text-(--o-primary-dark) hover:underline">{lead.phone}</a> : '–'],
        ['Interested in', lead.service ?? '–'],
        ['Source', label(lead.source)],
        ['Responsible', lead.owner?.name ?? t('Nobody yet')],
        ['Expected value', lead.value ? formatMoney(lead.value, 'TZS') : '–'],
        ['Expected to close on', formatDate(lead.expected_on)],
        ['Added', formatDate(lead.created_at)],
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
                    initial={leadValues(lead)}
                    action={url}
                    method="put"
                />
                {quotations.length === 0 && (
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
                            <ActionButton href={`${url}/convert`} icon="Handshake" confirm={t('Mark this lead as won and add it as a client?')}>
                                {t('Won')}
                            </ActionButton>
                        </>
                    )
                )}
                {lead.status !== 'lost' && (
                    <Link href={`/office/quotations/create?lead=${lead.id}`} className="btn-primary">
                        <Icon name="FileText" size={16} /> {t('New quotation')}
                    </Link>
                )}
            </PageHeader>
            <SalesNav />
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
                                    {label(s)} · {chance[s]}%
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
                    <QuoteTable quotations={quotations} />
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
        </>
    );
}
