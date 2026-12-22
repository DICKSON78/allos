import { Link } from '@inertiajs/react';
import { DonutChart } from '@/components/donut';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, DataTable, Empty, PageHeader, Panel, StatTile } from '@/components/office/ui';
import { formatMoney, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Props = {
    year: number;
    stages: { status: string; chance: number; count: number; value: number; weighted: number }[];
    won: { count: number; value: number; days: number | null };
    lost: { count: number; value: number };
    months: { month: string; won: number; target: number }[];
    people: { id: number; name: string; open: number; won: number; won_count: number; lost_count: number; target: number }[];
    sources: { source: string; added: number; won: number; value: number }[];
    reasons: { reason: string; count: number }[];
    quotations: { currency: string; sent: number; accepted: number; total: number; accepted_total: number }[];
    users: Option[];
};

const tzs = (n: number) => formatMoney(n, 'TZS');
const right = 'text-right tabular-nums whitespace-nowrap';
const colors = ['#c3cfe0', '#8fd0f2', '#109fe3', '#2c3892'];

export default function SalesReport(p: Props) {
    const decided = p.won.count + p.lost.count;
    const openValue = p.stages.reduce((n, s) => n + s.value, 0);
    const likely = p.stages.reduce((n, s) => n + s.weighted, 0);

    return (
        <>
            <PageHeader title={t('Sales report')} subtitle={t('Won, lost and expected work in :year', { year: p.year })} icon="ChartLineUp">
                <Link href={`/office/sales-report?year=${p.year - 1}`} className="btn-outline btn-xs" aria-label={t('Previous year')}>
                    <Icon name="CaretLeft" size={14} />
                </Link>
                <strong>{p.year}</strong>
                <Link href={`/office/sales-report?year=${p.year + 1}`} className="btn-outline btn-xs" aria-label={t('Next year')}>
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
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Won')} value={tzs(p.won.value)} icon="Handshake" />
                <StatTile name={t('Won of those decided')} value={decided ? `${Math.round((p.won.count / decided) * 100)}%` : '–'} icon="Target" />
                <StatTile name={t('Average days to win')} value={p.won.days ?? '–'} icon="Timer" />
                <StatTile name={t('Likely from open leads')} value={tzs(likely)} icon="ChartLineUp" />
            </div>
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <Panel title={t('Won each month against the target')} icon="ChartBar">
                    <Months months={p.months} />
                </Panel>
                <Panel title={t('Open leads by status')} icon="Funnel">
                    {openValue === 0 ? (
                        <Empty icon="Funnel" message={t('No open leads with a value.')} />
                    ) : (
                        <DonutChart
                            label={t('Open leads by status')}
                            total={p.stages.reduce((n, s) => n + s.count, 0)}
                            unit={t('open leads')}
                            parts={p.stages.map((s, i) => ({ name: `${label(s.status)} (${s.count}, ${s.chance}%)`, value: s.value, text: tzs(s.value), color: colors[i] }))}
                        />
                    )}
                </Panel>
            </div>
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('By person')}</h2>
            <DataTable
                rows={p.people}
                empty={t('Nobody is responsible for a lead yet.')}
                icon="UsersThree"
                columns={[
                    { label: 'Name', cell: (x) => <span className="font-medium">{x.name}</span> },
                    { label: 'Open', className: right, cell: (x) => tzs(x.open) },
                    { label: 'Won', className: right, cell: (x) => `${tzs(x.won)} (${x.won_count})` },
                    { label: 'Lost', className: right, cell: (x) => x.lost_count },
                    { label: 'Target', className: right, cell: (x) => (x.target ? tzs(x.target) : '–') },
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
                <Panel title={t('Where leads come from')} icon="Globe">
                    <Rows empty={p.sources.length === 0} rows={p.sources.map((s) => [label(s.source), t(':added added, :won won', { added: s.added, won: s.won })])} />
                </Panel>
                <Panel title={t('Why leads are lost')} icon="XCircle">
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

/** A bar for what was won, with a line at the height of the target. */
function Months({ months }: { months: Props['months'] }) {
    const top = Math.max(...months.flatMap((m) => [m.won, m.target]), 1);
    const at = (n: number) => `${(n / top) * 82}%`;

    return (
        <>
            <div className="flex h-52 gap-1 sm:gap-2">
                {months.map((m) => (
                    <div key={m.month} className="flex min-w-0 flex-1 flex-col text-center" title={`${formatMonth(m.month)}: ${tzs(m.won)}${m.target ? ` / ${tzs(m.target)}` : ''}`}>
                        <div className="relative flex-1">
                            <div
                                className="absolute inset-x-0 bottom-0 mx-auto max-w-8 rounded-t-[4px] bg-(--o-primary)"
                                style={{ height: m.won ? at(m.won) : '2px', opacity: m.won ? 1 : 0.15 }}
                            />
                            {m.target > 0 && <div className="absolute inset-x-0 mx-auto max-w-10 border-t-2 border-[#2c3892]" style={{ bottom: at(m.target) }} />}
                            {m.won > 0 && (
                                <span className="absolute inset-x-0 text-[11px] text-(--o-muted) tabular-nums" style={{ bottom: `calc(${at(Math.max(m.won, m.target))} + 4px)` }}>
                                    {(m.won / 1_000_000).toFixed(1)}
                                </span>
                            )}
                        </div>
                        <span className="mt-2 text-xs text-(--o-muted)">{formatMonth(m.month).slice(0, 3)}</span>
                    </div>
                ))}
            </div>
            <p className="mt-3 flex flex-wrap gap-4 text-xs text-(--o-muted)">
                <span className="inline-flex items-center gap-1.5">
                    <span className="size-3 rounded-[4px] bg-(--o-primary)" /> {t('Won, in millions of TZS')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="w-4 border-t-2 border-[#2c3892]" /> {t('Target')}
                </span>
            </p>
        </>
    );
}
