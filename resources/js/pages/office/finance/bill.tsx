import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts, named, paymentFields, right } from '@/components/office/finance';
import type { AccountChoice } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { ActionButton, DataTable, DecideButtons, Decision, FileLinks, PageHeader, Panel, Status } from '@/components/office/ui';
import { currencyDecimals, formatDate, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Attachment, OfficeActivity, Option, Person } from '@/types/office';
import type { BillSummary } from './bills';

type Props = {
    bill: BillSummary & {
        status: string;
        user_id: number;
        user: Person;
        supplier: Person & { payment_details: string | null; tax_id: string | null };
        department: Option | null;
        differences: string[];
        order: { id: number; number: string; total: number; currency: string } | null;
        purchase: { id: number; number: string; title: string; total: number; currency: string; status: string } | null;
        subtotal: number;
        discount: number;
        tax: number;
        notes: string | null;
        items: { id: number; description: string; quantity: number; unit_price: number }[];
        attachments: Attachment[];
        approvals: Approval[];
        approval_steps: ApprovalStep[];
        activities: OfficeActivity[];
        payments: { id: number; amount: number; withheld: number; paid_on: string; method: string; reference: string | null; recorder: Person | null; entry: { account: Person } | null }[];
    };
    accounts: AccountChoice[];
    repeats: string[];
};

export default function BillPage({ bill: b, accounts, repeats }: Props) {
    const { user, can } = usePage().props.auth;
    const manage = can.includes('finance.manage');
    const url = `/office/bills/${b.id}`;
    const money = (n: number) => formatMoney(n, b.currency);
    const open = ['pending', 'rejected'].includes(b.status);

    return (
        <>
            <PageHeader title={b.number} subtitle={[b.supplier.name, b.supplier_reference].filter(Boolean).join(', ')} icon="Receipt" back="/office/bills" badge={<Status value={b.display_status} />}>
                {b.status === 'pending' && b.user_id !== user.id && can.includes('spending.approve') && <DecideButtons item={`bill:${b.id}`} href={`${url}/decide`} />}
                {manage && (
                    <>
                        {open && (
                            <>
                                <Link href={`${url}/edit`} className="btn-outline btn-xs">
                                    <Icon name="PencilSimple" size={14} /> {t('Edit')}
                                </Link>
                                <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this bill and its files?')} />
                            </>
                        )}
                        <Link href={`/office/bills/create?copy=${b.id}`} className="btn-outline btn-xs">
                            <Icon name="Copy" size={14} /> {t('Copy')}
                        </Link>
                        {b.status === 'approved' && b.payments.length === 0 && (
                            <ActionButton href={`${url}/cancel`} icon="XCircle" confirm={t('Cancel this bill? It no longer counts, but its number stays.')}>
                                {t('Cancel bill')}
                            </ActionButton>
                        )}
                        {b.status === 'approved' && b.balance > 0 && (
                            <FormDialog
                                trigger={t('Record payment')}
                                icon="Money"
                                small
                                title={t('Record payment')}
                                subtitle={t('Still to pay: :amount', { amount: money(b.balance) })}
                                fields={paymentFields(accounts, b.currency, 'The part you keep and pay to the tax office. The supplier gets the rest.')}
                                initial={{ amount: String(b.balance / 10 ** currencyDecimals(b.currency)), paid_on: isoDate() }}
                                action={`${url}/payments`}
                            />
                        )}
                    </>
                )}
            </PageHeader>
            {b.status === 'pending' && b.user_id === user.id && (
                <p className="mb-5 flex items-center gap-2 rounded-2xl border border-(--o-border) bg-white px-4 py-3">
                    <Icon name="Hourglass" size={18} className="shrink-0 text-(--o-primary)" />
                    {t('Waiting for approval by somebody else.')}
                </p>
            )}
            {b.differences.length > 0 && (
                <div className="mb-5 flex gap-2 rounded-2xl border border-(--o-border) bg-white px-4 py-3">
                    <Icon name="WarningCircle" size={18} className="mt-0.5 shrink-0 text-(--o-primary)" />
                    <div className="min-w-0">
                        <strong className="block font-medium">{t('Different from the order and what came')}</strong>
                        {b.differences.map((d) => (
                            <span key={d} className="block">{d}</span>
                        ))}
                    </div>
                </div>
            )}
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1fr_340px]">
                <div className="grid gap-5">
                    <DataTable
                        rows={b.items}
                        empty={t('No items.')}
                        columns={[
                            { label: 'Description', cell: (i) => i.description },
                            { label: 'Quantity', className: right, cell: (i) => i.quantity },
                            { label: 'Unit price', className: right, cell: (i) => money(i.unit_price) },
                            { label: 'Amount', className: right, cell: (i) => money(i.quantity * i.unit_price) },
                        ]}
                    />
                    <h2 className="text-base font-semibold">{t('Payments')}</h2>
                    <DataTable
                        rows={b.payments}
                        empty={t('No payments recorded.')}
                        icon="Money"
                        columns={[
                            { label: 'Date', cell: (p) => formatDate(p.paid_on) },
                            {
                                label: 'Paid from',
                                cell: (p) => (
                                    <>
                                        {p.entry?.account.name ?? label(p.method)}
                                        <span className="block text-xs text-(--o-muted)">{[p.entry && label(p.method), p.reference].filter(Boolean).join(' · ')}</span>
                                    </>
                                ),
                            },
                            { label: 'Recorded by', cell: (p) => p.recorder?.name ?? '–' },
                            {
                                label: 'Amount',
                                className: right,
                                cell: (p) => (
                                    <>
                                        {money(p.amount)}
                                        {p.withheld > 0 && <span className="block text-xs text-(--o-muted)">{t('of which tax :amount', { amount: money(p.withheld) })}</span>}
                                    </>
                                ),
                            },
                            { label: 'Actions', className: 'text-right', cell: (p) => manage && <ActionButton href={`${url}/payments/${p.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove this payment of :amount? The money goes back to the account.', { amount: money(p.amount) })} /> },
                        ]}
                    />
                    <Panel title={t('History')} icon="Clock">
                        <Decision approvals={b.approvals.filter((a) => a.comment)} steps={b.status === 'pending' ? b.approval_steps : undefined} />
                        <ActivityList items={b.activities} />
                    </Panel>
                </div>
                <div className="grid gap-5">
                    <Panel title={t('Summary')} icon="Info">
                        <Facts
                            rows={[
                                ['Date', formatDate(b.issued_on)],
                                ['Due', formatDate(b.due_on)],
                                ['Category', label(b.category)],
                                ['Project', b.project?.name],
                                ['Department', b.department?.name],
                                ['Purchase', b.purchase && <Link href={`/office/purchases/${b.purchase.id}`} className="text-(--o-primary-dark) hover:underline">{b.purchase.number}, {b.purchase.title}</Link>],
                                ['Order', b.order && <Link href={`/office/purchases/orders/${b.order.id}`} className="text-(--o-primary-dark) hover:underline">{b.order.number}, {formatMoney(b.order.total, b.order.currency)}</Link>],
                                ['Entered by', b.user.name],
                                ['Subtotal', money(b.subtotal)],
                                ...(b.discount ? ([['Discount', `-${money(b.discount)}`]] as [string, string][]) : []),
                                ['VAT', money(b.tax)],
                                ['Total', money(b.total)],
                                ['Paid', money(b.paid)],
                                ['Balance', money(b.balance)],
                            ]}
                        />
                        {b.notes && <p className="mt-4 border-t border-(--o-border) pt-4 whitespace-pre-line text-(--o-muted)">{b.notes}</p>}
                    </Panel>
                    {b.supplier.payment_details && (
                        <Panel title={t('How to pay')} icon="Bank">
                            <p className="whitespace-pre-line">{b.supplier.payment_details}</p>
                        </Panel>
                    )}
                    {(b.repeats || (manage && ['pending', 'approved'].includes(b.status))) && (
                        <Panel
                            title={t('Repeats')}
                            icon="ArrowClockwise"
                            actions={
                                manage && (
                                    <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Change')} title={t('Comes back')} fields={[{ name: 'repeats', label: 'How often', type: 'select', options: named(repeats), none: 'Not at all' }]} initial={{ repeats: b.repeats }} action={`${url}/repeat`} />
                                )
                            }
                        >
                            <p className="text-(--o-muted)">{b.repeats ? t(':often. The next bill is entered on :date.', { often: label(b.repeats), date: formatDate(b.next_on) }) : t('This bill does not come back by itself.')}</p>
                        </Panel>
                    )}
                    {manage ? (
                        <FilesPanel files={b.attachments} action={`${url}/files`} />
                    ) : (
                        b.attachments.length > 0 && (
                            <Panel title={t('Files')} icon="Paperclip">
                                <FileLinks files={b.attachments} />
                            </Panel>
                        )
                    )}
                </div>
            </div>
        </>
    );
}
