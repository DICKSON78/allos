import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormFields } from '@/components/office/form';
import { LineItems, Totals, emptyLine, toLine } from '@/components/office/line-items';
import type { LineItem, Price } from '@/components/office/line-items';
import { PageHeader } from '@/components/office/ui';
import { isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Props = {
    quotation: {
        id: number;
        number: string;
        deal_id: number | null;
        client_id: number | null;
        title: string;
        issued_on: string;
        valid_until: string;
        currency: string;
        discount_basis_points: number;
        tax_basis_points: number;
        intro: string | null;
        terms: string | null;
        items: { description: string; quantity: number; unit_price: number }[];
    } | null;
    for: { deal_id?: number | null; client_id?: number | null };
    deals: { id: number; title: string; client_id: number; currency: string }[];
    clients: Option[];
    currencies: string[];
    prices: Price[];
    terms: string | null;
};

export default function QuotationForm({ quotation: q, for: start, deals, clients, currencies, prices, terms }: Props) {
    const deal = deals.find((d) => d.id === (q?.deal_id ?? start.deal_id));
    const form = useForm<{
        deal_id: string;
        client_id: string;
        title: string;
        issued_on: string;
        valid_until: string;
        currency: string;
        discount_percent: string;
        tax_percent: string;
        intro: string;
        terms: string;
        items: LineItem[];
    }>({
        deal_id: String(deal?.id ?? ''),
        client_id: String(q?.client_id ?? start.client_id ?? deal?.client_id ?? ''),
        title: q?.title ?? deal?.title ?? '',
        issued_on: q?.issued_on ?? isoDate(),
        valid_until: q?.valid_until ?? isoDate(30),
        currency: q?.currency ?? deal?.currency ?? currencies[0],
        discount_percent: String((q?.discount_basis_points ?? 0) / 100),
        tax_percent: String((q?.tax_basis_points ?? 1800) / 100),
        intro: q?.intro ?? '',
        terms: q ? (q.terms ?? '') : (terms ?? ''),
        items: q?.items.map((i) => toLine(i, q.currency)) ?? [emptyLine()],
    });
    const { items, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const back = q ? `/office/quotations/${q.id}` : '/office/quotations';
    const change = (name: string, value: unknown) =>
        form.setData((d) => {
            const picked = name === 'deal_id' ? deals.find((x) => String(x.id) === value) : undefined;

            return {
                ...d,
                [name]: value,
                ...(picked ? { title: d.title || picked.title, currency: picked.currency } : {}),
                ...(name === 'client_id' ? { deal_id: '' } : {}),
            };
        });
    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (q) {
            form.put(back);
        } else {
            form.post(back);
        }
    };

    return (
        <>
            <PageHeader title={q ? t('Edit :number', { number: q.number }) : t('New quotation')} icon="FileText" back={back} />
            <form onSubmit={submit} className="card grid max-w-4xl gap-6">
                <FormFields
                    fields={[
                        { name: 'client_id', label: 'Client', type: 'select', options: clients, none: 'Choose', required: true, half: true, hint: 'A lead becomes a client with the button Convert.' },
                        { name: 'deal_id', label: 'Deal', type: 'select', options: deals.filter((d) => String(d.client_id) === form.data.client_id).map((d) => ({ id: d.id, name: d.title })), none: 'No deal', half: true, hint: 'It is won when the client accepts.' },
                        { name: 'title', label: 'What the quotation is for', required: true, placeholder: t('School management system') },
                        { name: 'issued_on', label: 'Issued', type: 'date', required: true, half: true },
                        { name: 'valid_until', label: 'Valid until', type: 'date', required: true, half: true },
                        { name: 'currency', label: 'Currency', type: 'select', options: currencies.map((c) => ({ id: c, name: c })) },
                        { name: 'discount_percent', label: 'Discount (%)', type: 'number', step: '0.01', min: '0', max: '100', half: true },
                        { name: 'tax_percent', label: 'Tax (%)', type: 'number', step: '0.01', min: '0', max: '100', required: true, half: true },
                        { name: 'intro', label: 'Introduction', type: 'textarea', rows: 4, hint: 'What the client needs and how Allos will do it.' },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={change}
                />
                <LineItems items={items} currency={form.data.currency} errors={errors} prices={prices} onChange={(x) => form.setData('items', x)} />
                <Totals items={items} currency={form.data.currency} discount={form.data.discount_percent} tax={form.data.tax_percent} />
                <FormFields
                    fields={[{ name: 'terms', label: 'Terms', type: 'textarea', rows: 5, hint: 'Payment plan, delivery time and what is not included. Taken from the last quotation.' }]}
                    data={rest}
                    errors={errors}
                    onChange={change}
                />
                <button type="submit" disabled={form.processing} className="btn-primary justify-self-end">
                    {t('Save draft')}
                </button>
            </form>
        </>
    );
}
