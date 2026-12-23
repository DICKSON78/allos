import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { StatusTabs, right } from '@/components/office/finance';
import { PurchasesNav, SearchBox, link } from '@/components/office/purchases';
import { DataTable, DecideButtons, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Order = { id: number; number: string; supplier: Option; request: { id: number; number: string; title: string } | null; project: Option | null; currency: string; total: number; status: string; expected_on: string | null; late: boolean; created_at: string };

export default function Orders({ orders, filter, filters }: { orders: Paginated<Order>; filter: { status?: string; q?: string }; filters: string[] }) {
    const { can } = usePage().props.auth;

    return (
        <>
            <PageHeader title={t('Purchase orders')} subtitle={t('What the company ordered, from whom, and what is still on its way')} icon="ClipboardText">
                {can.includes('finance.manage') && (
                    <Link href="/office/purchases/orders/create" className="btn-primary">
                        <Icon name="Plus" size={16} /> {t('New order')}
                    </Link>
                )}
            </PageHeader>
            <PurchasesNav />
            <StatusTabs all={filters} current={filter.status ?? null} href={(s) => `/office/purchases/orders${s ? `?status=${s}` : ''}`} />
            <SearchBox url="/office/purchases/orders" status={filter.status} value={filter.q} placeholder={t('Number, supplier or item')} />
            <DataTable
                rows={orders.data}
                empty={t('No orders here.')}
                icon="ClipboardText"
                columns={[
                    {
                        label: 'Order',
                        cell: (o) => (
                            <Link href={`/office/purchases/orders/${o.id}`} className={link}>
                                {o.number}
                                <span className="block text-xs font-normal text-(--o-muted)">{[o.request?.title, o.project?.name].filter(Boolean).join(' · ') || formatDate(o.created_at)}</span>
                            </Link>
                        ),
                    },
                    { label: 'Supplier', cell: (o) => o.supplier.name },
                    {
                        label: 'Expected',
                        cell: (o) => (
                            <>
                                {formatDate(o.expected_on)}
                                {o.late && <span className="block text-xs text-(--o-danger)">{t('Late')}</span>}
                            </>
                        ),
                    },
                    { label: 'Total', className: right, cell: (o) => formatMoney(o.total, o.currency) },
                    { label: 'Status', cell: (o) => <Status value={o.status} /> },
                    { label: 'Actions', className: 'text-right', cell: (o) => o.status === 'pending' && <DecideButtons item={`order:${o.id}`} href={`/office/purchases/orders/${o.id}/decide`} /> },
                ]}
            />
            <Pagination page={orders} />
        </>
    );
}
