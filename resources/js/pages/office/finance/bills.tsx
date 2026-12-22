import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FinanceNav, StatusTabs, right } from '@/components/office/finance';
import { DataTable, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

export type BillSummary = {
    id: number;
    number: string;
    supplier: Person;
    project: Option | null;
    supplier_reference: string | null;
    category: string;
    currency: string;
    total: number;
    paid: number;
    balance: number;
    issued_on: string;
    due_on: string;
    repeats: string | null;
    next_on: string | null;
    display_status: string;
};

export default function Bills({ bills, status, filters }: { bills: Paginated<BillSummary>; status: string | null; filters: string[] }) {
    const { can } = usePage().props.auth;

    return (
        <>
            <PageHeader title={t('Bills')} subtitle={t('Invoices from suppliers, approved before they are paid')} icon="Receipt">
                {can.includes('finance.manage') && (
                    <Link href="/office/bills/create" className="btn-primary">
                        <Icon name="Plus" size={16} /> {t('Enter a bill')}
                    </Link>
                )}
            </PageHeader>
            <FinanceNav />
            <StatusTabs all={filters} current={status} href={(s) => `/office/bills${s ? `?status=${s}` : ''}`} />
            <DataTable
                rows={bills.data}
                empty={t('No bills here.')}
                icon="Receipt"
                columns={[
                    {
                        label: 'Bill',
                        cell: (b) => (
                            <Link href={`/office/bills/${b.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                {b.number}
                                <span className="block text-xs font-normal text-(--o-muted)">{[b.supplier_reference, label(b.category)].filter(Boolean).join(' · ')}</span>
                            </Link>
                        ),
                    },
                    {
                        label: 'Supplier',
                        cell: (b) => (
                            <>
                                {b.supplier.name}
                                {b.project && <span className="block text-xs text-(--o-muted)">{b.project.name}</span>}
                            </>
                        ),
                    },
                    { label: 'Issued', cell: (b) => formatDate(b.issued_on) },
                    { label: 'Due', cell: (b) => formatDate(b.due_on) },
                    { label: 'Total', className: right, cell: (b) => formatMoney(b.total, b.currency) },
                    { label: 'Balance', className: right, cell: (b) => formatMoney(b.balance, b.currency) },
                    {
                        label: 'Status',
                        cell: (b) => (
                            <span className="inline-flex items-center gap-1.5">
                                <Status value={b.display_status} />
                                {b.repeats && <Icon name="ArrowClockwise" size={14} label={t('Repeats')} />}
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={bills} />
        </>
    );
}
