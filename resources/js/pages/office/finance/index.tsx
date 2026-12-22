import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { CurrencyTabs, Facts, FinanceNav, MonthBars } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { Empty, PageHeader, Panel, StatTile } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';

type Due = { id: number; number: string; party: string; due_on: string; balance: number; late: boolean };

type Props = {
    currency: string;
    currencies: string[];
    accounts: { id: number; name: string; kind: string; currency: string; balance: number }[];
    owedToUs: number;
    weOwe: number;
    late: number;
    soon: { in: number; out: number };
    flow: { month: string; in: number; out: number }[];
    collect: Due[];
    pay: Due[];
    pending: number;
    closedUntil: string | null;
};

export default function FinanceOverview(p: Props) {
    const { can } = usePage().props.auth;
    const manage = can.includes('finance.manage');
    const money = (n: number) => formatMoney(n, p.currency);
    const mine = p.accounts.filter((a) => a.currency === p.currency);
    const cash = mine.reduce((n, a) => n + a.balance, 0);

    return (
        <>
            <PageHeader title={t('Finance')} subtitle={t('Money in the accounts, what comes in and what has to be paid')} icon="Gauge">
                <CurrencyTabs currencies={p.currencies} current={p.currency} href={(c) => `/office/finance?currency=${c}`} />
                {manage && (
                    <FormDialog
                        trigger={t(p.closedUntil ? 'Closed until :date' : 'Close the books', { date: formatDate(p.closedUntil) })}
                        icon="LockSimple"
                        variant="outline"
                        title={t('Close the books')}
                        subtitle={t('Payments, bills and credit notes on or before this day can no longer be added, changed or removed. Leave the date empty to open the books again.')}
                        fields={[{ name: 'until', label: 'Closed until', type: 'date' }]}
                        initial={{ until: p.closedUntil }}
                        action="/office/finance/close"
                        method="put"
                    />
                )}
            </PageHeader>
            <FinanceNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('In the accounts')} value={money(cash)} icon="Wallet" href="/office/accounts" />
                <StatTile name={t('Clients owe')} value={money(p.owedToUs)} icon="Invoice" href="/office/ageing" />
                <StatTile name={t('Of which late')} value={money(p.late)} icon="Hourglass" href="/office/ageing" />
                <StatTile name={t('We owe suppliers')} value={money(p.weOwe)} icon="Receipt" href="/office/ageing" />
            </div>
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1.6fr_1fr]">
                <Panel title={t('Money in and out of the accounts')} icon="ChartBar">
                    <MonthBars months={p.flow.map((m) => ({ month: m.month, a: m.in, b: m.out }))} currency={p.currency} names={[t('In'), t('Out')]} />
                </Panel>
                <div className="grid gap-5">
                    <Panel title={t('Accounts')} icon="Bank">
                        {p.accounts.length === 0 ? (
                            <Empty icon="Bank" message={t('Add your bank accounts and cash boxes under Accounts. Payments are then recorded in them.')} />
                        ) : (
                            <ul className="divide-y divide-(--o-border)">
                                {p.accounts.map((a) => (
                                    <li key={a.id}>
                                        <Link href={`/office/accounts/${a.id}`} className="flex items-center gap-3 py-2.5 hover:text-(--o-primary-dark)">
                                            <Icon name={a.kind === 'bank' ? 'Bank' : a.kind === 'cash' ? 'Money' : 'Phone'} size={18} className="text-(--o-primary)" />
                                            <span className="min-w-0 flex-1 truncate">{a.name}</span>
                                            <span className="font-medium tabular-nums">{formatMoney(a.balance, a.currency)}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                    <Panel title={t('In 30 days')} icon="CalendarBlank">
                        <Facts
                            rows={[
                                ['In the accounts now', money(cash)],
                                ['Invoices due until then', `+ ${money(p.soon.in)}`],
                                ['Bills due until then', `- ${money(p.soon.out)}`],
                                ['Would be left', money(cash + p.soon.in - p.soon.out)],
                            ]}
                        />
                        <p className="mt-3 text-xs text-(--o-muted)">{t('Salaries and claims that are not paid yet are not included.')}</p>
                    </Panel>
                </div>
            </div>
            <div className="mt-5 grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <DueList title={t('To collect')} icon="Invoice" rows={p.collect} href={manage ? '/office/invoices' : null} money={money} empty={t('No open invoices.')} />
                <DueList title={p.pending ? t('To pay (:n more wait for approval)', { n: p.pending }) : t('To pay')} icon="Receipt" rows={p.pay} href="/office/bills" money={money} empty={t('No open bills.')} />
            </div>
        </>
    );
}

function DueList({ title, icon, rows, href, money, empty }: { title: string; icon: 'Invoice' | 'Receipt'; rows: Due[]; href: string | null; money: (n: number) => string; empty: string }) {
    return (
        <Panel title={title} icon={icon}>
            {rows.length === 0 && <Empty icon={icon} message={empty} />}
            <ul className="divide-y divide-(--o-border)">
                {rows.map((r) => (
                    <li key={r.id} className="flex items-center gap-3 py-2.5">
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-medium">{r.party}</span>
                            <span className="text-xs text-(--o-muted)">
                                {href ? (
                                    <Link href={`${href}/${r.id}`} className="text-(--o-primary-dark) hover:underline">
                                        {r.number}
                                    </Link>
                                ) : (
                                    r.number
                                )}
                                , {t('due')} {formatDate(r.due_on)}
                            </span>
                        </span>
                        {r.late && <span className="badge badge-danger">{t('Late')}</span>}
                        <span className="font-medium tabular-nums">{money(r.balance)}</span>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
