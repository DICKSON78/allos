import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { MoneyBars, shortMoney } from '@/components/office/crm';
import { CurrencyTabs } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, DataTable, Empty, PageHeader, Panel, StatTile } from '@/components/office/ui';
import { formatMoney, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Props = {
    year: number;
    currency: string;
    currencies: string[];
    pipelines: { id: number; name: string; stages: { id: number; name: string; chance: number; count: number; value: number; weighted: number; reached: number; days: number | null }[] }[];
    likely: number;
    leads: { added: number; converted: number; lost: number };
    won: { count: number; value: number; days: number | null };
    lost: { count: number; value: number };
    months: { month: string; won: number; target: number }[];
    people: { id: number; name: string; open: number; won: number; won_count: number; lost_count: number; target: number }[];
    sources: { source: string; added: number; converted: number; won: number; value: number }[];
    reasons: { reason: string; count: number }[];
    quotations: { currency: string; sent: number; accepted: number; total: number; accepted_total: number }[];
    users: Option[];
};

const right = 'text-right tabular-nums whitespace-nowrap';

export default function SalesReport(p: Props) {
    const decided = p.won.count + p.lost.count;
    const money = (n: number) => formatMoney(n, p.currency);
    const url = (year: number, currency = p.currency) => `/office/sales-report?year=${year}&currency=${currency}`;
    const { added, converted } = p.leads;

    return (
        <>
            <PageHeader title={t('Sales report')} subtitle={t('Won, lost and expected work in :year', { year: p.year })} icon="ChartLineUp">
                <CurrencyTabs currencies={p.currencies} current={p.currency} href={(c) => url(p.year, c)} />
                <Link href={url(p.year - 1)} className="btn-outline btn-xs" aria-label={t('Previous year')}>
                    <Icon name="CaretLeft" size={14} />
                </Link>
                <strong>{p.year}</strong>
                <Link href={url(p.year + 1)} className="btn-outline btn-xs" aria-label={t('Next year')}>
                    <Icon name="CaretRight" size={14} />
                </Link>
                <FormDialog
                    trigger={t('Set target')}
                    icon="Target"
                    title={t('Set a monthly target')}
                    fields={[
                        { name: 'user_id', label: 'Who', type: 'select', options: p.users },
                        { name: 'month', label: 'Month', type: 'month', required: true, half: true },
                        { name: 'amount', label: 'Amount (TZS)', required: true, half: true },
                        { name: 'whole_year', label: 'Use this amount for every month of the year', type: 'checkbox' },
                    ]}
                    initial={{ month: `${p.year}-${isoDate().slice(5, 7)}` }}
                    action="/office/sales-targets"
                />
            </PageHeader>
            <SalesNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-5">
                <StatTile name={t('Won')} value={shortMoney(p.won.value, p.currency)} icon="Handshake" />
                <StatTile name={t('Won of those decided')} value={decided ? `${Math.round((p.won.count / decided) * 100)}%` : '–'} icon="Target" />
                <StatTile name={t('Average days to win')} value={p.won.days ?? '–'} icon="Timer" />
                <StatTile name={t('Likely from open deals')} value={shortMoney(p.likely, p.currency)} icon="ChartLineUp" />
                <StatTile name={t('Leads that became clients')} value={added ? `${converted} / ${added}` : '–'} icon="Funnel" />
            </div>
            <Panel title={t('Won each month')} icon="ChartBar">
                <MoneyBars currency={p.currency} columns={p.months.map((m) => ({ key: m.month, name: formatMonth(m.month), short: formatMonth(m.month).slice(0, 3), won: m.won, likely: 0, target: m.target }))} />
            </Panel>
            {p.pipelines.map((line) => (
                <div key={line.id} className="mt-6">
                    <h2 className="mb-3 text-base font-semibold">{t('The way through the pipeline :name', { name: line.name })}</h2>
                    <DataTable
                        rows={line.stages}
                        empty={t('No stages.')}
                        icon="Kanban"
                        columns={[
                            { label: 'Stage', cell: (x) => <span className="font-medium">{x.name}</span> },
                            { label: 'Got here this year', cell: (x) => <Reach n={x.reached} of={line.stages[0].reached} /> },
                            { label: 'Days here', className: right, cell: (x) => x.days ?? '–' },
                            { label: 'Open now', className: right, cell: (x) => x.count },
                            { label: 'Value', className: right, cell: (x) => (x.value ? money(x.value) : '–') },
                            { label: 'Likely', className: right, cell: (x) => (x.weighted ? `${money(x.weighted)} (${x.chance}%)` : '–') },
                        ]}
                    />
                </div>
            ))}
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('By person')}</h2>
            <DataTable
                rows={p.people}
                empty={t('Nobody is responsible for a deal yet.')}
                icon="UsersThree"
                columns={[
                    { label: 'Name', cell: (x) => <span className="font-medium">{x.name}</span> },
                    { label: 'Open', className: right, cell: (x) => money(x.open) },
                    { label: 'Won', className: right, cell: (x) => `${money(x.won)} (${x.won_count})` },
                    { label: 'Lost', className: right, cell: (x) => x.lost_count },
                    { label: 'Target', className: right, cell: (x) => (x.target ? money(x.target) : '–') },
                    { label: 'Reached', className: right, cell: (x) => (x.target ? `${Math.floor((x.won / x.target) * 100)}%` : '–') },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (x) =>
                            x.target > 0 && (
                                <ActionButton
                                    href={`/office/sales-targets/${x.id}/${p.year}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove targets')}
                                    confirm={t('Remove the targets of :name for :year?', { name: x.name, year: p.year })}
                                />
                            ),
                    },
                ]}
            />
            <div className="mt-6 grid items-start gap-5 *:min-w-0 xl:grid-cols-3">
                <Panel title={t('Where work comes from')} icon="Globe">
                    <Rows empty={p.sources.length === 0} rows={p.sources.map((s) => [label(s.source), t(':added leads, :converted clients, :won won', { added: s.added, converted: s.converted, won: s.won })])} />
                </Panel>
                <Panel title={t('Why deals are lost')} icon="XCircle">
                    <Rows empty={p.reasons.length === 0} rows={p.reasons.map((r) => [label(r.reason), r.count])} />
                </Panel>
                <Panel title={t('Quotations sent')} icon="FileText">
                    <Rows
                        empty={p.quotations.length === 0}
                        rows={p.quotations.flatMap((q): [string, React.ReactNode][] => [
                            [t('Sent, :currency', { currency: q.currency }), `${q.sent} · ${formatMoney(q.total, q.currency)}`],
                            [t('Accepted, :currency', { currency: q.currency }), `${q.accepted} · ${formatMoney(q.accepted_total, q.currency)}`],
                        ])}
                    />
                </Panel>
            </div>
        </>
    );
}

function Rows({ rows, empty }: { rows: [string, React.ReactNode][]; empty: boolean }) {
    return empty ? (
        <Empty message={t('Nothing in this year.')} />
    ) : (
        <dl className="space-y-3">
            {rows.map(([k, v]) => (
                <div key={k} className="flex justify-between gap-4">
                    <dt className="text-(--o-muted)">{k}</dt>
                    <dd className="text-right font-medium tabular-nums">{v}</dd>
                </div>
            ))}
        </dl>
    );
}

/** How many of the deals that began got as far as this stage. */
function Reach({ n, of }: { n: number; of: number }) {
    const share = of ? Math.round((n / of) * 100) : 0;

    return (
        <span className="flex min-w-40 items-center gap-2.5">
            <span className="h-2.5 flex-1 overflow-hidden rounded-full bg-(--o-tint)"><span className="block h-full rounded-full bg-(--o-primary)" style={{ width: `${share}%` }} /></span>
            <span className="w-20 text-right tabular-nums">{n}{of > 0 && ` (${share}%)`}</span>
        </span>
    );
}
