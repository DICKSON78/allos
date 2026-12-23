import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts, right } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { PurchaseForm, PurchasesNav, QuoteForm, link } from '@/components/office/purchases';
import type { PurchaseItem, Quote, SupplierChoice } from '@/components/office/purchases';
import { ActionButton, DataTable, DecideButtons, Decision, Empty, FileLinks, Modal, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Attachment, OfficeActivity, Option, Person } from '@/types/office';

type Props = {
    purchase: {
        id: number; number: string; user_id: number; user: Person; supplier: Option | null; supplier_id: number | null; project: Option | null; project_id: number | null; title: string; justification: string | null; needed_by: string | null;
        total: number; currency: string; status: string; created_at: string; received_at: string | null; receiver: Person | null; items: PurchaseItem[]; left: Record<string, number>; attachments: Attachment[]; approvals: Approval[]; approval_steps: ApprovalStep[]; activities: OfficeActivity[];
        orders: { id: number; number: string; supplier: Option; currency: string; total: number; status: string; expected_on: string | null }[];
        bills: { id: number; number: string; supplier: Option; currency: string; total: number; display_status: string }[];
    };
    quotes: Quote[];
    offers: { have: number; need: number };
    canMail: boolean;
    projects: Option[];
    suppliers: SupplierChoice[];
    currencies: string[];
};

export default function PurchasePage({ purchase: p, quotes, offers, canMail, projects, suppliers, currencies }: Props) {
    const { user, can } = usePage().props.auth;
    const [editing, setEditing] = useState(false);
    const finance = can.includes('finance.manage');
    const mine = p.user_id === user.id;
    const url = `/office/purchases/${p.id}`;
    const money = (n: number) => formatMoney(n, p.currency);
    const approved = ['approved', 'ordered'].includes(p.status);
    const live = p.orders.filter((o) => !['cancelled', 'rejected'].includes(o.status));
    const left = Object.values(p.left).some((n) => n > 0);

    return (
        <>
            <PageHeader title={p.title} subtitle={[p.number, p.user.name, formatDate(p.created_at)].join(' · ')} icon="ShoppingCart" back="/office/purchases" badge={<Status value={p.status} />}>
                {p.status === 'pending' && <DecideButtons item={`purchase:${p.id}`} href={`${url}/decide`} />}
                {p.status === 'pending' && mine && (
                    <button type="button" className="btn-outline btn-xs" onClick={() => setEditing(true)}>
                        <Icon name="PencilSimple" size={14} /> {t('Edit')}
                    </button>
                )}
                {((p.status === 'pending' && mine) || (p.status === 'approved' && live.length === 0 && (mine || finance))) && (
                    <ActionButton href={`${url}/cancel`} icon="X" confirm={t('Cancel this request?')}>
                        {t('Cancel')}
                    </ActionButton>
                )}
                {approved && (mine || finance) && (live.length === 0 || (left && live.every((o) => ['received', 'closed'].includes(o.status)))) && (
                    <ActionButton href={`${url}/finish`} icon="Check" confirm={live.length === 0 ? t('Did you buy and get this without an order, for example in a shop?') : t('Is nothing more needed for this request?')}>
                        {live.length === 0 ? t('Received without an order') : t('Nothing more needed')}
                    </ActionButton>
                )}
                {finance && approved && left && (
                    <Link href={`/office/purchases/orders/create?request=${p.id}`} className="btn-primary btn-xs">
                        <Icon name="ClipboardText" size={14} /> {t('Write an order')}
                    </Link>
                )}
                {finance && live.length === 0 && (approved || p.status === 'received') && (
                    <Link href={`/office/bills/create?purchase=${p.id}`} className="btn-outline btn-xs">
                        <Icon name="Receipt" size={14} /> {t('Enter bill')}
                    </Link>
                )}
                {mine && ['rejected', 'cancelled'].includes(p.status) && p.orders.length === 0 && <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this request and its files?')} />}
            </PageHeader>
            <PurchasesNav request={p.id} />
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1fr_340px]">
                <div className="grid gap-5 *:min-w-0">
                    <DataTable
                        rows={p.items}
                        empty={t('No items.')}
                        columns={[
                            { label: 'Item', cell: (i) => i.description },
                            { label: 'Quantity', className: right, cell: (i) => i.quantity },
                            ...(approved || p.status === 'received' ? [{ label: 'Not ordered yet', className: right, cell: (i: PurchaseItem) => p.left[i.id] || '–' }] : []),
                            { label: 'Expected price', className: right, cell: (i) => money(i.unit_price) },
                            { label: 'Amount', className: right, cell: (i) => money(i.quantity * i.unit_price) },
                        ]}
                    />
                    <Offers {...{ purchase: p, quotes, offers, canMail, suppliers, finance }} open={['pending', 'approved', 'ordered'].includes(p.status)} order={finance && approved && left} />
                    {p.orders.length > 0 && (
                        <>
                            <h2 className="text-base font-semibold">{t('Orders')}</h2>
                            <DataTable
                                rows={p.orders}
                                empty=""
                                columns={[
                                    { label: 'Order', cell: (o) => <Link href={`/office/purchases/orders/${o.id}`} className={link}>{o.number}</Link> },
                                    { label: 'Supplier', cell: (o) => o.supplier.name },
                                    { label: 'Expected', cell: (o) => formatDate(o.expected_on) },
                                    { label: 'Total', className: right, cell: (o) => formatMoney(o.total, o.currency) },
                                    { label: 'Status', cell: (o) => <Status value={o.status} /> },
                                ]}
                            />
                        </>
                    )}
                    {p.bills.length > 0 && (
                        <>
                            <h2 className="text-base font-semibold">{t('Bills')}</h2>
                            <DataTable
                                rows={p.bills}
                                empty=""
                                columns={[
                                    { label: 'Bill', cell: (b) => (can.includes('spending.approve') ? <Link href={`/office/bills/${b.id}`} className={link}>{b.number}</Link> : b.number) },
                                    { label: 'Supplier', cell: (b) => b.supplier.name },
                                    { label: 'Total', className: right, cell: (b) => formatMoney(b.total, b.currency) },
                                    { label: 'Status', cell: (b) => <Status value={b.display_status} /> },
                                ]}
                            />
                        </>
                    )}
                    <Panel title={t('History')} icon="Clock">
                        <Decision approvals={p.approvals} steps={p.status === 'pending' ? p.approval_steps : undefined} />
                        <div className="mt-3"><ActivityList items={p.activities} /></div>
                    </Panel>
                </div>
                <div className="grid gap-5">
                    <Panel title={t('Summary')} icon="Info">
                        <Facts
                            rows={[
                                ['Total', money(p.total)],
                                ['Needed by', formatDate(p.needed_by)],
                                ['Suggested supplier', p.supplier?.name],
                                ['Project', p.project?.name],
                                ...(p.received_at ? ([['Closed by', `${p.receiver?.name ?? '–'}, ${formatDateTime(p.received_at)}`]] as [string, string][]) : []),
                            ]}
                        />
                        {p.justification && <p className="mt-4 border-t border-(--o-border) pt-4 whitespace-pre-line text-(--o-muted)">{p.justification}</p>}
                        {(mine || can.includes('spending.approve')) && (
                            <Link href={`/office/approvals/purchase/${p.id}`} className="mt-4 inline-flex items-center gap-1.5 text-(--o-primary-dark) hover:underline">
                                <Icon name="CheckCircle" size={16} /> {t('Approval and signatures')}
                            </Link>
                        )}
                    </Panel>
                    {mine || finance ? (
                        <FilesPanel files={p.attachments} action={`${url}/files`} />
                    ) : (
                        p.attachments.length > 0 && <Panel title={t('Files')} icon="Paperclip"><FileLinks files={p.attachments} /></Panel>
                    )}
                </div>
            </div>
            <Modal open={editing} onClose={() => setEditing(false)} title={t('Edit purchase request')} wide>
                <PurchaseForm suppliers={suppliers} currencies={currencies} projects={projects} current={p} onDone={() => setEditing(false)} />
            </Modal>
        </>
    );
}

/** Prices of the suppliers next to each other. The lowest price of each item stands out. */
function Offers({ purchase: p, quotes, offers, canMail, suppliers, finance, open, order }: { purchase: Props['purchase']; quotes: Quote[]; offers: Props['offers']; canMail: boolean; suppliers: SupplierChoice[]; finance: boolean; open: boolean; order: boolean }) {
    const [editing, setEditing] = useState<Quote | 'new' | null>(null);
    const url = `/office/purchases/${p.id}`;
    const answered = quotes.filter((q) => q.quoted_on);
    const waiting = quotes.filter((q) => !q.quoted_on);
    const money = (n: number) => formatMoney(n, p.currency);
    const lowest = Math.min(...answered.filter((q) => q.complete).map((q) => q.total));

    if (!finance && quotes.length === 0) {
        return null;
    }

    return (
        <Panel
            title={t('Offers of suppliers')}
            icon="Storefront"
            actions={
                finance && open && (
                    <span className="inline-flex flex-wrap gap-1.5">
                        <FormDialog
                            trigger={t('Ask suppliers')}
                            icon="PaperPlaneTilt"
                            small
                            variant="outline"
                            title={t('Ask suppliers for prices')}
                            subtitle={t('Each one gets a letter with the items and quantities, without the prices you expect.')}
                            fields={[
                                { name: 'suppliers', label: 'Suppliers', type: 'people', options: suppliers, required: true },
                                { name: 'answer_by', label: 'Answer by', type: 'date', required: true, min: isoDate(), half: true },
                                ...(canMail
                                    ? ([
                                          { name: 'message', label: 'Message', type: 'textarea', rows: 3, hint: 'Empty: the usual text.' },
                                          { name: 'email', label: 'Send it by email now', type: 'checkbox' },
                                      ] as const)
                                    : []),
                            ]}
                            initial={{ answer_by: isoDate(7), email: canMail }}
                            action={`${url}/ask`}
                            submit={t('Ask')}
                        />
                        <button type="button" className="btn-primary btn-xs" onClick={() => setEditing('new')}>
                            <Icon name="Plus" size={14} /> {t('Enter prices')}
                        </button>
                    </span>
                )
            }
        >
            {offers.need > 0 && (
                <p className={`mb-3 text-sm ${offers.have < offers.need ? 'text-(--o-danger)' : 'text-(--o-muted)'}`}>{t(':have of :need offers. With fewer, the order needs approval again.', { have: offers.have, need: offers.need })}</p>
            )}
            {quotes.length === 0 && <Empty icon="Storefront" message={t('No offers yet. Ask several suppliers and compare.')} />}
            {answered.length > 0 && (
                <div className="overflow-x-auto">
                    <table className="re-table">
                        <thead>
                            <tr>
                                <th>{t('Item')}</th>
                                {answered.map((q) => (
                                    <th key={q.id} className="text-right">{q.supplier.name}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {p.items.map((i) => {
                                const low = Math.min(...answered.map((q) => q.prices[i.id] ?? Infinity));

                                return (
                                    <tr key={i.id}>
                                        <td>{i.quantity} × {i.description}</td>
                                        {answered.map((q) => (
                                            <td key={q.id} className={right}>
                                                {q.prices[i.id] ? <span className={q.prices[i.id] === low && answered.length > 1 ? 'font-semibold text-(--o-primary-dark)' : ''}>{money(q.prices[i.id])}</span> : <span className="text-(--o-muted)">{t('Not offered')}</span>}
                                            </td>
                                        ))}
                                    </tr>
                                );
                            })}
                            <tr>
                                <td className="font-semibold">{t('Total')}</td>
                                {answered.map((q) => (
                                    <td key={q.id} className={right}>
                                        <strong>{money(q.total)}</strong>
                                        {q.complete && q.total === lowest && answered.length > 1 && <span className="block text-xs text-(--o-primary-dark)">{t('Lowest')}</span>}
                                        {!q.complete && <span className="block text-xs text-(--o-muted)">{t('Not all items')}</span>}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <td className="text-(--o-muted)">{t('Terms')}</td>
                                {answered.map((q) => (
                                    <td key={q.id} className="text-right align-top text-xs text-(--o-muted)">
                                        {q.delivery_days !== null && <span className="block">{t('In :days days', { days: q.delivery_days })}</span>}
                                        {q.valid_until && <span className={`block ${q.valid_until < isoDate() ? 'text-(--o-danger)' : ''}`}>{t('Valid until :date', { date: formatDate(q.valid_until) })}</span>}
                                        {q.reference && <span className="block">{q.reference}</span>}
                                        {q.notes && <span className="block whitespace-pre-line">{q.notes}</span>}
                                        <FileLinks files={q.attachments} />
                                    </td>
                                ))}
                            </tr>
                            {finance && open && (
                                <tr>
                                    <td />
                                    {answered.map((q) => (
                                        <td key={q.id} className="text-right">
                                            <span className="inline-flex flex-wrap justify-end gap-1.5">
                                                {order && !q.supplier.blocked_at && (
                                                    <Link href={`/office/purchases/orders/create?request=${p.id}&supplier=${q.supplier_id}`} className="btn-primary btn-xs">
                                                        {t('Order here')}
                                                    </Link>
                                                )}
                                                <button type="button" className="btn-outline btn-xs" title={t('Edit')} aria-label={t('Edit')} onClick={() => setEditing(q)}>
                                                    <Icon name="PencilSimple" size={14} />
                                                </button>
                                                <ActionButton href={`${url}/quotes/${q.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove the prices of this supplier?')} />
                                            </span>
                                        </td>
                                    ))}
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            )}
            {waiting.length > 0 && (
                <ul className="mt-3 divide-y divide-(--o-border)">
                    {waiting.map((q) => (
                        <li key={q.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                            <span>
                                {q.supplier.name}
                                <span className={`block text-xs ${q.answer_by && q.answer_by < isoDate() ? 'text-(--o-danger)' : 'text-(--o-muted)'}`}>{t('Asked. Answer by :date', { date: formatDate(q.answer_by) })}</span>
                            </span>
                            {finance && (
                                <span className="inline-flex gap-1.5">
                                    <a href={`${url}/quotes/${q.id}/pdf`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} /> {t('Letter')}</a>
                                    {open && (
                                        <>
                                            <button type="button" className="btn-outline btn-xs" onClick={() => setEditing(q)}>{t('Enter prices')}</button>
                                            <ActionButton href={`${url}/quotes/${q.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove this supplier from the list?')} />
                                        </>
                                    )}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <Modal open={!!editing} onClose={() => setEditing(null)} title={t('Prices of a supplier')} wide>
                <QuoteForm purchase={p} suppliers={suppliers.filter((s) => !answered.some((q) => q.supplier_id === s.id))} quote={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />
            </Modal>
        </Panel>
    );
}
