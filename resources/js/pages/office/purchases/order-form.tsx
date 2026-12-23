import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormFields } from '@/components/office/form';
import { LineItems, Totals, emptyLine, lineTotal, toLine } from '@/components/office/line-items';
import type { LineItem } from '@/components/office/line-items';
import type { PurchaseItem } from '@/components/office/purchases';
import { PageHeader } from '@/components/office/ui';
import { formatMoney, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Values = {
    supplier_id: number | null; project_id: number | null; department_id: number | null; currency: string; discount_basis_points: number; tax_basis_points: number; expected_on: string | null; deliver_to: string | null; terms: string | null; notes: string | null; reason: string | null;
    items: { description: string; quantity: number; unit_price: number; purchase_item_id: number | null; stock_item_id: number | null }[];
};
type Props = {
    order: (Values & { id: number; number: string }) | null;
    from: Partial<Values> | null;
    purchase: { id: number; number: string; title: string; currency: string; total: number; left: Record<string, number>; items: PurchaseItem[]; quotes: { supplier_id: number; prices: Record<string, number> }[] } | null;
    suppliers: (Option & { payment_days: number | null })[];
    projects: Option[];
    departments: Option[];
    stock: Option[];
    currencies: string[];
};

export default function OrderForm({ order, from, purchase, suppliers, projects, departments, stock, currencies }: Props) {
    const v: Partial<Values> = order ?? from ?? {};
    const currency = purchase?.currency ?? v.currency ?? currencies[0];
    const form = useForm<{
        purchase_request_id: string; supplier_id: string; project_id: string; department_id: string; currency: string; expected_on: string; deliver_to: string; discount_percent: string; tax_percent: string; terms: string; notes: string; reason: string; items: LineItem[]; submit: boolean;
    }>({
        purchase_request_id: String(purchase?.id ?? ''),
        supplier_id: String(v.supplier_id ?? ''),
        project_id: String(v.project_id ?? ''),
        department_id: String(v.department_id ?? ''),
        currency,
        expected_on: v.expected_on ?? isoDate(14),
        deliver_to: v.deliver_to ?? '',
        discount_percent: String((v.discount_basis_points ?? 0) / 100),
        tax_percent: String((v.tax_basis_points ?? 0) / 100),
        terms: v.terms ?? '',
        notes: v.notes ?? '',
        reason: v.reason ?? '',
        items: v.items?.length ? v.items.map((i) => toLine(i, currency)) : [emptyLine()],
        submit: false,
    });
    const { items, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const back = order ? `/office/purchases/orders/${order.id}` : purchase ? `/office/purchases/${purchase.id}` : '/office/purchases/orders';
    const total = lineTotal(items, form.data.currency);
    // The same comparison as on the server, so the reason is asked for before saving.
    const cheaper = purchase?.quotes.some(
        (q) => String(q.supplier_id) !== form.data.supplier_id && items.every((i) => i.purchase_item_id && q.prices[i.purchase_item_id]) && items.reduce((sum, i) => sum + Number(i.quantity) * q.prices[i.purchase_item_id ?? 0], 0) < total,
    );
    const save = (e: Pick<FormEvent, 'preventDefault'>, submit: boolean) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, submit, ...(order ? { _method: 'put' } : {}) }));
        form.post(`/office/purchases/orders${order ? `/${order.id}` : ''}`);
    };
    const set = (name: string, value: unknown) => form.setData((d) => ({ ...d, [name]: value }));

    return (
        <>
            <PageHeader
                title={order ? t('Edit :number', { number: order.number }) : t('New purchase order')}
                subtitle={purchase ? t('For :title. Approved: :amount. An order within that needs no second approval.', { title: `${purchase.number}, ${purchase.title}`, amount: formatMoney(purchase.total, purchase.currency) }) : t('Without a purchase request, the order goes through its own approval.')}
                icon="ClipboardText"
                back={back}
            />
            <form onSubmit={(e) => save(e, true)} className="card grid max-w-4xl gap-6">
                <FormFields
                    fields={[
                        { name: 'supplier_id', label: 'Supplier', type: 'select', options: suppliers, none: 'Choose', required: true, half: true },
                        { name: 'expected_on', label: 'Delivery by', type: 'date', required: true, half: true },
                        ...(purchase ? [] : [{ name: 'currency', label: 'Currency', type: 'select' as const, options: currencies.map((c) => ({ id: c, name: c })), half: true }]),
                        { name: 'project_id', label: 'Project', type: 'select', options: projects, none: 'No project', half: true },
                        { name: 'department_id', label: 'Department', type: 'select', options: departments, none: 'The whole company', half: true },
                        { name: 'discount_percent', label: 'Discount (%)', type: 'number', step: '0.01', min: '0', max: '100', half: true },
                        { name: 'tax_percent', label: 'VAT (%)', type: 'number', step: '0.01', min: '0', max: '100', required: true, half: true },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={set}
                />
                <LineItems items={items} currency={form.data.currency} errors={errors} stock={stock} onChange={(x) => form.setData('items', x)} />
                <Totals items={items} currency={form.data.currency} discount={form.data.discount_percent} tax={form.data.tax_percent} />
                <FormFields
                    fields={[
                        ...(cheaper || errors.reason || form.data.reason ? [{ name: 'reason', label: 'Another offer is lower. Why this supplier?', type: 'textarea' as const, rows: 2, hint: 'Approvers read this.' }] : []),
                        { name: 'deliver_to', label: 'Deliver to' },
                        { name: 'terms', label: 'Terms', type: 'textarea', rows: 3, hint: 'Printed on the order.' },
                        { name: 'notes', label: 'Notes for the office', type: 'textarea', rows: 2, hint: 'The supplier does not see them.' },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={set}
                />
                {errors.purchase_request_id && <p role="alert" className="text-xs text-(--o-danger)">{errors.purchase_request_id}</p>}
                <div className="flex flex-wrap justify-end gap-2">
                    <button type="button" disabled={form.processing} className="btn-outline" onClick={(e) => e.currentTarget.form?.reportValidity() && save(e, false)}>
                        {t('Save draft')}
                    </button>
                    <button type="submit" disabled={form.processing} className="btn-primary">
                        {t('Save and send for approval')}
                    </button>
                </div>
            </form>
        </>
    );
}
