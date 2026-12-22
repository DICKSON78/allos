import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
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
}: {
    invoices: Paginated<InvoiceSummary>;
}) {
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
            <DataTable
                rows={invoices.data}
                empty={t('No invoices yet.')}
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
