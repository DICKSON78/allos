import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { DealTable, MoneyBars, shortMoney } from '@/components/office/crm';
import type { DealRow } from '@/components/office/crm';
import { CurrencyTabs, right } from '@/components/office/finance';
import { ContactList, SalesNav } from '@/components/office/sales';
import type { Contact } from '@/components/office/sales';
import { DataTable, Empty, PageHeader, Panel, StatTile } from '@/components/office/ui';
import { formatDate, formatMoney, formatMonth } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Month = { month: string; count: number; all: number; likely: number; won: number; target: number };
type Props = {
    everyone: boolean;
    currency: string;
    currencies: string[];
    tiles: { late: number; fresh: number; open: number; likely: number; cold: number };
    forecast: Month[];
    planned: Contact[];
    leads: { id: number; name: string; organization: string | null; service: string | null; source: string; owner: Person | null; created_at: string }[];
    cold: DealRow[];
    closing: DealRow[];
    team: { id: number; name: string; calls: number; meetings: number; added: number; won: number; lost: number }[];
    types: string[];
    users: Option[];
};

export default function Overview(p: Props) {
    const url = (over: Record<string, string>) => `/office/crm?${new URLSearchParams({ currency: p.currency, ...(p.everyone ? { everyone: '1' } : {}), ...over })}`;
    const [undated, ...months] = p.forecast;
    const name = (m: string) => (m === 'late' ? t('Late or without a date') : formatMonth(m));

    return (
        <>
            <PageHeader title={t('Sales')} subtitle={t(p.everyone ? 'What everybody has to do today, and what is coming' : 'What you have to do today, and what is coming')} icon="Gauge">
                <CurrencyTabs currencies={p.currencies} current={p.currency} href={(c) => url({ currency: c })} />
                <nav className="tabs" aria-label={t('Whose')}>
                    <Link href={`/office/crm?currency=${p.currency}`} className="tab" aria-pressed={!p.everyone}>{t('Mine')}</Link>
                    <Link href={url({ everyone: '1' })} className="tab" aria-pressed={p.everyone}>{t('Everybody')}</Link>
                </nav>
            </PageHeader>
            <SalesNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-5">
                <StatTile name={t('Follow-ups late')} value={p.tiles.late} icon="Warning" href="/office/follow-ups" />
                <StatTile name={t('New leads')} value={p.tiles.fresh} icon="Funnel" href="/office/leads" />
                <StatTile name={t('Open deals')} value={shortMoney(p.tiles.open, p.currency)} icon="Target" href="/office/deals" />
                <StatTile name={t('Likely, by stage')} value={shortMoney(p.tiles.likely, p.currency)} icon="ChartLineUp" />
                <StatTile name={t('Deals getting cold')} value={p.tiles.cold} icon="Hourglass" />
            </div>
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <Panel title={t('To do today')} icon="CalendarCheck" actions={<Link href="/office/follow-ups" className="btn-outline btn-xs">{t('See all')}</Link>}>
                    {p.planned.length === 0 && <Empty icon="CheckCircle" message={t('Nothing is waiting for today.')} />}
                    <ContactList contacts={p.planned} types={p.types} users={p.users} about />
                </Panel>
                <Panel title={t('New leads')} icon="Funnel" actions={<Link href="/office/leads" className="btn-outline btn-xs">{t('See all')}</Link>}>
                    {p.leads.length === 0 && <Empty icon="Funnel" message={t('No new leads.')} />}
                    <ul className="divide-y divide-(--o-border)">
                        {p.leads.map((l) => (
                            <li key={l.id} className="flex items-center justify-between gap-3 py-3">
                                <span className="min-w-0">
                                    <Link href={`/office/leads/${l.id}`} className="font-medium break-words text-(--o-primary-dark) hover:underline">{l.organization || l.name}</Link>
                                    <span className="block text-xs text-(--o-muted)">{[l.service, label(l.source), formatDate(l.created_at)].filter(Boolean).join(' · ')}</span>
                                </span>
                                <span className="shrink-0 text-xs text-(--o-muted)">{l.owner?.name ?? t('Nobody yet')}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel title={t('Forecast')} icon="ChartBar" className="xl:col-span-2">
                    <MoneyBars
                        currency={p.currency}
                        columns={months.map((m) => ({ key: m.month, name: formatMonth(m.month), short: formatMonth(m.month).slice(0, 3), won: m.won, likely: m.likely - m.won, target: m.target }))}
                    />
                    <div className="mt-5 -mx-5 -mb-5 overflow-x-auto">
                        <table className="re-table">
                            <thead><tr>{['Month', 'Deals', 'If all are won', 'Likely', 'Won', 'Target'].map((h, i) => <th key={h} className={i ? right : undefined}>{t(h)}</th>)}</tr></thead>
                            <tbody>
                                {[...months, undated].map((m) => (
                                    <tr key={m.month}>
                                        <td>{m.month === 'late' && m.count > 0 ? <span className="inline-flex items-center gap-1.5 text-amber-800"><Icon name="Warning" size={14} /> {name(m.month)}</span> : name(m.month)}</td>
                                        <td className={right}>{m.count}</td>
                                        {[m.all, m.likely, m.won, m.target].map((v, i) => <td key={i} className={right}>{v ? formatMoney(v, p.currency) : '–'}</td>)}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Panel>
                <div>
                    <h2 className="mb-3 text-base font-semibold">{t('Have to close this month')}</h2>
                    <DealTable client deals={p.closing} empty={t('No open deals are expected this month.')} />
                </div>
                <div>
                    <h2 className="mb-3 text-base font-semibold">{t('Getting cold')}</h2>
                    <DealTable client deals={p.cold} empty={t('Every open deal has a next step.')} />
                </div>
            </div>
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('What everybody did in the last 30 days')}</h2>
            <DataTable
                rows={p.team}
                empty={t('Nothing was written down yet.')}
                icon="UsersThree"
                columns={[
                    { label: 'Name', cell: (x) => <span className="font-medium">{x.name}</span> },
                    { label: 'Calls and messages', className: right, cell: (x) => x.calls },
                    { label: 'Meetings and visits', className: right, cell: (x) => x.meetings },
                    { label: 'New deals', className: right, cell: (x) => x.added },
                    { label: 'Won', className: right, cell: (x) => x.won },
                    { label: 'Lost', className: right, cell: (x) => x.lost },
                ]}
            />
        </>
    );
}
