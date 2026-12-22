import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FinanceNav, named, right } from '@/components/office/finance';
import type { AccountChoice } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef, FormValues } from '@/components/office/form';
import { ActionButton, DataTable, PageHeader, Panel, StatTile, Status, showErrors } from '@/components/office/ui';
import { currencyDecimals, formatDate, formatMoney, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Person } from '@/types/office';
import { TransferButton, accountForm, accountValues } from './accounts';
import type { Account } from './accounts';

type Entry = {
    id: number;
    happened_on: string;
    amount: number;
    balance: number;
    category: string;
    description: string;
    reference: string | null;
    source_type: string | null;
    transfer: string | null;
    checked_at: string | null;
    creator: Person | null;
};

type Props = {
    account: Account;
    month: string;
    opening: number;
    entries: Entry[];
    checked: number;
    unchecked: number;
    accounts: AccountChoice[];
    currencies: string[];
    kinds: string[];
    categories: { in: string[]; out: string[] };
};

const shift = (month: string, by: number) => {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(y, m - 1 + by);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

export default function AccountPage(p: Props) {
    const { account: a, month, entries } = p;
    const manage = usePage().props.auth.can.includes('finance.manage');
    const url = `/office/accounts/${a.id}`;
    const money = (n: number) => formatMoney(n, a.currency);
    const sum = (sign: 1 | -1) => entries.reduce((n, e) => n + Math.max(e.amount * sign, 0), 0);
    const [picked, setPicked] = useState<number[]>([]);
    const [statement, setStatement] = useState('');
    const typed = Math.round(Number(statement.replaceAll(',', '')) * 10 ** currencyDecimals(a.currency));
    const gap = statement.trim() && !Number.isNaN(typed) ? typed - p.checked : null;
    const check = (checked: boolean) =>
        router.post(`${url}/check`, { entry_ids: picked, checked }, { preserveScroll: true, onSuccess: () => setPicked([]), onError: showErrors });
    const entryFields = (way: 'in' | 'out'): FieldDef[] => [
        { name: 'amount', label: 'Amount', required: true, half: true },
        { name: 'happened_on', label: 'Date', type: 'date', required: true, half: true, max: isoDate() },
        { name: 'category', label: 'Category', type: 'select', options: named(p.categories[way]) },
        { name: 'description', label: 'Description', required: true },
        { name: 'reference', label: 'Reference' },
    ];

    return (
        <>
            <PageHeader title={a.name} subtitle={[label(a.kind), a.bank, a.number].filter(Boolean).join(' · ')} icon="Bank" back="/office/accounts" badge={!a.active && <Status value="inactive" />}>
                {manage && (
                    <>
                        <FormDialog icon="PencilSimple" variant="outline" triggerTitle={t('Edit')} title={t('Edit account')} fields={accountForm(p.currencies, p.kinds, true)} initial={accountValues(a)} action={url} method="put" />
                        {a.active && (
                            <>
                                <TransferButton accounts={p.accounts} from={a.id} />
                                <FormDialog
                                    trigger={t('Money in')}
                                    icon="Plus"
                                    variant="outline"
                                    title={t('Money in')}
                                    subtitle={t('Payments of clients are recorded on the invoice, not here.')}
                                    fields={entryFields('in')}
                                    initial={{ happened_on: isoDate() }}
                                    extra={{ direction: 'in' }}
                                    action={`${url}/entries`}
                                />
                                <FormDialog
                                    trigger={t('Money out')}
                                    icon="Money"
                                    title={t('Money out')}
                                    subtitle={t('Bills, claims and salaries are paid on their own pages. This is for everything else, such as bank charges.')}
                                    fields={entryFields('out')}
                                    initial={{ happened_on: isoDate(), category: 'bank_charges' }}
                                    extra={{ direction: 'out' }}
                                    action={`${url}/entries`}
                                />
                            </>
                        )}
                    </>
                )}
            </PageHeader>
            <FinanceNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Balance today')} value={money(a.balance)} icon="Wallet" />
                <StatTile name={t('In, :month', { month: formatMonth(month) })} value={money(sum(1))} icon="Plus" />
                <StatTile name={t('Out, :month', { month: formatMonth(month) })} value={money(sum(-1))} icon="Money" />
                <StatTile name={t('Not checked yet')} value={p.unchecked} icon="ListChecks" />
            </div>
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <Link href={`${url}?month=${shift(month, -1)}`} className="btn-outline btn-xs" aria-label={t('Previous month')}>
                    <Icon name="CaretLeft" size={14} />
                </Link>
                <strong>{formatMonth(month)}</strong>
                <Link href={`${url}?month=${shift(month, 1)}`} className="btn-outline btn-xs" aria-label={t('Next month')}>
                    <Icon name="CaretRight" size={14} />
                </Link>
                <span className="flex-1" />
                {picked.length > 0 && (
                    <>
                        <button type="button" className="btn-primary btn-xs" onClick={() => check(true)}>
                            <Icon name="Check" size={14} /> {t('On the statement (:n)', { n: picked.length })}
                        </button>
                        <button type="button" className="btn-outline btn-xs" onClick={() => check(false)}>
                            {t('Take the check off')}
                        </button>
                    </>
                )}
                <a href={`${url}/export?month=${month}`} className="btn-outline btn-xs">
                    <Icon name="DownloadSimple" size={14} /> CSV
                </a>
            </div>
            <DataTable
                rows={[...entries].reverse()}
                empty={t('Nothing moved in this month.')}
                icon="Bank"
                columns={[
                    ...(manage
                        ? [
                              {
                                  label: 'Checked',
                                  cell: (e: Entry) => (
                                      <label className="flex items-center gap-2">
                                          <input type="checkbox" className="size-4 accent-(--o-primary)" aria-label={t('Choose :name', { name: e.description })} checked={picked.includes(e.id)} onChange={(x) => setPicked((l) => (x.target.checked ? [...l, e.id] : l.filter((i) => i !== e.id)))} />
                                          {e.checked_at && <Icon name="CheckCircle" size={18} label={t('Checked against the statement')} className="text-(--o-success)" />}
                                      </label>
                                  ),
                              },
                          ]
                        : []),
                    { label: 'Date', cell: (e) => formatDate(e.happened_on) },
                    {
                        label: 'Description',
                        cell: (e) => (
                            <>
                                <span className="font-medium">{e.description}</span>
                                <span className="block text-xs text-(--o-muted)">{[label(e.category), e.reference, e.creator?.name].filter(Boolean).join(' · ')}</span>
                            </>
                        ),
                    },
                    { label: 'In', className: right, cell: (e) => (e.amount > 0 ? money(e.amount) : '') },
                    { label: 'Out', className: right, cell: (e) => (e.amount < 0 ? money(-e.amount) : '') },
                    { label: 'Balance', className: right, cell: (e) => money(e.balance) },
                    { label: 'Actions', className: 'text-right', cell: (e) => manage && !e.checked_at && <EntryActions entry={e} p={p} fields={entryFields(e.amount > 0 ? 'in' : 'out')} /> },
                ]}
            />
            <p className="mt-3 text-right text-(--o-muted)">
                {t('Balance before :month: :amount', { month: formatMonth(month), amount: money(p.opening) })}
            </p>
            {manage && (
                <Panel title={t('Compare with the bank statement')} icon="ListChecks" className="mt-5 max-w-2xl">
                    <p className="mb-4 text-(--o-muted)">{t('Tick every entry that is on the statement. When the checked balance equals the balance of the bank, nothing is missing.')}</p>
                    <div className="grid items-end gap-4 sm:grid-cols-3">
                        <div>
                            <p className="form-label">{t('Checked balance')}</p>
                            <p className="py-2 font-semibold tabular-nums">{money(p.checked)}</p>
                        </div>
                        <label>
                            <span className="form-label">{t('Balance on the statement')}</span>
                            <input className="form-input" inputMode="decimal" value={statement} onChange={(e) => setStatement(e.target.value)} />
                        </label>
                        <div>
                            <p className="form-label">{t('Difference')}</p>
                            <p className={`py-2 font-semibold tabular-nums ${gap ? 'text-(--o-danger)' : ''}`}>{gap === null ? '–' : gap === 0 ? t('None, it matches') : money(gap)}</p>
                        </div>
                    </div>
                </Panel>
            )}
        </>
    );
}

function EntryActions({ entry: e, p, fields }: { entry: Entry; p: Props; fields: FieldDef[] }) {
    const { account: a } = p;
    const values: FormValues = {
        amount: String(Math.abs(e.amount) / 10 ** currencyDecimals(a.currency)),
        happened_on: e.happened_on,
        category: e.category,
        description: e.description,
        reference: e.reference,
        account_id: a.id,
    };
    const paid = !!e.source_type;

    return (
        <span className="inline-flex gap-1.5">
            {!e.transfer && (
                <FormDialog
                    icon="PencilSimple"
                    small
                    variant="outline"
                    triggerTitle={t('Edit')}
                    title={t('Edit entry')}
                    subtitle={paid ? t('This entry comes from a payment, so only the account and the reference can change here.') : undefined}
                    fields={
                        paid
                            ? [
                                  { name: 'account_id', label: 'Account', type: 'select', options: p.accounts.filter((x) => x.currency === a.currency) },
                                  { name: 'reference', label: 'Reference' },
                              ]
                            : fields
                    }
                    initial={values}
                    extra={{ direction: e.amount > 0 ? 'in' : 'out' }}
                    action={`/office/account-entries/${e.id}`}
                    method="put"
                />
            )}
            {!paid && <ActionButton href={`/office/account-entries/${e.id}`} method="delete" icon="Trash" title={t('Remove')} confirm={t(e.transfer ? 'Remove this transfer from both accounts?' : 'Remove this entry?')} />}
        </span>
    );
}
