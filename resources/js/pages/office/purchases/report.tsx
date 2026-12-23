import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { CurrencyTabs, MonthBars, right } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { PurchasesNav, link } from '@/components/office/purchases';
import { DataTable, PageHeader, Panel, StatTile, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Score = { id: number; name: string; orders: number; open: number; totals: { currency: string; amount: number }[]; on_time: number | null; rejected: number | null };
type Props = {
    year: number;
    currency: string;
    currencies: string[];
    months: { month: string; a: number; b: number }[];
    totals: { ordered: number; open: number; late: number; days: number | null };
    suppliers: Score[];
    waiting: { id: number; number: string; title: string; user: Person; currency: string; total: number; needed_by: string | null; created_at: string }[];
    late: { id: number; number: string; supplier: Option; expected_on: string; currency: string; total: number; status: string }[];
    rules: { quotes: string | null; quotes_from: string | null; order_terms: string | null };
};

export default function PurchaseReport({ year, currency, currencies, months, totals, suppliers, waiting, late, rules }: Props) {
    const { can } = usePage().props.auth;
    const finance = can.includes('finance.manage');
    const url = (y: number, c = currency) => `/office/purchases/report?year=${y}&currency=${c}`;

    return (
        <>
            <PageHeader title={t('Purchase report')} subtitle={t('What the company buys, from whom, and how well suppliers deliver')} icon="ChartLineUp">
                <Link href={url(year - 1)} className="btn-outline btn-xs" aria-label={t('Year before')}><Icon name="CaretLeft" size={14} /></Link>
                <strong className="tabular-nums">{year}</strong>
                <Link href={url(year + 1)} className="btn-outline btn-xs" aria-label={t('Next year')}><Icon name="CaretRight" size={14} /></Link>
                <a href={`/office/purchases/report/export?year=${year}`} className="btn-outline"><Icon name="DownloadSimple" size={16} /> CSV</a>
                {finance && (
                    <FormDialog
                        trigger={t('Rules')}
                        icon="SlidersHorizontal"
                        variant="outline"
                        title={t('Rules for buying')}
                        subtitle={t('An order that breaks a rule goes through approval, even within an approved request.')}
                        fields={[
                            { name: 'quotes_from', label: 'Ask for several offers from (TZS)', half: true, placeholder: '1,000,000', hint: 'Empty: no smallest number of offers.' },
                            { name: 'quotes', label: 'How many offers', type: 'number', min: '1', max: '10', required: true, half: true },
                            { name: 'order_terms', label: 'Terms on new orders', type: 'textarea', rows: 4 },
                        ]}
                        initial={{ ...rules }}
                        action="/office/purchases/rules"
                        method="put"
                    />
                )}
            </PageHeader>
            <PurchasesNav />
            <div className="mb-4"><CurrencyTabs currencies={currencies} current={currency} href={(c) => url(year, c)} /></div>
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile name={t('Ordered this year')} value={formatMoney(totals.ordered, currency)} icon="ClipboardText" />
                <StatTile name={t('On the way now')} value={formatMoney(totals.open, currency)} icon="Truck" href="/office/purchases/orders?status=sent" />
                <StatTile name={t('Late deliveries')} value={totals.late} icon="Warning" href="/office/purchases/orders?status=late" />
                <StatTile name={t('Days from order to delivery')} value={totals.days ?? '–'} icon="Timer" />
            </div>
            <Panel title={t('Month by month')} icon="ChartBar" className="mb-5">
                <MonthBars months={months} currency={currency} names={[t('Ordered'), t('Billed')]} />
            </Panel>
            <h2 className="mb-3 text-base font-semibold">{t('Suppliers')}</h2>
            <DataTable
                rows={suppliers}
                empty={t('No orders in this year.')}
                icon="Storefront"
                columns={[
                    { label: 'Supplier', cell: (s) => (finance ? <Link href={`/office/suppliers/${s.id}`} className={link}>{s.name}</Link> : s.name) },
                    { label: 'Orders', className: right, cell: (s) => s.orders },
                    { label: 'Open', className: right, cell: (s) => s.open },
                    { label: 'Ordered for', className: right, cell: (s) => s.totals.map((x) => formatMoney(x.amount, x.currency)).join(', ') },
                    { label: 'In time', className: right, cell: (s) => (s.on_time === null ? '–' : `${s.on_time}%`) },
                    { label: 'Rejected', className: right, cell: (s) => (s.rejected === null ? '–' : `${s.rejected}%`) },
                ]}
            />
            <div className="mt-5 grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <Panel title={t('Approved, but not ordered')} icon="Hourglass">
                    {waiting.length === 0 && <p className="text-(--o-muted)">{t('Everything is ordered.')}</p>}
                    <ul className="divide-y divide-(--o-border)">
                        {waiting.map((p) => (
                            <li key={p.id} className="flex justify-between gap-3 py-2.5">
                                <span className="min-w-0">
                                    <Link href={`/office/purchases/${p.id}`} className={link}>{p.title}</Link>
                                    <span className="block text-xs text-(--o-muted)">{[p.number, p.user.name, p.needed_by && t('needed by :date', { date: formatDate(p.needed_by) })].filter(Boolean).join(' · ')}</span>
                                </span>
                                <span className="tabular-nums whitespace-nowrap">{formatMoney(p.total, p.currency)}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel title={t('Late deliveries')} icon="Warning">
                    {late.length === 0 && <p className="text-(--o-muted)">{t('No delivery is late.')}</p>}
                    <ul className="divide-y divide-(--o-border)">
                        {late.map((o) => (
                            <li key={o.id} className="flex justify-between gap-3 py-2.5">
                                <span className="min-w-0">
                                    <Link href={`/office/purchases/orders/${o.id}`} className={link}>{o.number}</Link>
                                    <span className="block text-xs text-(--o-muted)">{o.supplier.name} · {formatDate(o.expected_on)}</span>
                                </span>
                                <Status value={o.status} />
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
        </>
    );
}
