import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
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

type Props = {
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
        payments: {
            id: number;
            amount: number;
            paid_on: string;
            method: string;
            reference: string | null;
            recorder: Person | null;
        }[];
    };
};

export default function InvoicePage({ invoice }: Props) {
    const url = `/office/invoices/${invoice.id}`;
    const money = (n: number) => formatMoney(n, invoice.currency);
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
                {invoice.status === 'sent' && invoice.balance > 0 && (
                    <FormDialog
                        trigger={t('Record payment')}
                        icon="Money"
                        small
                        title={t('Record payment')}
                        subtitle={t('Balance due: :amount', {
                            amount: money(invoice.balance),
                        })}
                        fields={[
                            {
                                name: 'amount',
                                label: 'Amount',
                                required: true,
                                half: true,
                            },
                            {
                                name: 'paid_on',
                                label: 'Date',
                                type: 'date',
                                required: true,
                                half: true,
                            },
                            {
                                name: 'method',
                                label: 'Method',
                                type: 'select',
                                half: true,
                                options: [
                                    'bank',
                                    'mobile_money',
                                    'cash',
                                    'card',
                                    'cheque',
                                ].map((m) => ({ id: m, name: label(m) })),
                            },
                            {
                                name: 'reference',
                                label: 'Reference',
                                half: true,
                            },
                        ]}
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
                            { label: 'Method', cell: (p) => label(p.method) },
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
                                cell: (p) => money(p.amount),
                            },
                            {
                                label: 'Actions',
                                className: 'text-right',
                                cell: (p) => (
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
                                ),
                            },
                        ]}
                    />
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
