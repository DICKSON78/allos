import { Link, usePage } from '@inertiajs/react';
import { FinanceNav, named, right } from '@/components/office/finance';
import type { AccountChoice } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { ActionButton, DataTable, PageHeader, StatTile, Status } from '@/components/office/ui';
import { currencyDecimals, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';

export type Account = {
    id: number;
    name: string;
    kind: string;
    currency: string;
    bank: string | null;
    number: string | null;
    opening_balance: number;
    opened_on: string;
    active: boolean;
    balance: number;
    entries_count?: number;
    unchecked_count?: number;
};

export const accountForm = (currencies: string[], kinds: string[], editing = false): FieldDef[] => [
    { name: 'name', label: 'Name', required: true, placeholder: 'CRDB main account' },
    { name: 'kind', label: 'Kind', type: 'select', options: named(kinds), half: true },
    { name: 'currency', label: 'Currency', type: 'select', options: currencies.map((c) => ({ id: c, name: c })), half: true },
    { name: 'bank', label: 'Bank or network', half: true },
    { name: 'number', label: 'Account number', half: true },
    { name: 'opened_on', label: 'Start here from', type: 'date', required: true, half: true, max: isoDate() },
    { name: 'opening_balance', label: 'Balance on the morning of that day', half: true, placeholder: '0' },
    ...(editing ? [{ name: 'active', label: 'In use', type: 'checkbox' as const }] : []),
];

export const accountValues = (a: Account) => ({
    name: a.name,
    kind: a.kind,
    currency: a.currency,
    bank: a.bank,
    number: a.number,
    opened_on: a.opened_on,
    opening_balance: String(a.opening_balance / 10 ** currencyDecimals(a.currency)),
    active: a.active,
});

export function TransferButton({ accounts, from }: { accounts: AccountChoice[]; from?: number }) {
    if (accounts.length < 2) {
        return null;
    }

    const options = accounts.map((a) => ({ id: a.id, name: `${a.name} (${a.currency})` }));
    const mixed = new Set(accounts.map((a) => a.currency)).size > 1;

    return (
        <FormDialog
            trigger={t('Move money')}
            icon="ArrowRight"
            variant="outline"
            title={t('Move money between accounts')}
            subtitle={t('For example cash taken from the bank for the petty cash box.')}
            fields={[
                { name: 'from_id', label: 'From', type: 'select', options, half: true },
                { name: 'to_id', label: 'To', type: 'select', options, half: true },
                { name: 'amount', label: 'Amount', required: true, half: true },
                { name: 'happened_on', label: 'Date', type: 'date', required: true, half: true, max: isoDate() },
                ...(mixed ? [{ name: 'received', label: 'Amount that arrived', hint: 'Only when the two accounts have different currencies.' }] : []),
                { name: 'reference', label: 'Reference' },
            ]}
            initial={{ happened_on: isoDate(), from_id: from ?? accounts[0].id, to_id: accounts.find((a) => a.id !== (from ?? accounts[0].id))!.id }}
            action="/office/accounts/transfer"
        />
    );
}

export default function Accounts({ accounts, currencies, kinds }: { accounts: Account[]; currencies: string[]; kinds: string[] }) {
    const manage = usePage().props.auth.can.includes('finance.manage');
    const used = accounts.filter((a) => a.active);

    return (
        <>
            <PageHeader title={t('Accounts')} subtitle={t('Bank accounts, cash boxes and mobile money of the company')} icon="Bank">
                {manage && (
                    <>
                        <TransferButton accounts={used} />
                        <FormDialog trigger={t('Add account')} icon="Plus" title={t('Add account')} fields={accountForm(currencies, kinds)} initial={{ opened_on: isoDate() }} action="/office/accounts" />
                    </>
                )}
            </PageHeader>
            <FinanceNav />
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {currencies.map((c) => (
                    <StatTile key={c} name={t('Total in :currency', { currency: c })} value={formatMoney(used.filter((a) => a.currency === c).reduce((n, a) => n + a.balance, 0), c)} icon="Wallet" />
                ))}
            </div>
            <DataTable
                rows={accounts}
                empty={t('No accounts yet. Add the bank account and the petty cash box first.')}
                icon="Bank"
                columns={[
                    {
                        label: 'Account',
                        cell: (a) => (
                            <Link href={`/office/accounts/${a.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                {a.name}
                                <span className="block text-xs font-normal text-(--o-muted)">{[a.bank, a.number].filter(Boolean).join(' · ')}</span>
                            </Link>
                        ),
                    },
                    { label: 'Kind', cell: (a) => label(a.kind) },
                    { label: 'Balance', className: right, cell: (a) => <span className="font-medium">{formatMoney(a.balance, a.currency)}</span> },
                    { label: 'Not checked yet', className: right, cell: (a) => a.unchecked_count },
                    { label: 'Status', cell: (a) => <Status value={a.active ? 'active' : 'inactive'} /> },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (a) =>
                            manage && (
                                <span className="inline-flex gap-1.5">
                                    <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit account')} fields={accountForm(currencies, kinds, true)} initial={accountValues(a)} action={`/office/accounts/${a.id}`} method="put" />
                                    {a.entries_count === 0 && <ActionButton href={`/office/accounts/${a.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete the account :name?', { name: a.name })} />}
                                </span>
                            ),
                    },
                ]}
            />
        </>
    );
}
