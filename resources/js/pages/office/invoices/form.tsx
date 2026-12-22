import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormFields } from '@/components/office/form';
import {
    LineItems,
    Totals,
    emptyLine,
    toLine,
} from '@/components/office/line-items';
import type { LineItem, Price } from '@/components/office/line-items';
import { PageHeader } from '@/components/office/ui';
import { isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Props = {
    invoice: {
        id: number;
        number: string;
        client_id: number;
        project_id: number | null;
        issued_on: string;
        due_on: string;
        currency: string;
        tax_basis_points: number;
        discount_basis_points: number;
        notes: string | null;
        items: { description: string; quantity: number; unit_price: number }[];
    } | null;
    clients: Option[];
    projects: (Option & { client_id: number | null })[];
    currencies: string[];
    prices: Price[];
};

export default function InvoiceForm({
    invoice,
    clients,
    projects,
    currencies,
    prices,
}: Props) {
    const form = useForm<{
        client_id: string;
        project_id: string;
        issued_on: string;
        due_on: string;
        currency: string;
        tax_percent: string;
        discount_percent: string;
        notes: string;
        items: LineItem[];
    }>({
        client_id: String(invoice?.client_id ?? clients[0]?.id ?? ''),
        project_id: String(invoice?.project_id ?? ''),
        issued_on: invoice?.issued_on ?? isoDate(),
        due_on: invoice?.due_on ?? isoDate(30),
        currency: invoice?.currency ?? currencies[0],
        tax_percent: String((invoice?.tax_basis_points ?? 0) / 100),
        discount_percent: String((invoice?.discount_basis_points ?? 0) / 100),
        notes: invoice?.notes ?? '',
        items: invoice?.items.map((i) => toLine(i, invoice.currency)) ?? [emptyLine()],
    });
    const { items, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const back = invoice
        ? `/office/invoices/${invoice.id}`
        : '/office/invoices';
    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (invoice) {
            form.put(back);
        } else {
            form.post(back);
        }
    };

    return (
        <>
            <PageHeader
                title={
                    invoice
                        ? t('Edit :number', { number: invoice.number })
                        : t('New invoice')
                }
                icon="Invoice"
                back={back}
            />
            <form onSubmit={submit} className="card grid max-w-4xl gap-6">
                <FormFields
                    fields={[
                        {
                            name: 'client_id',
                            label: 'Client',
                            type: 'select',
                            options: clients,
                            required: true,
                            half: true,
                        },
                        {
                            name: 'project_id',
                            label: 'Project',
                            type: 'select',
                            options: projects.filter(
                                (p) =>
                                    String(p.client_id) === form.data.client_id,
                            ),
                            none: 'No project',
                            half: true,
                        },
                        {
                            name: 'issued_on',
                            label: 'Issued',
                            type: 'date',
                            required: true,
                            half: true,
                        },
                        {
                            name: 'due_on',
                            label: 'Due',
                            type: 'date',
                            required: true,
                            half: true,
                        },
                        {
                            name: 'currency',
                            label: 'Currency',
                            type: 'select',
                            options: currencies.map((c) => ({
                                id: c,
                                name: c,
                            })),
                            half: true,
                        },
                        {
                            name: 'discount_percent',
                            label: 'Discount (%)',
                            type: 'number',
                            step: '0.01',
                            min: '0',
                            max: '100',
                            half: true,
                        },
                        {
                            name: 'tax_percent',
                            label: 'Tax (%)',
                            type: 'number',
                            step: '0.01',
                            min: '0',
                            max: '100',
                            required: true,
                            half: true,
                        },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={(name, value) =>
                        form.setData((d) => ({
                            ...d,
                            [name]: value,
                            ...(name === 'client_id' ? { project_id: '' } : {}),
                        }))
                    }
                />
                <LineItems
                    items={items}
                    currency={form.data.currency}
                    errors={errors}
                    prices={prices}
                    onChange={(x) => form.setData('items', x)}
                />
                <Totals
                    items={items}
                    currency={form.data.currency}
                    discount={form.data.discount_percent}
                    tax={form.data.tax_percent}
                />
                <FormFields
                    fields={[
                        {
                            name: 'notes',
                            label: 'Notes',
                            type: 'textarea',
                            rows: 3,
                            hint: 'Printed on the invoice, for example bank details.',
                        },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={(_, v) => form.setData('notes', String(v))}
                />
                <button
                    type="submit"
                    disabled={form.processing}
                    className="btn-primary justify-self-end"
                >
                    {t('Save draft')}
                </button>
            </form>
        </>
    );
}
