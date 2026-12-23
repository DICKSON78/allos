import { Link } from '@inertiajs/react';
import { FinanceNav, right, supplierFields } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { DataTable, PageHeader } from '@/components/office/ui';
import { formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';

type Supplier = { id: number; name: string; contact_person: string | null; email: string | null; phone: string | null; bills_count: number; purchase_requests_count: number; blocked_at: string | null; owed: { currency: string; amount: number }[] };

export default function Suppliers({ suppliers }: { suppliers: Supplier[] }) {
    return (
        <>
            <PageHeader title={t('Suppliers')} subtitle={t('Who the company buys from, and what it owes them')} icon="Storefront">
                <FormDialog trigger={t('Add supplier')} icon="Plus" title={t('Add supplier')} fields={supplierFields} action="/office/suppliers" />
            </PageHeader>
            <FinanceNav />
            <DataTable
                rows={suppliers}
                empty={t('No suppliers yet.')}
                icon="Storefront"
                columns={[
                    {
                        label: 'Name',
                        cell: (s) => (
                            <Link href={`/office/suppliers/${s.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                {s.name}
                                {s.blocked_at && <span className="badge badge-danger ml-2">{t('Blocked')}</span>}
                            </Link>
                        ),
                    },
                    { label: 'Contact', cell: (s) => [s.contact_person, s.phone, s.email].filter(Boolean).join(' · ') || '–' },
                    { label: 'Purchases', className: right, cell: (s) => s.purchase_requests_count },
                    { label: 'Bills', className: right, cell: (s) => s.bills_count },
                    { label: 'We owe', className: right, cell: (s) => s.owed.map((o) => formatMoney(o.amount, o.currency)).join(', ') || '–' },
                ]}
            />
        </>
    );
}
