import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { FieldDef } from '@/components/office/form';
import { SubNav } from '@/components/office/sub-nav';
import { formatMoney, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option } from '@/types/office';

export const FinanceNav = () => (
    <SubNav
        name="Finance"
        pages={[
            { path: '/office/finance', label: 'Overview', icon: 'Gauge', can: 'finance.view' },
            { path: '/office/accounts', label: 'Accounts', icon: 'Bank', can: 'finance.view', also: ['/office/accounts/'] },
            { path: '/office/invoices', label: 'Invoices', icon: 'Invoice', can: 'finance.manage', also: ['/office/invoices/'] },
            { path: '/office/recurring-invoices', label: 'Recurring', icon: 'ArrowClockwise', can: 'finance.manage', also: ['/office/recurring-invoices/'] },
            { path: '/office/bills', label: 'Bills', icon: 'Receipt', can: 'spending.approve', also: ['/office/bills/'] },
            { path: '/office/suppliers', label: 'Suppliers', icon: 'Storefront', can: 'finance.manage', also: ['/office/suppliers/'] },
            { path: '/office/ageing', label: 'Who owes', icon: 'Hourglass', can: 'finance.view' },
            { path: '/office/finance-report', label: 'Report', icon: 'ChartLineUp', can: 'finance.view' },
        ]}
    />
);

export type AccountChoice = Option & { currency: string };

export const named = (list: string[]): Option[] =>
    list.map((x) => ({ id: x, name: label(x) }));

/** Which account the money moved in. Without accounts there is nothing to ask. */
export function accountFields(accounts: AccountChoice[], currency: string): FieldDef[] {
    if (accounts.length === 0) {
        return [];
    }

    const same = accounts.filter((a) => a.currency === currency);
    const other = accounts.filter((a) => a.currency !== currency);

    return [
        {
            name: 'account_id',
            label: 'Account',
            type: 'select',
            options: [...same, ...other].map((a) => ({ id: a.id, name: `${a.name} (${a.currency})` })),
            ...(same.length === 0 ? { none: 'Not in one of the accounts' } : {}),
        },
        ...(other.length > 0
            ? [
                  {
                      name: 'account_amount',
                      label: 'Amount in the currency of the account',
                      hint: `Only when the account is not in ${currency}.`,
                  },
              ]
            : []),
    ];
}

export const methods = ['bank', 'mobile_money', 'cash', 'card', 'cheque'];

/** Fields for money that settles an invoice or a bill. */
export const paymentFields = (accounts: AccountChoice[], currency: string, held: string): FieldDef[] => [
    { name: 'amount', label: 'Amount', required: true, half: true },
    { name: 'paid_on', label: 'Date', type: 'date', required: true, half: true, max: isoDate() },
    ...accountFields(accounts, currency),
    { name: 'method', label: 'Method', type: 'select', half: true, options: named(methods) },
    { name: 'reference', label: 'Reference', half: true },
    { name: 'withheld', label: 'Withholding tax in this amount', hint: held },
];

export const right = 'text-right tabular-nums whitespace-nowrap';

export function CurrencyTabs({ currencies, current, href }: { currencies: string[]; current: string; href: (c: string) => string }) {
    return (
        <nav className="tabs" aria-label={t('Currency')}>
            {currencies.map((c) => (
                <Link key={c} href={href(c)} className="tab" aria-pressed={c === current} preserveScroll>
                    {c}
                </Link>
            ))}
        </nav>
    );
}

export function StatusTabs({ all, current, href }: { all: string[]; current: string | null; href: (s: string | null) => string }) {
    return (
        <nav className="tabs mb-4" aria-label={t('Status')}>
            {[null, ...all].map((s) => (
                <Link key={s ?? 'all'} href={href(s)} className="tab" aria-pressed={current === s} preserveScroll>
                    {s ? label(s) : t('All')}
                </Link>
            ))}
        </nav>
    );
}

export function Facts({ rows }: { rows: [string, ReactNode][] }) {
    return (
        <dl className="space-y-3">
            {rows.map(([k, v]) => (
                <div key={k} className="flex justify-between gap-4">
                    <dt className="text-(--o-muted)">{t(k)}</dt>
                    <dd className="min-w-0 text-right font-medium break-words tabular-nums">{v || '–'}</dd>
                </div>
            ))}
        </dl>
    );
}

/** Two bars for each month: money that came in or was earned, and money that went out. */
export function MonthBars({ months, currency = '', names, text = (v) => formatMoney(v, currency) }: { months: { month: string; a: number; b: number }[]; currency?: string; names: [string, string]; text?: (value: number) => string }) {
    const top = Math.max(...months.flatMap((m) => [m.a, m.b]), 1);
    const bars = ['#109fe3', '#2c3892'];

    return (
        <>
            <div className="flex h-52 gap-1 sm:gap-2">
                {months.map((m) => (
                    <div key={m.month} className="group relative flex min-w-0 flex-1 flex-col text-center" tabIndex={0} aria-label={`${formatMonth(m.month)}: ${names[0]} ${text(m.a)}, ${names[1]} ${text(m.b)}`}>
                        <div className="flex flex-1 items-end justify-center gap-0.5">
                            {[m.a, m.b].map((v, i) => (
                                <div key={i} className="w-full max-w-4 rounded-t-[4px]" style={{ height: v > 0 ? `${Math.max((v / top) * 100, 1)}%` : '2px', background: bars[i], opacity: v > 0 ? 1 : 0.15 }} />
                            ))}
                        </div>
                        <span className="mt-2 text-xs text-(--o-muted)">{formatMonth(m.month).slice(0, 3)}</span>
                        <div role="tooltip" className="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-xl border border-(--o-border) bg-white px-3 py-2 text-left text-xs whitespace-nowrap shadow-md group-hover:block group-focus:block">
                            <strong className="block">{formatMonth(m.month)}</strong>
                            {[m.a, m.b].map((v, i) => (
                                <span key={i} className="mt-1 flex items-center gap-1.5 tabular-nums">
                                    <span className="size-2.5 rounded-[3px]" style={{ background: bars[i] }} />
                                    {names[i]}: {text(v)}
                                </span>
                            ))}
                        </div>
                    </div>
                ))}
            </div>
            <p className="mt-3 flex flex-wrap gap-4 text-xs text-(--o-muted)">
                {names.map((n, i) => (
                    <span key={n} className="inline-flex items-center gap-1.5">
                        <span className="size-3 rounded-[4px]" style={{ background: bars[i] }} /> {n}
                    </span>
                ))}
            </p>
        </>
    );
}

export const supplierFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true },
    { name: 'contact_person', label: 'Contact person', half: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'email', label: 'Email', type: 'email', half: true },
    { name: 'tax_id', label: 'TIN', half: true },
    { name: 'address', label: 'Address' },
    { name: 'payment_days', label: 'Pays after (days)', type: 'number', min: '0', max: '365', half: true, hint: 'Days we have to pay an invoice.' },
    { name: 'payment_details', label: 'Payment details', type: 'textarea', rows: 2, hint: 'Bank account or mobile money number.' },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
];
