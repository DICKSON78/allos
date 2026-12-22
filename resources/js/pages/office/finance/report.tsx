import { router } from '@inertiajs/react';
import { useState } from 'react';
import { DonutChart } from '@/components/donut';
import { Icon } from '@/components/icon';
import { CurrencyTabs, Facts, FinanceNav, MonthBars, right } from '@/components/office/finance';
import { Empty, PageHeader, Panel, StatTile } from '@/components/office/ui';
import { formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Row = { id: string; side: 'income' | 'cost'; category: string; amount: number; before: number };

type Props = {
    from: string;
    to: string;
    currency: string;
    currencies: string[];
    rows: Row[];
    months: { month: string; income: number; cost: number }[];
    taxes: { vat_out: number; vat_in: number; vat_registered: boolean; withheld_by_clients: number; withheld_from_suppliers: number };
    unbilled: number;
};

const colors = ['#2c3892', '#109fe3', '#8fd0f2', '#5b6cc4', '#c3cfe0'];

export default function FinanceReport(p: Props) {
    const [range, setRange] = useState({ from: p.from, to: p.to });
    const money = (n: number) => formatMoney(n, p.currency);
    const of = (side: Row['side']) => p.rows.filter((r) => r.side === side);
    const sum = (side: Row['side'], key: 'amount' | 'before' = 'amount') => of(side).reduce((n, r) => n + r[key], 0);
    const query = (o: { from: string; to: string; currency: string }) => new URLSearchParams(o).toString();
    const here = { from: p.from, to: p.to, currency: p.currency };
    const costs = of('cost').filter((r) => r.amount > 0);
    const parts = [...costs.slice(0, 4).map((r) => ({ name: label(r.category), value: r.amount })), ...(costs.length > 4 ? [{ name: t('Everything else'), value: costs.slice(4).reduce((n, r) => n + r.amount, 0) }] : [])];

    return (
        <>
            <PageHeader title={t('Income and spending')} subtitle={t('What was earned and spent, by the date of the document, whether paid or not')} icon="ChartLineUp">
                <CurrencyTabs currencies={p.currencies} current={p.currency} href={(currency) => `/office/finance-report?${query({ ...here, currency })}`} />
                <a href={`/office/finance-report/export?${query(here)}`} className="btn-outline btn-xs">
                    <Icon name="DownloadSimple" size={14} /> CSV
                </a>
            </PageHeader>
            <FinanceNav />
            <form
                className="mb-5 flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get('/office/finance-report', { ...range, currency: p.currency }, { preserveScroll: true });
                }}
            >
                {(['from', 'to'] as const).map((k) => (
                    <label key={k}>
                        <span className="form-label">{t(k === 'from' ? 'From' : 'To')}</span>
                        <input type="date" required className="form-input" value={range[k]} min={k === 'to' ? range.from : undefined} onChange={(e) => setRange({ ...range, [k]: e.target.value })} />
                    </label>
                ))}
                <button type="submit" className="btn-outline">
                    {t('Show')}
                </button>
            </form>
            {p.unbilled > 0 && (
                <p className="mb-5 flex items-center gap-2 rounded-2xl border border-(--o-border) bg-white px-4 py-3">
                    <Icon name="Info" size={18} className="shrink-0 text-(--o-primary)" />
                    {t(':n received purchases have no bill yet, so their cost is missing here. Enter the bills under Purchases.', { n: p.unbilled })}
                </p>
            )}
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <StatTile name={t('Income')} value={money(sum('income'))} icon="Coins" />
                <StatTile name={t('Costs')} value={money(sum('cost'))} icon="Receipt" />
                <StatTile name={t('Result')} value={money(sum('income') - sum('cost'))} icon="ChartLineUp" />
            </div>
            <div className="mb-5 grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <Panel title={t('Each month')} icon="ChartBar">
                    {p.months.length === 0 ? <Empty icon="ChartBar" message={t('Nothing in this period.')} /> : <MonthBars months={p.months.slice(-12).map((m) => ({ month: m.month, a: m.income, b: m.cost }))} currency={p.currency} names={[t('Income'), t('Costs')]} />}
                </Panel>
                <Panel title={t('Where the money goes')} icon="Receipt">
                    {costs.length === 0 ? (
                        <Empty icon="Receipt" message={t('No costs in this period.')} />
                    ) : (
                        <DonutChart label={t('Costs by category')} total={costs.length} unit={t('categories')} parts={parts.map((x, i) => ({ ...x, text: money(x.value), color: colors[i] }))} />
                    )}
                </Panel>
            </div>
            <div className="re-table-wrap">
                <div className="overflow-x-auto">
                    <table className="re-table">
                        <thead>
                            <tr>
                                <th>{t('Line')}</th>
                                <th className={right}>{t('This period')}</th>
                                <th className={right}>{t('A year earlier')}</th>
                                <th className={right}>{t('Difference')}</th>
                            </tr>
                        </thead>
                        {(['income', 'cost'] as const).map((side) => (
                            <tbody key={side}>
                                {of(side).map((r) => (
                                    <Line key={r.id} name={label(r.category)} now={r.amount} before={r.before} money={money} />
                                ))}
                                <Line strong name={t(side === 'income' ? 'Total income' : 'Total costs')} now={sum(side)} before={sum(side, 'before')} money={money} />
                            </tbody>
                        ))}
                        <tbody>
                            <Line strong name={t('Result')} now={sum('income') - sum('cost')} before={sum('income', 'before') - sum('cost', 'before')} money={money} />
                        </tbody>
                    </table>
                </div>
            </div>
            <div className="mt-5 grid items-start gap-5 xl:grid-cols-2">
                <Panel title={t('VAT in this period')} icon="Receipt">
                    <Facts
                        rows={[
                            ['On invoices, less credit notes', money(p.taxes.vat_out)],
                            ['On bills from suppliers', money(p.taxes.vat_in)],
                            ...(p.taxes.vat_registered ? ([['Difference', money(p.taxes.vat_out - p.taxes.vat_in)]] as [string, string][]) : []),
                        ]}
                    />
                    <p className="mt-3 text-xs text-(--o-muted)">
                        {t(p.taxes.vat_registered ? 'Costs above are without VAT. Check with your accountant which VAT on bills can be claimed.' : 'There is no VRN in the settings, so VAT on bills is counted as a cost.')}
                    </p>
                </Panel>
                <Panel title={t('Withholding tax in this period')} icon="Money">
                    <Facts
                        rows={[
                            ['Held back by clients', money(p.taxes.withheld_by_clients)],
                            ['Held back from suppliers, to pay on', money(p.taxes.withheld_from_suppliers)],
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

function Line({ name, now, before, money, strong }: { name: string; now: number; before: number; money: (n: number) => string; strong?: boolean }) {
    return (
        <tr className={strong ? 'font-semibold' : undefined}>
            <td>{name}</td>
            <td className={right}>{money(now)}</td>
            <td className={right}>{money(before)}</td>
            <td className={right}>{money(now - before)}</td>
        </tr>
    );
}
