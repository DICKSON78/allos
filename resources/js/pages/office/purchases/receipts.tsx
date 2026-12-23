import { Link } from '@inertiajs/react';
import { PurchasesNav, link } from '@/components/office/purchases';
import { DataTable, PageHeader, Pagination, Panel, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Receipt = { id: number; number: string; received_on: string; delivery_note: string | null; cancelled_at: string | null; user: Person; order: { id: number; number: string; supplier: Option }; items: { id: number; accepted: number; rejected: number; line: { description: string } }[] };
type Expected = { id: number; number: string; supplier: Option; status: string; expected_on: string | null; late: boolean; mine: boolean };

export default function Receipts({ receipts, expected }: { receipts: Paginated<Receipt>; expected: Expected[] }) {
    return (
        <>
            <PageHeader title={t('Goods received')} subtitle={t('Count each delivery against its order. The bill is compared with it later.')} icon="Package" />
            <PurchasesNav />
            <Panel title={t('On the way')} icon="Truck" className="mb-5">
                {expected.length === 0 && <p className="text-(--o-muted)">{t('No delivery is expected.')}</p>}
                <ul className="divide-y divide-(--o-border)">
                    {expected.map((o) => (
                        <li key={o.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                            <span>
                                <Link href={`/office/purchases/orders/${o.id}`} className={link}>{o.number}</Link>
                                <span className="block text-xs text-(--o-muted)">
                                    {o.supplier.name} · {formatDate(o.expected_on)} {o.late && <span className="text-(--o-danger)">{t('Late')}</span>}
                                </span>
                            </span>
                            <span className="inline-flex items-center gap-2">
                                <Status value={o.status} />
                                {o.mine && <Link href={`/office/purchases/orders/${o.id}`} className="btn-outline btn-xs">{t('Open to receive')}</Link>}
                            </span>
                        </li>
                    ))}
                </ul>
            </Panel>
            <DataTable
                rows={receipts.data}
                empty={t('Nothing received yet.')}
                icon="Package"
                columns={[
                    {
                        label: 'Delivery',
                        cell: (r) => (
                            <>
                                <Link href={`/office/purchases/orders/${r.order.id}`} className={link}>{r.number}</Link>
                                <span className="block text-xs text-(--o-muted)">{[r.order.number, r.delivery_note].filter(Boolean).join(' · ')}</span>
                                {r.cancelled_at && <span className="text-xs text-(--o-danger)">{t('Undone')}</span>}
                            </>
                        ),
                    },
                    { label: 'Supplier', cell: (r) => r.order.supplier.name },
                    { label: 'Came on', cell: (r) => formatDate(r.received_on) },
                    { label: 'Received by', cell: (r) => r.user.name },
                    {
                        label: 'Items',
                        cell: (r) =>
                            r.items.map((i) => (
                                <span key={i.id} className="block text-xs">
                                    {i.accepted} × {i.line.description}
                                    {i.rejected > 0 && <span className="text-(--o-danger)"> · {t(':count rejected', { count: i.rejected })}</span>}
                                </span>
                            )),
                    },
                ]}
            />
            <Pagination page={receipts} />
        </>
    );
}
