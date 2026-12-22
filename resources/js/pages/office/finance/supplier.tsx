import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { Facts, FinanceNav, right, supplierFields } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { ActionButton, DataTable, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Person } from '@/types/office';

type Sum = { currency: string; amount: number };
type Props = {
    supplier: { id: number; name: string; contact_person: string | null; email: string | null; phone: string | null; address: string | null; tax_id: string | null; payment_details: string | null; notes: string | null };
    owed: Sum[];
    spent: Sum[];
    bills: { id: number; number: string; supplier_reference: string | null; issued_on: string; due_on: string; currency: string; total: number; balance: number; display_status: string }[];
    purchases: { id: number; title: string; user: Person; currency: string; total: number; status: string; created_at: string }[];
    canDelete: boolean;
};

const all = (sums: Sum[]) => sums.map((s) => formatMoney(s.amount, s.currency)).join(', ');

export default function SupplierPage({ supplier: s, owed, spent, bills, purchases, canDelete }: Props) {
    const { id, ...values } = s;
    const initial = Object.fromEntries(supplierFields.map((f) => [f.name, values[f.name as keyof typeof values]]));

    return (
        <>
            <PageHeader title={s.name} subtitle={[s.contact_person, s.phone, s.email].filter(Boolean).join(' · ')} icon="Storefront" back="/office/suppliers">
                <FormDialog trigger={t('Edit')} icon="PencilSimple" variant="outline" title={t('Edit supplier')} fields={supplierFields} initial={initial} action={`/office/suppliers/${id}`} method="put" />
                {canDelete && <ActionButton href={`/office/suppliers/${id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this supplier?')} />}
                <Link href={`/office/bills/create?supplier=${id}`} className="btn-primary">
                    <Icon name="Plus" size={16} /> {t('Enter a bill')}
                </Link>
            </PageHeader>
            <FinanceNav />
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1fr_340px]">
                <div className="grid gap-5">
                    <h2 className="text-base font-semibold">{t('Bills')}</h2>
                    <DataTable
                        rows={bills}
                        empty={t('No bills yet.')}
                        icon="Receipt"
                        columns={[
                            {
                                label: 'Bill',
                                cell: (b) => (
                                    <Link href={`/office/bills/${b.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                        {b.number}
                                        {b.supplier_reference && <span className="block text-xs font-normal text-(--o-muted)">{b.supplier_reference}</span>}
                                    </Link>
                                ),
                            },
                            { label: 'Issued', cell: (b) => formatDate(b.issued_on) },
                            { label: 'Due', cell: (b) => formatDate(b.due_on) },
                            { label: 'Total', className: right, cell: (b) => formatMoney(b.total, b.currency) },
                            { label: 'Balance', className: right, cell: (b) => formatMoney(b.balance, b.currency) },
                            { label: 'Status', cell: (b) => <Status value={b.display_status} /> },
                        ]}
                    />
                    <h2 className="text-base font-semibold">{t('Purchase requests')}</h2>
                    <DataTable
                        rows={purchases}
                        empty={t('No purchase requests.')}
                        icon="ShoppingCart"
                        columns={[
                            { label: 'Request', cell: (r) => <span className="font-medium">{r.title}</span> },
                            { label: 'Requested by', cell: (r) => r.user.name },
                            { label: 'Date', cell: (r) => formatDate(r.created_at) },
                            { label: 'Total', className: right, cell: (r) => formatMoney(r.total, r.currency) },
                            { label: 'Status', cell: (r) => <Status value={r.status} /> },
                        ]}
                    />
                </div>
                <Panel title={t('Details')} icon="Info">
                    <Facts
                        rows={[
                            ['We owe', all(owed)],
                            ['Billed this year', all(spent)],
                            ['TIN', s.tax_id],
                            ['Address', s.address],
                            ['Payment details', s.payment_details && <span className="whitespace-pre-line">{s.payment_details}</span>],
                        ]}
                    />
                    {s.notes && <p className="mt-4 border-t border-(--o-border) pt-4 whitespace-pre-line text-(--o-muted)">{s.notes}</p>}
                </Panel>
            </div>
        </>
    );
}
