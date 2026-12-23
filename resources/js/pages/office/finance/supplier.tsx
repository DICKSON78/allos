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
    supplier: { id: number; name: string; contact_person: string | null; email: string | null; phone: string | null; address: string | null; tax_id: string | null; payment_details: string | null; notes: string | null; payment_days: number | null; blocked_at: string | null; blocked_reason: string | null };
    orders: { id: number; number: string; currency: string; total: number; status: string; expected_on: string | null; created_at: string }[];
    score: { orders: number; on_time: number | null; rejected: number | null } | null;
    owed: Sum[];
    spent: Sum[];
    bills: { id: number; number: string; supplier_reference: string | null; issued_on: string; due_on: string; currency: string; total: number; balance: number; display_status: string }[];
    purchases: { id: number; number: string; title: string; user: Person; currency: string; total: number; status: string; created_at: string }[];
    canDelete: boolean;
};

const all = (sums: Sum[]) => sums.map((s) => formatMoney(s.amount, s.currency)).join(', ');

export default function SupplierPage({ supplier: s, owed, spent, bills, purchases, orders, score, canDelete }: Props) {
    const { id, ...values } = s;
    const initial = Object.fromEntries(supplierFields.map((f) => [f.name, values[f.name as keyof typeof values]]));

    return (
        <>
            <PageHeader title={s.name} subtitle={[s.contact_person, s.phone, s.email].filter(Boolean).join(' · ')} icon="Storefront" back="/office/suppliers" badge={s.blocked_at ? <span className="badge badge-danger">{t('Blocked')}</span> : undefined}>
                {s.blocked_at ? (
                    <ActionButton href={`/office/suppliers/${id}/block`} icon="Check" confirm={t('Use this supplier again?')}>{t('Unblock')}</ActionButton>
                ) : (
                    <FormDialog trigger={t('Block')} icon="XCircle" variant="outline" title={t('Block supplier')} subtitle={t('A blocked supplier gets no new orders. What the company owes is still paid.')} fields={[{ name: 'reason', label: 'Why?', required: true }]} action={`/office/suppliers/${id}/block`} submit={t('Block')} />
                )}
                <FormDialog trigger={t('Edit')} icon="PencilSimple" variant="outline" title={t('Edit supplier')} fields={supplierFields} initial={initial} action={`/office/suppliers/${id}`} method="put" />
                {canDelete && <ActionButton href={`/office/suppliers/${id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this supplier?')} />}
                <Link href={`/office/bills/create?supplier=${id}`} className="btn-primary">
                    <Icon name="Plus" size={16} /> {t('Enter a bill')}
                </Link>
            </PageHeader>
            <FinanceNav />
            {s.blocked_reason && <p className="mb-5 rounded-2xl border border-(--o-border) bg-white px-4 py-3">{t('Blocked: :why', { why: s.blocked_reason })}</p>}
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
                    <h2 className="text-base font-semibold">{t('Orders')}</h2>
                    <DataTable
                        rows={orders}
                        empty={t('No orders yet.')}
                        icon="ClipboardText"
                        columns={[
                            { label: 'Order', cell: (o) => <Link href={`/office/purchases/orders/${o.id}`} className="font-medium text-(--o-primary-dark) hover:underline">{o.number}</Link> },
                            { label: 'Written', cell: (o) => formatDate(o.created_at) },
                            { label: 'Expected', cell: (o) => formatDate(o.expected_on) },
                            { label: 'Total', className: right, cell: (o) => formatMoney(o.total, o.currency) },
                            { label: 'Status', cell: (o) => <Status value={o.status} /> },
                        ]}
                    />
                    <h2 className="text-base font-semibold">{t('Purchase requests')}</h2>
                    <DataTable
                        rows={purchases}
                        empty={t('No purchase requests.')}
                        icon="ShoppingCart"
                        columns={[
                            { label: 'Request', cell: (r) => <Link href={`/office/purchases/${r.id}`} className="font-medium text-(--o-primary-dark) hover:underline">{r.title}</Link> },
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
                            ['Orders', score?.orders],
                            ['Delivered in time', score?.on_time != null ? `${score.on_time}%` : null],
                            ['Rejected goods', score?.rejected != null ? `${score.rejected}%` : null],
                            ['Pays after', s.payment_days !== null ? t(':days days', { days: s.payment_days }) : null],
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
