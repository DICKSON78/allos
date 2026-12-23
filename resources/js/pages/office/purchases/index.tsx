import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { StatusTabs, right } from '@/components/office/finance';
import { PurchaseForm, PurchasesNav, SearchBox, link } from '@/components/office/purchases';
import type { SupplierChoice } from '@/components/office/purchases';
import { DataTable, DecideButtons, Decision, Modal, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Option, Paginated, Person } from '@/types/office';

type Purchase = {
    id: number;
    number: string;
    user: Person;
    supplier: Option | null;
    project: Option | null;
    title: string;
    total: number;
    currency: string;
    status: string;
    needed_by: string | null;
    created_at: string;
    items_count: number;
    approvals: Approval[];
    approval_steps: ApprovalStep[];
    orders: { id: number; number: string; status: string }[];
    bills: { id: number; number: string; status: string }[];
};

type Props = { purchases: Paginated<Purchase>; filter: { status?: string; q?: string }; filters: string[]; projects: Option[]; suppliers: SupplierChoice[]; currencies: string[] };

export default function Purchases({ purchases, filter, filters, suppliers, currencies, projects }: Props) {
    const { can } = usePage().props.auth;
    const [open, setOpen] = useState(false);

    return (
        <>
            <PageHeader title={t('Purchases')} subtitle={t('Ask for something the office should buy')} icon="ShoppingCart">
                {can.includes('finance.manage') && (
                    <Link href="/office/suppliers" className="btn-outline">
                        <Icon name="Storefront" size={16} /> {t('Suppliers')}
                    </Link>
                )}
                <button type="button" className="btn-primary" onClick={() => setOpen(true)}>
                    <Icon name="Plus" size={16} /> {t('New request')}
                </button>
            </PageHeader>
            <PurchasesNav />
            <StatusTabs all={filters} current={filter.status ?? null} href={(s) => `/office/purchases${s ? `?status=${s}` : ''}`} />
            <SearchBox url="/office/purchases" status={filter.status} value={filter.q} placeholder={t('Number, title or item')} />
            <DataTable
                rows={purchases.data}
                empty={t('No purchase requests here.')}
                icon="ShoppingCart"
                columns={[
                    {
                        label: 'Request',
                        cell: (p) => (
                            <Link href={`/office/purchases/${p.id}`} className={link}>
                                {p.title}
                                <span className="block text-xs font-normal text-(--o-muted)">{[p.number, p.project?.name].filter(Boolean).join(' · ')}</span>
                            </Link>
                        ),
                    },
                    {
                        label: 'Requested by',
                        cell: (p) => (
                            <>
                                {p.user.name}
                                <span className="block text-xs text-(--o-muted)">{formatDate(p.created_at)}</span>
                            </>
                        ),
                    },
                    { label: 'Needed by', cell: (p) => formatDate(p.needed_by) },
                    { label: 'Total', className: right, cell: (p) => formatMoney(p.total, p.currency) },
                    {
                        label: 'Status',
                        cell: (p) => (
                            <>
                                <Status value={p.status} />
                                <Decision approvals={p.approvals.filter((a) => a.comment)} steps={p.status === 'pending' ? p.approval_steps : undefined} />
                            </>
                        ),
                    },
                    {
                        label: 'Order',
                        cell: (p) =>
                            p.orders.filter((o) => o.status !== 'cancelled').map((o) => (
                                <Link key={o.id} href={`/office/purchases/orders/${o.id}`} className="block text-xs text-(--o-primary-dark) hover:underline">
                                    {o.number}
                                </Link>
                            )),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (p) => p.status === 'pending' && <DecideButtons item={`purchase:${p.id}`} href={`/office/purchases/${p.id}/decide`} />,
                    },
                ]}
            />
            <Pagination page={purchases} />
            <Modal open={open} onClose={() => setOpen(false)} title={t('New purchase request')} wide>
                <PurchaseForm suppliers={suppliers} currencies={currencies} projects={projects} current={null} onDone={() => setOpen(false)} />
            </Modal>
        </>
    );
}
