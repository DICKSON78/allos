import { Link, usePage, usePoll } from '@inertiajs/react';
import { ActivityList } from '@/components/office/activity-list';
import { NoMail } from '@/components/office/mail';
import { sayRules } from '@/components/office/rules';
import type { Field, Rule } from '@/components/office/rules';
import { Icon } from '@/components/icon';
import { Facts } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, DataTable, PageHeader, Pagination, Panel, StatTile, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { OfficeActivity, Paginated } from '@/types/office';
import { share } from './campaigns';
import type { Figures } from './campaigns';

type Recipient = { id: number; name: string; email: string; status: string; error: string | null; sent_at: string | null; clicked_at: string | null; clicks: number; replied_at: string | null; out_at: string | null };
type Props = {
    campaign: { id: number; name: string; subject: string; on: string; rules: Rule[]; match: string; status: string; send_at: string | null; started_at: string | null; finished_at: string | null; links: string[] | null; by: string | null; html: string };
    fields: Field[];
    figures: Figures;
    clicks: number;
    perHour: number;
    canMail: boolean;
    audience: { count: number; out: number; without: number; some: { email: string; name: string }[] } | null;
    recipients: Paginated<Recipient> | null;
    activities: OfficeActivity[];
};

export default function CampaignPage({ campaign: c, fields, figures: f, clicks, perHour, canMail, audience, recipients, activities }: Props) {
    const admin = usePage().props.auth.can.includes('crm.admin');
    const url = `/office/crm/campaigns/${c.id}`;
    const draft = c.status === 'draft';

    usePoll(20000, { only: ['campaign', 'figures', 'recipients', 'clicks'] }, { autoStart: ['scheduled', 'sending'].includes(c.status) });

    return (
        <>
            <PageHeader title={c.name} subtitle={c.subject} icon="Megaphone" back="/office/crm/campaigns" badge={<Status value={c.status} />}>
                {draft && <Link href={`${url}/edit`} className="btn-outline"><Icon name="PencilSimple" size={16} /> {t('Edit')}</Link>}
                <ActionButton href={`${url}/copy`} icon="Copy">{t('Copy')}</ActionButton>
                {draft && <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this campaign?')} />}
                {canMail && <ActionButton href={`${url}/test`} icon="EnvelopeSimple">{t('Send a test to me')}</ActionButton>}
                {!draft && c.status !== 'scheduled' && <a href={`${url}/export`} className="btn-outline"><Icon name="DownloadSimple" size={16} /> CSV</a>}
                {admin && draft && canMail && !!audience?.count && (
                    <FormDialog trigger={t('Start')} icon="PaperPlaneTilt" title={t(audience.count === 1 ? 'Send it to 1 person?' : 'Send it to :n people?', { n: audience.count })} subtitle={t('Up to :n emails go out in an hour, between 7:00 and 21:00. What went out cannot be taken back.', { n: perHour })} fields={[{ name: 'send_at', label: 'When', type: 'datetime-local', hint: 'Leave empty to start now.' }]} action={`${url}/start`} submit="Start" />
                )}
                {admin && c.status === 'scheduled' && <ActionButton href={`${url}/cancel`} icon="ArrowUUpLeft">{t('Take back')}</ActionButton>}
                {admin && c.status === 'sending' && <ActionButton href={`${url}/pause`} icon="Stop">{t('Pause')}</ActionButton>}
                {admin && c.status === 'paused' && (
                    <>
                        <ActionButton href={`${url}/cancel`} icon="X" confirm={t(f.waiting === 1 ? 'End it here? The 1 person who is still waiting gets nothing.' : 'End it here? The :n people who are still waiting get nothing.', { n: f.waiting })}>{t('End it')}</ActionButton>
                        <ActionButton href={`${url}/resume`} icon="Play" variant="primary">{t('Go on')}</ActionButton>
                    </>
                )}
            </PageHeader>
            <SalesNav />
            {!canMail && <NoMail />}
            {draft && !admin && <p className="mb-5 rounded-xl bg-(--o-tint) px-3 py-2">{t('Somebody who may set up sales has to start it.')}</p>}
            {recipients && (
                <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-5">
                    <StatTile name={t('Sent')} value={`${f.sent} / ${f.people}`} icon="PaperPlaneTilt" />
                    <StatTile name={t('Opened a link')} value={share(f.clicked, f.sent)} icon="LinkSimple" />
                    <StatTile name={t('Answered')} value={share(f.replied, f.sent)} icon="ChatCircleText" />
                    <StatTile name={t('Stopped mailings')} value={share(f.out, f.sent)} icon="X" />
                    <StatTile name={t('Did not arrive')} value={share(f.bounced + f.failed, f.people)} icon="Warning" />
                </div>
            )}
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1fr_380px]">
                <div className="grid gap-5 *:min-w-0">
                    <Panel title={t('The email')} icon="EnvelopeSimple">
                        {/* Made by the server from Markdown, with every tag of the writer shown as text. */}
                        <div className="rounded-2xl bg-(--o-tint) p-5 break-words [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5" dangerouslySetInnerHTML={{ __html: c.html }} />
                    </Panel>
                    {audience && (
                        <Panel title={t('Who would get it today')} icon="Users">
                            <p className="mb-3">{t(audience.count === 1 ? '1 person' : ':n people', { n: audience.count })}{audience.out > 0 && `, ${t(':n more do not want mailings', { n: audience.out })}`}{audience.without > 0 && `, ${t(':n without an email address', { n: audience.without })}`}</p>
                            <ul className="grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2">{audience.some.map((p) => <li key={p.email} className="min-w-0 break-words">{p.name} <span className="break-all text-(--o-muted)">{p.email}</span></li>)}</ul>
                            {audience.count > audience.some.length && <p className="mt-2 text-sm text-(--o-muted)">{t('and :n more', { n: audience.count - audience.some.length })}</p>}
                        </Panel>
                    )}
                    {recipients && (
                        <div>
                            <DataTable
                                rows={recipients.data}
                                empty={t('The list is made when it starts.')}
                                icon="Users"
                                columns={[
                                    { label: 'Person', cell: (r) => <>{r.name}<span className="block text-xs break-all text-(--o-muted)">{r.email}</span></> },
                                    { label: 'Status', cell: (r) => <><Status value={r.status} />{r.error && <span className="mt-1 block max-w-56 text-xs break-words text-(--o-muted)">{r.error}</span>}</> },
                                    { label: 'Sent', cell: (r) => formatDateTime(r.sent_at) },
                                    { label: 'Links', className: 'tabular-nums', cell: (r) => r.clicks || '–' },
                                    { label: 'Answered', cell: (r) => (r.replied_at ? formatDateTime(r.replied_at) : r.out_at ? t('No more mailings') : '–') },
                                ]}
                            />
                            <Pagination page={recipients} />
                        </div>
                    )}
                </div>
                <div className="grid gap-5">
                    <Panel title={t('Details')} icon="Info">
                        <Facts
                            rows={[
                                ['To', t(c.on === 'lead' ? 'Leads' : 'Clients')],
                                ['Who fit', c.rules.length ? sayRules(c.rules, c.match, fields) : t('All')],
                                ['Written by', c.by],
                                ...(c.send_at ? ([['Planned for', formatDateTime(c.send_at)]] as [string, string][]) : []),
                                ...(c.started_at ? ([['Started', formatDateTime(c.started_at)]] as [string, string][]) : []),
                                ...(c.finished_at ? ([['Finished', formatDateTime(c.finished_at)]] as [string, string][]) : []),
                                ...(c.links?.length ? ([['Clicks in all', String(clicks)]] as [string, string][]) : []),
                            ]}
                        />
                    </Panel>
                    <Panel title={t('History')} icon="Clock"><ActivityList items={activities} /></Panel>
                </div>
            </div>
        </>
    );
}
