import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts, right } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { PurchasesNav, ReceiveForm, link } from '@/components/office/purchases';
import type { OrderLine } from '@/components/office/purchases';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import { ActionButton, DataTable, DecideButtons, Decision, FileLinks, Modal, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Attachment, OfficeActivity, Option, Person } from '@/types/office';

type Receipt = {
    id: number; number: string; received_on: string; delivery_note: string | null; notes: string | null; user_id: number; user: Person; cancelled_at: string | null; canceller: Person | null; attachments: Attachment[]; signatures: SignatureData[];
    items: { id: number; accepted: number; rejected: number; reason: string | null; line: { description: string } }[];
};
type Props = {
    order: {
        id: number; number: string; revision: number; supplier: Option & { email: string | null; phone: string | null; contact_person: string | null; payment_days: number | null; blocked_at: string | null }; request: { id: number; number: string; title: string } | null; project: Option | null; department: Option | null; user: Person;
        currency: string; subtotal: number; discount: number; tax: number; tax_basis_points: number; total: number; status: string; expected_on: string | null; deliver_to: string | null; terms: string | null; notes: string | null; reason: string | null; ended_reason: string | null; sent_at: string | null; completed_on: string | null; late: boolean;
        items: OrderLine[]; attachments: Attachment[]; approvals: Approval[]; approval_steps: ApprovalStep[]; activities: OfficeActivity[]; signatures: SignatureData[]; receipts: Receipt[];
        bills: { id: number; number: string; supplier_reference: string | null; currency: string; total: number; display_status: string }[];
    };
    concerns: string[];
    canReceive: boolean;
    canMail: boolean;
};

const steps = ['draft', 'approved', 'sent', 'received'];
const reached: Record<string, number> = { draft: 0, pending: 0, rejected: 0, approved: 1, sent: 2, partly_received: 2, received: 3, closed: 3 };

export default function OrderPage({ order: o, concerns, canReceive, canMail }: Props) {
    const { user, can } = usePage().props.auth;
    const [receiving, setReceiving] = useState(false);
    const finance = can.includes('finance.manage');
    const url = `/office/purchases/orders/${o.id}`;
    const money = (n: number) => formatMoney(n, o.currency);
    const coming = ['sent', 'partly_received'].includes(o.status);
    const came = ['partly_received', 'received', 'closed'].includes(o.status);
    const toBill = o.items.some((i) => (came ? i.accepted : i.quantity) > i.billed);
    const reason: FieldDef[] = [{ name: 'reason', label: 'Why?', type: 'textarea', rows: 2, required: true }];
    const mailFields: FieldDef[] = [
        { name: 'to', label: 'Email of the supplier', type: 'email' },
        { name: 'message', label: 'Message', type: 'textarea', rows: 3, hint: 'Empty: the usual text.' },
    ];

    return (
        <>
            <PageHeader title={`${o.number}${o.revision ? `, ${t('revision :no', { no: o.revision })}` : ''}`} subtitle={[o.supplier.name, o.request?.title].filter(Boolean).join(' · ')} icon="ClipboardText" back="/office/purchases/orders" badge={<Status value={o.status} />}>
                <a href={`${url}/pdf`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} /> PDF</a>
                {o.status === 'pending' && <DecideButtons item={`order:${o.id}`} href={`${url}/decide`} />}
                {finance && (
                    <>
                        {['draft', 'rejected'].includes(o.status) && (
                            <>
                                <Link href={`${url}/edit`} className="btn-outline btn-xs"><Icon name="PencilSimple" size={14} /> {t('Edit')}</Link>
                                {o.status === 'draft' && o.revision === 0 && <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this draft?')} />}
                                <ActionButton href={`${url}/submit`} icon="PaperPlaneTilt" variant="primary">{concerns.length ? t('Send for approval') : t('Confirm order')}</ActionButton>
                            </>
                        )}
                        {o.status === 'pending' && <ActionButton href={`${url}/withdraw`} icon="ArrowUUpLeft">{t('Take back')}</ActionButton>}
                        {o.status === 'approved' && (
                            <FormDialog
                                trigger={t('Sign and send')}
                                icon="PenNib"
                                small
                                wide
                                title={t('Sign and send the order')}
                                subtitle={t('From then on the company is bound to it, and goods can be received.')}
                                fields={[{ name: 'signature', label: 'Your signature', type: 'signature', required: true }, ...(canMail ? ([{ name: 'email', label: 'Send it by email now', type: 'checkbox' }, ...mailFields] as FieldDef[]) : [])]}
                                initial={{ to: o.supplier.email ?? '', email: canMail && !!o.supplier.email }}
                                action={`${url}/issue`}
                                submit={t('Sign and send')}
                            />
                        )}
                        {canMail && o.sent_at && <FormDialog trigger={t('Email')} icon="EnvelopeSimple" small variant="outline" title={t('Email the order')} fields={mailFields.map((f) => (f.name === 'to' ? { ...f, required: true } : f))} initial={{ to: o.supplier.email ?? '' }} action={`${url}/email`} submit={t('Send')} />}
                        {['approved', 'sent'].includes(o.status) && o.receipts.length === 0 && <ActionButton href={`${url}/revise`} icon="PencilSimple" confirm={t('Take the order back to change it? It has to be confirmed and signed again.')}>{t('Change')}</ActionButton>}
                        {o.status === 'partly_received' && <FormDialog trigger={t('Close')} icon="Archive" small variant="outline" title={t('Close the order')} subtitle={t('For when the rest will not come. Only what was accepted counts.')} fields={reason} action={`${url}/close`} submit={t('Close order')} />}
                        {['draft', 'pending', 'rejected', 'approved', 'sent'].includes(o.status) && <FormDialog trigger={t('Cancel')} icon="XCircle" small variant="outline" title={t('Cancel the order')} fields={reason} action={`${url}/cancel`} submit={t('Cancel order')} />}
                        {o.sent_at && o.status !== 'cancelled' && toBill && (
                            <Link href={`/office/bills/create?order=${o.id}`} className="btn-outline btn-xs"><Icon name="Receipt" size={14} /> {t('Enter bill')}</Link>
                        )}
                        {['received', 'closed', 'cancelled'].includes(o.status) && <Link href={`/office/purchases/orders/create?copy=${o.id}`} className="btn-outline btn-xs"><Icon name="Copy" size={14} /> {t('Order again')}</Link>}
                    </>
                )}
                {coming && canReceive && (
                    <button type="button" className="btn-primary btn-xs" onClick={() => setReceiving(true)}>
                        <Icon name="Package" size={14} /> {t('Receive goods')}
                    </button>
                )}
            </PageHeader>
            <PurchasesNav />
            {o.status !== 'cancelled' && (
                <ol className="mb-5 grid grid-cols-4 gap-2">
                    {steps.map((s, i) => (
                        <li key={s} aria-current={reached[o.status] === i ? 'step' : undefined} className={`border-t-4 pt-2 text-xs sm:text-sm ${i <= reached[o.status] ? 'border-(--o-primary) font-medium' : 'border-(--o-border) text-(--o-muted)'}`}>
                            {t(['Written', 'Approved', 'Sent', 'Received'][i])}
                        </li>
                    ))}
                </ol>
            )}
            {o.late && <Note icon="Warning">{t('This delivery is late. It was expected on :date.', { date: formatDate(o.expected_on) })}</Note>}
            {o.ended_reason && <Note icon="Info">{o.ended_reason}</Note>}
            {['draft', 'pending', 'rejected'].includes(o.status) && (
                <Note icon={concerns.length ? 'WarningCircle' : 'CheckCircle'}>
                    {concerns.length === 0 ? (
                        t('Within the approved request. It needs no second approval.')
                    ) : (
                        <>
                            <strong className="block font-medium">{t('Why it needs approval')}</strong>
                            {concerns.map((c) => <span key={c} className="block">{c}</span>)}
                        </>
                    )}
                </Note>
            )}
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1fr_340px]">
                <div className="grid gap-5 *:min-w-0">
                    <DataTable
                        rows={o.items}
                        empty={t('No items.')}
                        columns={[
                            {
                                label: 'Item',
                                cell: (i) => (
                                    <>
                                        {i.description}
                                        {i.stock_item && <span className="block text-xs text-(--o-muted)">{t('Goes to stock: :item', { item: i.stock_item.name })}</span>}
                                    </>
                                ),
                            },
                            { label: 'Ordered', className: right, cell: (i) => i.quantity },
                            ...(o.sent_at
                                ? [
                                      {
                                          label: 'Accepted',
                                          className: right,
                                          cell: (i: OrderLine) => (
                                              <>
                                                  {i.accepted}
                                                  {i.rejected > 0 && <span className="block text-xs text-(--o-danger)">{t(':count rejected', { count: i.rejected })}</span>}
                                              </>
                                          ),
                                      },
                                      { label: 'Billed', className: right, cell: (i: OrderLine) => i.billed },
                                  ]
                                : []),
                            { label: 'Unit price', className: right, cell: (i) => money(i.unit_price) },
                            { label: 'Amount', className: right, cell: (i) => money(i.quantity * i.unit_price) },
                        ]}
                    />
                    {(o.receipts.length > 0 || coming) && (
                        <Panel title={t('Deliveries')} icon="Truck">
                            {o.receipts.length === 0 && <p className="text-(--o-muted)">{t('Nothing came yet.')}</p>}
                            <ul className="divide-y divide-(--o-border)">
                                {o.receipts.map((r) => (
                                    <li key={r.id} className={`py-3 ${r.cancelled_at ? 'opacity-60' : ''}`}>
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <span>
                                                <strong className="font-medium">{r.number}</strong>
                                                <span className="block text-xs text-(--o-muted)">{[formatDate(r.received_on), r.user.name, r.delivery_note].filter(Boolean).join(' · ')}</span>
                                                {r.cancelled_at && <span className="block text-xs text-(--o-danger)">{t('Undone by :who', { who: r.canceller?.name ?? '–' })}</span>}
                                            </span>
                                            <span className="inline-flex gap-1.5">
                                                <a href={`/office/purchases/receipts/${r.id}/pdf`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} /> PDF</a>
                                                {!r.cancelled_at && o.status !== 'closed' && (finance || r.user_id === user.id) && (
                                                    <ActionButton href={`/office/purchases/receipts/${r.id}/undo`} icon="ArrowUUpLeft" confirm={t('Undo this delivery? It stays in the list but no longer counts, also in the stock.')}>{t('Undo')}</ActionButton>
                                                )}
                                            </span>
                                        </div>
                                        <ul className="mt-1.5 text-sm">
                                            {r.items.map((i) => (
                                                <li key={i.id}>
                                                    {i.accepted} × {i.line.description}
                                                    {i.rejected > 0 && <span className="text-(--o-danger)"> · {t(':count rejected: :why', { count: i.rejected, why: i.reason ?? '' })}</span>}
                                                </li>
                                            ))}
                                        </ul>
                                        {r.notes && <p className="mt-1 whitespace-pre-line text-(--o-muted)">{r.notes}</p>}
                                        <FileLinks files={r.attachments} />
                                        {r.signatures[0] && <div className="mt-2 max-w-64"><SignatureView signature={r.signatures[0]} /></div>}
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                    {o.bills.length > 0 && (
                        <DataTable
                            rows={o.bills}
                            empty=""
                            columns={[
                                { label: 'Bill', cell: (b) => <Link href={`/office/bills/${b.id}`} className={link}>{b.number}</Link> },
                                { label: 'Their number', cell: (b) => b.supplier_reference ?? '–' },
                                { label: 'Total', className: right, cell: (b) => formatMoney(b.total, b.currency) },
                                { label: 'Status', cell: (b) => <Status value={b.display_status} /> },
                            ]}
                        />
                    )}
                    <Panel title={t('History')} icon="Clock">
                        <Decision approvals={o.approvals} steps={o.status === 'pending' ? o.approval_steps : undefined} />
                        <div className="mt-3"><ActivityList items={o.activities} /></div>
                    </Panel>
                </div>
                <div className="grid gap-5">
                    <Panel title={t('Summary')} icon="Info">
                        <Facts
                            rows={[
                                ['Request', o.request && <Link href={`/office/purchases/${o.request.id}`} className={link}>{o.request.number}</Link>],
                                ['Expected', formatDate(o.expected_on)],
                                ...(o.completed_on ? ([['Complete on', formatDate(o.completed_on)]] as [string, string][]) : []),
                                ['Written by', o.user.name],
                                ['Project', o.project?.name],
                                ['Department', o.department?.name],
                                ['Subtotal', money(o.subtotal)],
                                ...(o.discount ? ([['Discount', `-${money(o.discount)}`]] as [string, string][]) : []),
                                ['VAT', money(o.tax)],
                                ['Total', money(o.total)],
                            ]}
                        />
                        {o.reason && <p className="mt-4 border-t border-(--o-border) pt-4"><span className="block text-xs text-(--o-muted)">{t('Why this supplier')}</span>{o.reason}</p>}
                        {o.notes && <p className="mt-4 border-t border-(--o-border) pt-4 whitespace-pre-line text-(--o-muted)">{o.notes}</p>}
                    </Panel>
                    <Panel title={o.supplier.name} icon="Storefront">
                        <Facts
                            rows={[
                                ['Contact person', o.supplier.contact_person],
                                ['Phone', o.supplier.phone],
                                ['Email', o.supplier.email],
                                ['Payment', o.supplier.payment_days !== null ? t(':days days after the invoice', { days: o.supplier.payment_days }) : null],
                                ['Deliver to', o.deliver_to],
                            ]}
                        />
                    </Panel>
                    {o.signatures.length > 0 && o.sent_at && (
                        <Panel title={t('Signed by')} icon="PenNib">
                            <SignatureView signature={o.signatures[o.signatures.length - 1]} />
                        </Panel>
                    )}
                    {finance ? <FilesPanel files={o.attachments} action={`${url}/files`} /> : o.attachments.length > 0 && <Panel title={t('Files')} icon="Paperclip"><FileLinks files={o.attachments} /></Panel>}
                </div>
            </div>
            <Modal open={receiving} onClose={() => setReceiving(false)} title={t('Receive goods')} subtitle={t('Count what came. What is broken or wrong is rejected and stays expected.')} wide>
                <ReceiveForm url={`${url}/receive`} lines={o.items} onDone={() => setReceiving(false)} />
            </Modal>
        </>
    );
}

function Note({ icon, children }: { icon: 'Warning' | 'Info' | 'WarningCircle' | 'CheckCircle'; children: ReactNode }) {
    return (
        <div className="mb-5 flex gap-2 rounded-2xl border border-(--o-border) bg-white px-4 py-3">
            <Icon name={icon} size={18} className="mt-0.5 shrink-0 text-(--o-primary)" />
            <div className="min-w-0">{children}</div>
        </div>
    );
}
