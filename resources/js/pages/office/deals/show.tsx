import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { Tags, customFacts } from '@/components/office/crm';
import { dealFields, dealValues } from '@/components/office/deal-form';
import type { Deal, DealChoices, Stage } from '@/components/office/deal-form';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { EmailsPanel } from '@/components/office/mail';
import type { MailPanel } from '@/components/office/mail';
import { ContactButtons, ContactList, LostDialog, QuoteTable, SalesNav } from '@/components/office/sales';
import type { Contact, QuoteSummary } from '@/components/office/sales';
import { ActionButton, Empty, PageHeader, Panel, Status, showErrors } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, OfficeActivity } from '@/types/office';

type Props = DealChoices & {
    deal: Deal & { contact: { id: number; name: string; email: string | null; phone: string | null; position: string | null } | null; lead: { id: number; name: string; organization: string | null; message: string | null } | null; attachments: Attachment[] };
    cold: boolean;
    stages: Stage[];
    contacts: Contact[];
    quotations: QuoteSummary[];
    activities: OfficeActivity[];
    types: string[];
    mail: MailPanel;
};

const link = 'text-(--o-primary-dark) hover:underline';

export default function DealPage(props: Props) {
    const { deal: d, cold, stages, contacts, quotations, activities, types, users, custom } = props;
    const [losing, setLosing] = useState(false);
    const url = `/office/deals/${d.id}`;
    const open = d.status === 'open';
    const at = stages.findIndex((s) => s.id === d.pipeline_stage_id);
    const move = (to: string | number) => router.post(`${url}/move`, { to }, { preserveScroll: true, onError: showErrors });
    const days = Math.max(0, Math.floor((Date.now() - new Date(d.stage_since).getTime()) / 86_400_000));

    return (
        <>
            <PageHeader title={d.title} subtitle={[d.client.name, d.value ? formatMoney(d.value, d.currency) : null].filter(Boolean).join(' · ')} icon="Target" back="/office/deals" badge={<Status value={d.status} />}>
                <FormDialog trigger={t('Edit')} icon="PencilSimple" variant="outline" title={t('Edit deal')} fields={dealFields(props, d)} initial={dealValues(d, custom)} extra={{ client_id: d.client_id }} action={url} method="put" />
                {quotations.length === 0 && <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this deal with its follow-ups and files?')} />}
                <Link href={`/office/clients/${d.client.id}`} className="btn-outline"><Icon name="Handshake" size={16} /> {t('Open client')}</Link>
                {open && (
                    <>
                        <button type="button" className="btn-outline" onClick={() => setLosing(true)}><Icon name="XCircle" size={16} /> {t('Lost')}</button>
                        <ActionButton href={`${url}/move`} data={{ to: 'won' }} icon="CheckCircle" good confirm={t('Mark this deal as won?')}>{t('Won')}</ActionButton>
                    </>
                )}
                {d.status !== 'lost' && <Link href={`/office/quotations/create?deal=${d.id}`} className="btn-primary"><Icon name="FileText" size={16} /> {t('New quotation')}</Link>}
            </PageHeader>
            <SalesNav />
            <Tags on="deal" id={d.id} tags={d.tags} />
            {open ? (
                <ol className="mb-5 flex flex-wrap gap-2" aria-label={t('Stage')}>
                    {stages.map((s, i) => (
                        <li key={s.id} className="min-w-32 flex-1">
                            <button
                                type="button"
                                aria-current={i === at ? 'step' : undefined}
                                onClick={() => i !== at && move(s.id)}
                                className={cn('w-full rounded-full border px-4 py-2 text-xs font-medium', i <= at ? 'border-(--o-primary) bg-(--o-primary) text-white' : 'border-(--o-border) bg-white hover:border-(--o-primary)')}
                            >
                                {s.name} · {s.chance}%
                            </button>
                        </li>
                    ))}
                </ol>
            ) : (
                <p className={cn('mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl px-4 py-3', d.status === 'won' ? 'bg-green-50 text-green-900' : 'bg-red-50 text-red-900')}>
                    <Icon name={d.status === 'won' ? 'CheckCircle' : 'XCircle'} size={18} />
                    {d.status === 'won' ? t('Won on :date', { date: formatDate(d.closed_at) }) : t('Lost: :reason', { reason: label(d.lost_reason ?? 'other') })}
                    {d.lost_note && ` · ${d.lost_note}`}
                    <button type="button" className="ml-auto font-medium underline" onClick={() => move(d.pipeline_stage_id)}>{t('Open again')}</button>
                </p>
            )}
            {cold && <p className="mb-5 flex items-center gap-2.5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900"><Icon name="Hourglass" size={18} /> {t('This deal is getting cold: :n days in this stage without a contact or a next step.', { n: days })}</p>}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Follow-ups')} icon="Phone" actions={<ContactButtons types={types} users={users} on={{ deal_id: d.id }} />}>
                        {contacts.length === 0 && <Empty icon="Phone" message={t('No contact yet. Plan the next step.')} />}
                        <ContactList contacts={contacts} types={types} users={users} />
                    </Panel>
                    <EmailsPanel mail={props.mail} on="deal" id={d.id} />
                    <QuoteTable quotations={quotations} />
                    <Panel title={t('History')} icon="Clock"><ActivityList items={activities} /></Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Details')} icon="Info">
                        <Facts
                            rows={[
                                ['Client', <Link key="c" href={`/office/clients/${d.client.id}`} className={link}>{d.client.name}</Link>],
                                ['Contact person', d.contact && <span key="p">{d.contact.name}{d.contact.position && <span className="block text-xs font-normal text-(--o-muted)">{d.contact.position}</span>}</span>],
                                ['Email', d.contact?.email && <a key="e" href={`mailto:${d.contact.email}`} className={`${link} break-all`}>{d.contact.email}</a>],
                                ['Phone', d.contact?.phone && <a key="t" href={`tel:${d.contact.phone.replaceAll(' ', '')}`} className={link}>{d.contact.phone}</a>],
                                ['Responsible', d.owner?.name ?? t('Nobody yet')],
                                ['Value', d.value ? formatMoney(d.value, d.currency) : null],
                                ['Expected to close on', formatDate(d.expected_on)],
                                ...(open ? ([['In this stage', t(':n days', { n: days })]] as [string, string][]) : []),
                                ['Source', label(d.source)],
                                ...(d.lead ? ([['Came from', <Link key="l" href={`/office/leads/${d.lead.id}`} className={link}>{t('Lead')}: {d.lead.name}</Link>]] as [string, React.ReactNode][]) : []),
                                ...customFacts(custom, d.custom),
                                ['Added', formatDate(d.created_at)],
                            ]}
                        />
                        {([['Message', d.lead?.message], ['Notes', d.notes]] as const).map(([k, v]) => v && (
                            <div key={k} className="mt-4 border-t border-(--o-border) pt-4">
                                <p className="text-xs text-(--o-muted)">{t(k)}</p>
                                <p className="mt-1 break-words whitespace-pre-line">{v}</p>
                            </div>
                        ))}
                    </Panel>
                    <FilesPanel files={d.attachments} action={`${url}/files`} />
                </div>
            </div>
            <LostDialog deal lead={losing ? { id: d.id, name: d.title } : null} reasons={props.reasons} onClose={() => setLosing(false)} />
        </>
    );
}
