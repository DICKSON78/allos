import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { named } from '@/components/office/finance';
import { FormFields } from '@/components/office/form';
import { LineItems, Totals, emptyLine, toLine } from '@/components/office/line-items';
import type { LineItem } from '@/components/office/line-items';
import { PageHeader } from '@/components/office/ui';
import { isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Values = {
    supplier_id: number | null;
    purchase_request_id: number | null;
    purchase_order_id: number | null;
    project_id: number | null;
    department_id: number | null;
    supplier_reference: string | null;
    category: string;
    currency: string;
    issued_on: string;
    due_on: string;
    discount_basis_points: number;
    tax_basis_points: number;
    repeats: string | null;
    notes: string | null;
    items: { description: string; quantity: number; unit_price: number; purchase_order_item_id?: number | null }[] | null;
};

type Props = {
    bill: (Values & { id: number; number: string; order: { number: string } | null }) | null;
    from: (Partial<Values> & { order_number?: string }) | null;
    suppliers: Option[];
    projects: Option[];
    departments: Option[];
    categories: string[];
    currencies: string[];
    repeats: string[];
};

export default function BillForm({ bill, from, suppliers, projects, departments, categories, currencies, repeats }: Props) {
    const v: Partial<Values> = bill ?? from ?? {};
    const order = bill?.order?.number ?? from?.order_number;
    const currency = v.currency ?? currencies[0];
    const form = useForm<{
        supplier_id: string;
        purchase_request_id: string;
        purchase_order_id: string;
        project_id: string;
        department_id: string;
        supplier_reference: string;
        category: string;
        currency: string;
        issued_on: string;
        due_on: string;
        discount_percent: string;
        tax_percent: string;
        repeats: string;
        notes: string;
        file: File | null;
        items: LineItem[];
    }>({
        supplier_id: String(v.supplier_id ?? ''),
        purchase_request_id: String(v.purchase_request_id ?? ''),
        purchase_order_id: String(v.purchase_order_id ?? ''),
        project_id: String(v.project_id ?? ''),
        department_id: String(v.department_id ?? ''),
        supplier_reference: v.supplier_reference ?? '',
        category: v.category ?? (from?.purchase_request_id ? 'equipment' : categories[0]),
        currency,
        issued_on: v.issued_on ?? isoDate(),
        due_on: v.due_on ?? isoDate(30),
        discount_percent: String((v.discount_basis_points ?? 0) / 100),
        tax_percent: String((v.tax_basis_points ?? 0) / 100),
        repeats: v.repeats ?? '',
        notes: v.notes ?? '',
        file: null,
        items: v.items?.map((i) => toLine(i, currency)) ?? [emptyLine()],
    });
    const { items, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const back = bill ? `/office/bills/${bill.id}` : '/office/bills';
    const submit = (e: FormEvent) => {
        e.preventDefault();
        // Always POST: PHP reads uploaded files only from POST requests.
        form.transform((d) => (bill ? { ...d, _method: 'put' } : d));
        form.post(back);
    };
    const set = (name: string, value: unknown) => form.setData((d) => ({ ...d, [name]: value }));

    return (
        <>
            <PageHeader
                title={bill ? t('Edit :number', { number: bill.number }) : t('Enter a bill')}
                subtitle={order ? t('For order :order. When it matches the order and what came, it needs no second approval.', { order }) : v.purchase_request_id ? t('For a purchase without an order. Within its amount, and when somebody else received it, the bill needs no second approval.') : t('Copy the invoice of the supplier')}
                icon="Receipt"
                back={back}
            />
            <form onSubmit={submit} className="card grid max-w-4xl gap-6">
                <FormFields
                    fields={[
                        { name: 'supplier_id', label: 'Supplier', type: 'select', options: suppliers, none: 'Choose', required: true, half: true },
                        { name: 'supplier_reference', label: 'Invoice number of the supplier', half: true },
                        { name: 'issued_on', label: 'Date of the invoice', type: 'date', required: true, half: true, max: isoDate() },
                        { name: 'due_on', label: 'Due', type: 'date', required: true, half: true },
                        { name: 'category', label: 'Category', type: 'select', options: named(categories), half: true },
                        { name: 'currency', label: 'Currency', type: 'select', options: currencies.map((c) => ({ id: c, name: c })), half: true },
                        { name: 'project_id', label: 'Project', type: 'select', options: projects, none: 'No project', half: true },
                        { name: 'department_id', label: 'Department', type: 'select', options: departments, none: 'The whole company', half: true },
                        { name: 'discount_percent', label: 'Discount (%)', type: 'number', step: '0.01', min: '0', max: '100', half: true },
                        { name: 'tax_percent', label: 'VAT (%)', type: 'number', step: '0.01', min: '0', max: '100', required: true, half: true },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={set}
                />
                <LineItems items={items} currency={form.data.currency} errors={errors} onChange={(x) => form.setData('items', x)} />
                <Totals items={items} currency={form.data.currency} discount={form.data.discount_percent} tax={form.data.tax_percent} />
                <FormFields
                    fields={[
                        { name: 'file', label: 'Scan or PDF of the invoice', type: 'file', half: true, hint: 'Up to 20 MB.' },
                        { name: 'repeats', label: 'Comes back', type: 'select', options: named(repeats), none: 'No, only this time', half: true, hint: 'For example rent. The next bill is then entered by itself and waits for approval.' },
                        { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={set}
                />
                {errors.purchase_order_id && <p role="alert" className="text-xs text-(--o-danger)">{errors.purchase_order_id}</p>}
                <button type="submit" disabled={form.processing} className="btn-primary justify-self-end">
                    {t('Save bill')}
                </button>
            </form>
        </>
    );
}
