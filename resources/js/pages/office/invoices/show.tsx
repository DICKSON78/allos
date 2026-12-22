import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { accountFields, paymentFields } from '@/components/office/finance';
import type { AccountChoice } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Panel,
    Status,
} from '@/components/office/ui';
import {
    currencyDecimals,
    formatDate,
    formatMoney,
    isoDate,
} from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';
import type { InvoiceSummary } from './index';

type Entry = { account: Person } | null;

type Props = {
    accounts: AccountChoice[];
    invoice: InvoiceSummary & {
        client: Option & { email: string | null };
        status: string;
        subtotal: number;
        tax: number;
        discount: number;
        discount_basis_points: number;
        quotation: { id: number; number: string } | null;
        tax_basis_points: number;
        notes: string | null;
        project: Option | null;
        items: {
            id: number;
            description: string;
            quantity: number;
            unit_price: number;
        }[];
        recurring: { id: number; title: string } | null;
        credit_notes: { id: number; number: string; issued_on: string; total: number; reason: string; refund: number; refunded_on: string | null; cancelled_at: string | null; creator: Person | null; entry: Entry }[];
        payments: {
            id: number;
            amount: number;
            withheld: number;
            entry: Entry;
            paid_on: string;
            method: string;
            reference: string | null;
            recorder: Person | null;
        }[];
    };
};

export default function InvoicePage({ invoice, accounts }: Props) {
    const url = `/office/invoices/${invoice.id}`;
    const money = (n: number) => formatMoney(n, invoice.currency);
    const credited = invoice.credit_notes.filter((n) => !n.cancelled_at).reduce((n, c) => n + c.total, 0);
    const plain = (n: number) => String(n / 10 ** currencyDecimals(invoice.currency));
    const right = 'text-right tabular-nums whitespace-nowrap';

    return (
        <>
            <PageHeader
                title={invoice.number}
                subtitle={invoice.client.name}
                icon="Invoice"
                back="/office/invoices"
                badge={<Status value={invoice.display_status} />}
            >
                <a href={`${url}/pdf`} className="btn-outline btn-xs">
                    <Icon name="DownloadSimple" size={14} /> PDF
                </a>
                {invoice.status !== 'cancelled' && (
                    <FormDialog
                        trigger={t('Email to client')}
                        icon="EnvelopeSimple"
                        small
                        variant={
                            invoice.status === 'draft' ? 'primary' : 'outline'
                        }
                        title={t('Email invoice')}
                        subtitle={
                            invoice.status === 'draft'
                                ? t(
                                      'The PDF is attached. The invoice is then marked as sent and can no longer be edited.',
                                  )
                                : t('The PDF is attached.')
                        }
                        fields={[
                            {
                                name: 'to',
                                label: 'To',
                                type: 'email',
                                required: true,
                            },
                            {
                                name: 'message',
                                label: 'Message',
                                type: 'textarea',
                                hint: 'Leave empty for a standard message.',
                            },
                        ]}
                        initial={{ to: invoice.client.email ?? '' }}
                        action={`${url}/email`}
                        submit="Send"
                    />
                )}
                {invoice.status === 'draft' && (
                    <>
                        <ActionButton
                            href={url}
                            method="delete"
                            icon="Trash"
                            title={t('Delete')}
                            confirm={t('Delete this draft?')}
                        />
                        <Link
                            href={`${url}/edit`}
                            className="btn-outline btn-xs"
                        >
                            <Icon name="PencilSimple" size={14} /> {t('Edit')}
                        </Link>
                        <ActionButton
                            href={`${url}/status`}
                            data={{ status: 'sent' }}
                            icon="PaperPlaneTilt"
                            confirm={t(
                                'Mark this invoice as sent? It can no longer be edited. Send the PDF to the client yourself.',
                            )}
                        >
                            {t('Mark as sent')}
                        </ActionButton>
                    </>
                )}
                {invoice.status !== 'cancelled' &&
                    credited === 0 &&
                    invoice.payments.length === 0 && (
                        <ActionButton
                            href={`${url}/status`}
                            data={{ status: 'cancelled' }}
                            icon="XCircle"
                            confirm={t('Cancel this invoice?')}
                        >
                            {t('Cancel invoice')}
                        </ActionButton>
                    )}
                {invoice.status === 'sent' && credited < invoice.total && (
                    <FormDialog
                        trigger={t('Credit note')}
                        icon="ArrowUUpLeft"
                        small
                        variant="outline"
                        title={t('Make a credit note')}
                        subtitle={t('Takes off a part of this invoice, or all of it. A sent invoice itself never changes.')}
                        fields={[
                            { name: 'amount', label: 'Amount, tax included', required: true, half: true },
                            { name: 'issued_on', label: 'Date', type: 'date', required: true, half: true, max: isoDate() },
                            { name: 'reason', label: 'Reason', required: true },
                        ]}
                        initial={{ amount: plain(invoice.total - credited), issued_on: isoDate() }}
                        action={`${url}/credit-notes`}
                    />
                )}
                {invoice.status === 'sent' && invoice.balance > 0 && (
                    <FormDialog
                        trigger={t('Record payment')}
                        icon="Money"
                        small
                        title={t('Record payment')}
                        subtitle={t('Balance due: :amount', {
                            amount: money(invoice.balance),
                        })}
                        fields={paymentFields(accounts, invoice.currency, 'The part the client keeps and pays to the tax office for you.')}
                        initial={{
                            amount: String(
                                invoice.balance /
                                    10 ** currencyDecimals(invoice.currency),
                            ),
                            paid_on: isoDate(),
                        }}
                        action={`${url}/payments`}
                    />
                )}
            </PageHeader>
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_320px]">
                <div className="grid min-w-0 gap-5">
                    <DataTable
                        rows={invoice.items}
                        empty={t('No items.')}
                        columns={[
                            {
                                label: 'Description',
                                cell: (i) => i.description,
                            },
                            {
                                label: 'Quantity',
                                className: right,
                                cell: (i) => i.quantity,
                            },
                            {
                                label: 'Unit price',
                                className: right,
                                cell: (i) => money(i.unit_price),
                            },
                            {
                                label: 'Amount',
                                className: right,
                                cell: (i) => money(i.quantity * i.unit_price),
                            },
                        ]}
                    />
                    <h2 className="text-base font-semibold">{t('Payments')}</h2>
                    <DataTable
                        rows={invoice.payments}
                        empty={t('No payments recorded.')}
                        icon="Money"
                        columns={[
                            {
                                label: 'Date',
                                cell: (p) => formatDate(p.paid_on),
                            },
                            {
                                label: 'Paid into',
                                cell: (p) => (
                                    <>
                                        {p.entry?.account.name ?? label(p.method)}
                                        {p.entry && <span className="block text-xs text-(--o-muted)">{label(p.method)}</span>}
                                    </>
                                ),
                            },
                            {
                                label: 'Reference',
                                cell: (p) => p.reference ?? '–',
                            },
                            {
                                label: 'Recorded by',
                                cell: (p) => p.recorder?.name ?? '–',
                            },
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
                            {
                                label: 'Actions',
                                className: 'text-right',
                                cell: (p) => (
                                    <span className="inline-flex gap-1.5">
                                    <a href={`${url}/payments/${p.id}/receipt`} className="btn-outline btn-xs">
                                        <Icon name="DownloadSimple" size={14} /> {t('Receipt')}
                                    </a>
                                    <ActionButton
                                        href={`${url}/payments/${p.id}`}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Delete')}
                                        confirm={t(
                                            'Remove this payment of :amount? The balance goes up again.',
                                            { amount: money(p.amount) },
                                        )}
                                    />
                                    </span>
                                ),
                            },
                        ]}
                    />
                    {invoice.credit_notes.length > 0 && (
                        <>
                            <h2 className="text-base font-semibold">{t('Credit notes')}</h2>
                            <DataTable
                                rows={invoice.credit_notes}
                                empty=""
                                columns={[
                                    {
                                        label: 'Number',
                                        cell: (n) => (
                                            <>
                                                <span className="font-medium">{n.number}</span>
                                                {n.cancelled_at && <Status value="cancelled" />}
                                                <span className="block text-xs text-(--o-muted)">{n.reason}</span>
                                            </>
                                        ),
                                    },
                                    { label: 'Date', cell: (n) => formatDate(n.issued_on) },
                                    { label: 'Amount', className: right, cell: (n) => money(n.total) },
                                    { label: 'Refunded', cell: (n) => (n.refund ? `${money(n.refund)}, ${formatDate(n.refunded_on)}${n.entry ? `, ${n.entry.account.name}` : ''}` : '–') },
                                    {
                                        label: 'Actions',
                                        className: 'text-right',
                                        cell: (n) => (
                                            <span className="inline-flex gap-1.5">
                                                <a href={`/office/credit-notes/${n.id}/pdf`} className="btn-outline btn-xs">
                                                    <Icon name="DownloadSimple" size={14} /> PDF
                                                </a>
                                                {!n.cancelled_at && !n.refund && invoice.balance < 0 && (
                                                    <FormDialog
                                                        trigger={t('Refund')}
                                                        icon="Money"
                                                        small
                                                        title={t('Give money back')}
                                                        subtitle={t('The client has paid :amount too much.', { amount: money(-invoice.balance) })}
                                                        fields={[
                                                            { name: 'amount', label: 'Amount', required: true, half: true },
                                                            { name: 'refunded_on', label: 'Date', type: 'date', required: true, half: true, max: isoDate() },
                                                            ...accountFields(accounts, invoice.currency),
                                                            { name: 'reference', label: 'Reference' },
                                                        ]}
                                                        initial={{ amount: plain(Math.min(n.total, -invoice.balance)), refunded_on: isoDate() }}
                                                        action={`/office/credit-notes/${n.id}/refund`}
                                                    />
                                                )}
                                                {n.refund > 0 && <ActionButton href={`/office/credit-notes/${n.id}/refund`} method="delete" icon="ArrowUUpLeft" title={t('Take the refund back')} confirm={t('Remove this refund?')} />}
                                                {!n.cancelled_at && !n.refund && <ActionButton href={`/office/credit-notes/${n.id}/cancel`} icon="XCircle" title={t('Cancel credit note')} confirm={t('Cancel this credit note? The client owes the amount again.')} />}
                                            </span>
                                        ),
                                    },
                                ]}
                            />
                        </>
                    )}
                </div>
                <Panel title={t('Summary')} icon="Info">
                    <dl className="space-y-3">
                        {[
                            ['Issued', formatDate(invoice.issued_on)],
                            ['Due', formatDate(invoice.due_on)],
                            ['Project', invoice.project?.name ?? '–'],
                            ...(invoice.quotation
                                ? [['Quotation', invoice.quotation.number]]
                                : []),
                            ...(invoice.recurring ? [['Plan', invoice.recurring.title]] : []),
                            ['Subtotal', money(invoice.subtotal)],
                            ...(invoice.discount
                                ? [
                                      [
                                          `${t('Discount')} (${invoice.discount_basis_points / 100}%)`,
                                          `-${money(invoice.discount)}`,
                                      ],
                                  ]
                                : []),
                            [
                                `${t('Tax')} (${invoice.tax_basis_points / 100}%)`,
                                money(invoice.tax),
                            ],
                            ['Total', money(invoice.total)],
                            ...(credited ? [['Credit notes', `-${money(credited)}`]] : []),
                            ['Paid', money(invoice.paid)],
                            ['Balance', money(invoice.balance)],
                        ].map(([k, v]) => (
                            <div key={k} className="flex justify-between gap-4">
                                <dt className="text-(--o-muted)">{t(k)}</dt>
                                <dd className="text-right font-medium tabular-nums">
                                    {v}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {invoice.notes && (
                        <p className="mt-5 border-t border-(--o-border) pt-4 whitespace-pre-line text-(--o-muted)">
                            {invoice.notes}
                        </p>
                    )}
                </Panel>
            </div>
        </>
    );
}
