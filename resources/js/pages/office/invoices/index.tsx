import { Link, router } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FinanceNav, StatusTabs } from '@/components/office/finance';
import {
    DataTable,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated, Person } from '@/types/office';

export type InvoiceSummary = {
    id: number;
    number: string;
    client: Person;
    currency: string;
    issued_on: string;
    due_on: string;
    total: number;
    paid: number;
    balance: number;
    display_status: string;
};

export default function Invoices({
    invoices,
    status,
    filters,
    q,
}: {
    invoices: Paginated<InvoiceSummary>;
    status: string | null;
    filters: string[];
    q: string;
}) {
    const at = (s: string | null, text = q) =>
        `/office/invoices?${new URLSearchParams({ ...(s ? { status: s } : {}), ...(text ? { q: text } : {}) })}`;

    return (
        <>
            <PageHeader
                title={t('Invoices')}
                subtitle={t('What clients owe and have paid')}
                icon="Invoice"
            >
                <Link href="/office/invoices/create" className="btn-primary">
                    <Icon name="Plus" size={16} /> {t('New invoice')}
                </Link>
            </PageHeader>
            <FinanceNav />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <StatusTabs all={filters} current={status} href={(s) => at(s)} />
                <form
                    role="search"
                    className="mb-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(at(status, String(new FormData(e.currentTarget).get('q'))));
                    }}
                >
                    <input
                        name="q"
                        type="search"
                        className="form-input"
                        defaultValue={q}
                        placeholder={t('Number or client')}
                        aria-label={t('Search')}
                    />
                </form>
            </div>
            <DataTable
                rows={invoices.data}
                empty={t('No invoices here.')}
                icon="Invoice"
                columns={[
                    {
                        label: 'Number',
                        cell: (i) => (
                            <Link
                                href={`/office/invoices/${i.id}`}
                                className="font-medium text-(--o-primary-dark) hover:underline"
                            >
                                {i.number}
                            </Link>
                        ),
                    },
                    { label: 'Client', cell: (i) => i.client.name },
                    { label: 'Issued', cell: (i) => formatDate(i.issued_on) },
                    { label: 'Due', cell: (i) => formatDate(i.due_on) },
                    {
                        label: 'Total',
                        className: 'text-right tabular-nums whitespace-nowrap',
                        cell: (i) => formatMoney(i.total, i.currency),
                    },
                    {
                        label: 'Balance',
                        className: 'text-right tabular-nums whitespace-nowrap',
                        cell: (i) => formatMoney(i.balance, i.currency),
                    },
                    {
                        label: 'Status',
                        cell: (i) => <Status value={i.display_status} />,
                    },
                ]}
            />
            <Pagination page={invoices} />
        </>
    );
}
