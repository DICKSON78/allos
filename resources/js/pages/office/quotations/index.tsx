import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { SalesNav } from '@/components/office/sales';
import type { QuoteSummary } from '@/components/office/sales';
import { DataTable, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Paginated, Person } from '@/types/office';

type Row = QuoteSummary & { to_name: string; valid_until: string; viewed_at: string | null; creator: Person | null };
type Props = { quotations: Paginated<Row>; statuses: string[]; status: string | null; search: string | null };

export default function Quotations({ quotations, statuses, status, search }: Props) {
    const [text, setText] = useState(search ?? '');
    const show = (next: { status?: string | null; search?: string }) => {
        const query = { status, search: text, ...next };
        router.get('/office/quotations', Object.fromEntries(Object.entries(query).filter(([, v]) => v)) as Record<string, string>, { preserveState: true });
    };

    return (
        <>
            <PageHeader title={t('Quotations')} subtitle={t('Offers to leads and clients, which they can accept online')} icon="FileText">
                <Link href="/office/price-list" className="btn-outline"><Icon name="Tag" size={16} /> {t('Price list')}</Link>
                <Link href="/office/quotations/create" className="btn-primary">
                    <Icon name="Plus" size={16} /> {t('New quotation')}
                </Link>
            </PageHeader>
            <SalesNav />
            <div className="mb-4 flex flex-wrap items-center gap-2.5">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        show({});
                    }}
                >
                    <input
                        type="search"
                        className="form-input max-w-64"
                        placeholder={t('Number, client or title')}
                        aria-label={t('Search')}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                    />
                </form>
                <select className="form-select w-auto!" aria-label={t('Status')} value={status ?? ''} onChange={(e) => show({ status: e.target.value })}>
                    <option value="">{t('Every status')}</option>
                    {statuses.map((s) => (
                        <option key={s} value={s}>{label(s)}</option>
                    ))}
                </select>
            </div>
            <DataTable
                rows={quotations.data}
                empty={t('No quotations found.')}
                icon="FileText"
                columns={[
                    {
                        label: 'Quotation',
                        cell: (q) => (
                            <Link href={`/office/quotations/${q.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                {q.number}
                                <span className="block text-xs font-normal text-(--o-muted)">{q.title}</span>
                            </Link>
                        ),
                    },
                    { label: 'For', cell: (q) => q.to_name },
                    { label: 'Issued', cell: (q) => formatDate(q.issued_on) },
                    { label: 'Valid until', cell: (q) => formatDate(q.valid_until) },
                    { label: 'Prepared by', cell: (q) => q.creator?.name ?? '–' },
                    { label: 'Total', className: 'text-right tabular-nums whitespace-nowrap', cell: (q) => formatMoney(q.total, q.currency) },
                    {
                        label: 'Status',
                        cell: (q) => (
                            <span className="inline-flex items-center gap-1.5">
                                <Status value={q.display_status} />
                                {q.viewed_at && <Icon name="Eye" size={16} label={t('Opened by the client')} />}
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={quotations} />
        </>
    );
}
