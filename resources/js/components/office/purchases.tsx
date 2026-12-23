import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { FormFields } from '@/components/office/form';
import { LineItems, emptyLine } from '@/components/office/line-items';
import type { LineItem } from '@/components/office/line-items';
import { SignaturePad } from '@/components/office/signature';
import { SubNav } from '@/components/office/sub-nav';
import { currencyDecimals, formatMoney, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attachment, Option } from '@/types/office';

export const PurchasesNav = ({ request }: { request?: number }) => (
    <SubNav
        name="Purchases"
        pages={[
            { path: '/office/purchases', label: 'Requests', icon: 'ShoppingCart', also: request ? [`/office/purchases/${request}`] : undefined },
            { path: '/office/purchases/orders', label: 'Orders', icon: 'ClipboardText', also: ['/office/purchases/orders/'] },
            { path: '/office/purchases/receipts', label: 'Goods received', icon: 'Package' },
            { path: '/office/purchases/report', label: 'Report', icon: 'ChartLineUp', can: 'spending.approve' },
        ]}
    />
);

export type SupplierChoice = Option & { email: string | null };
export type PurchaseItem = { id: number; description: string; quantity: number; unit_price: number };
type PurchaseValues = { id: number; title: string; justification: string | null; supplier_id: number | null; project_id: number | null; needed_by: string | null; currency: string; items: PurchaseItem[] };

export const link = 'font-medium text-(--o-primary-dark) hover:underline';

/** Finds rows by name or number, and keeps the chosen status. */
export function SearchBox({ url, status, value, placeholder }: { url: string; status?: string; value?: string; placeholder: string }) {
    const [text, setText] = useState(value ?? '');

    return (
        <form
            className="mb-4"
            onSubmit={(e) => {
                e.preventDefault();
                router.get(url, { ...(status ? { status } : {}), ...(text ? { q: text } : {}) }, { preserveState: true });
            }}
        >
            <input type="search" className="form-input max-w-sm" placeholder={placeholder} aria-label={t('Search')} value={text} onChange={(e) => setText(e.target.value)} />
        </form>
    );
}

export function PurchaseForm({
    suppliers,
    currencies,
    projects,
    current,
    onDone,
}: {
    suppliers: Option[];
    currencies: string[];
    projects: Option[];
    current: PurchaseValues | null;
    onDone: () => void;
}) {
    const form = useForm<{
        title: string;
        justification: string;
        supplier_id: string;
        project_id: string;
        needed_by: string;
        currency: string;
        quote: File | null;
        items: LineItem[];
    }>({
        title: current?.title ?? '',
        justification: current?.justification ?? '',
        supplier_id: String(current?.supplier_id ?? ''),
        project_id: String(current?.project_id ?? ''),
        needed_by: current?.needed_by ?? '',
        currency: current?.currency ?? currencies[0],
        quote: null,
        items: current
            ? current.items.map((i) => ({
                  description: i.description,
                  quantity: String(i.quantity),
                  unit_price: String(i.unit_price / 10 ** currencyDecimals(current.currency)),
              }))
            : [emptyLine()],
    });
    const { items, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        // Always POST: PHP reads uploaded files only from POST requests.
        form.transform((d) => (current ? { ...d, _method: 'put' } : d));
        form.post(`/office/purchases${current ? `/${current.id}` : ''}`, {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <FormFields
                fields={[
                    { name: 'title', label: 'What is needed', required: true },
                    {
                        name: 'supplier_id',
                        label: 'Supplier',
                        type: 'select',
                        options: suppliers,
                        none: 'Not chosen yet',
                        half: true,
                    },
                    {
                        name: 'currency',
                        label: 'Currency',
                        type: 'select',
                        options: currencies.map((c) => ({ id: c, name: c })),
                        half: true,
                    },
                    {
                        name: 'project_id',
                        label: 'Project',
                        type: 'select',
                        options: projects,
                        none: 'No project',
                        half: true,
                    },
                    { name: 'needed_by', label: 'Needed by', type: 'date', half: true },
                    {
                        name: 'quote',
                        label: 'Quotation',
                        type: 'file',
                        half: true,
                        hint: 'Price offer from the supplier, up to 20 MB.',
                    },
                    {
                        name: 'justification',
                        label: 'Why is it needed?',
                        type: 'textarea',
                        rows: 2,
                    },
                ]}
                data={rest}
                errors={errors}
                onChange={(name, value) =>
                    form.setData((d) => ({ ...d, [name]: value }))
                }
            />
            <LineItems
                items={items}
                currency={form.data.currency}
                errors={errors}
                onChange={(x) => form.setData('items', x)}
            />
            <button
                type="submit"
                className="btn-primary justify-self-end"
                disabled={form.processing}
            >
                {t(current ? 'Save' : 'Send for approval')}
            </button>
        </form>
    );
}

export type Quote = {
    id: number;
    supplier_id: number;
    supplier: SupplierChoice & { blocked_at: string | null };
    asked_at: string | null;
    answer_by: string | null;
    quoted_on: string | null;
    valid_until: string | null;
    reference: string | null;
    delivery_days: number | null;
    notes: string | null;
    total: number;
    complete: boolean;
    prices: Record<string, number>;
    attachments: Attachment[];
};

/** The answer of one supplier: a price for each item they have. */
export function QuoteForm({ purchase, suppliers, quote, onDone }: { purchase: { id: number; currency: string; items: PurchaseItem[] }; suppliers: Option[]; quote: Quote | null; onDone: () => void }) {
    const scale = 10 ** currencyDecimals(purchase.currency);
    const form = useForm<{ supplier_id: string; quoted_on: string; valid_until: string; reference: string; delivery_days: string; notes: string; file: File | null; prices: Record<string, string> }>({
        supplier_id: String(quote?.supplier_id ?? ''),
        quoted_on: quote?.quoted_on ?? isoDate(),
        valid_until: quote?.valid_until ?? '',
        reference: quote?.reference ?? '',
        delivery_days: String(quote?.delivery_days ?? ''),
        notes: quote?.notes ?? '',
        file: null,
        prices: Object.fromEntries(purchase.items.map((i) => [i.id, quote?.prices[i.id] ? String(quote.prices[i.id] / scale) : ''])),
    });
    const { prices, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const total = purchase.items.reduce((sum, i) => sum + i.quantity * (Math.round(Number((prices[i.id] ?? '').replaceAll(',', '')) * scale) || 0), 0);

    return (
        <form
            className="grid gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/office/purchases/${purchase.id}/quotes`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <FormFields
                fields={[
                    { name: 'supplier_id', label: 'Supplier', type: 'select', options: quote ? [quote.supplier] : suppliers, none: 'Choose', required: true, half: true },
                    { name: 'reference', label: 'Number of their offer', half: true },
                    { name: 'quoted_on', label: 'Date of the offer', type: 'date', required: true, max: isoDate(), half: true },
                    { name: 'valid_until', label: 'Valid until', type: 'date', half: true },
                    { name: 'delivery_days', label: 'Delivery in days', type: 'number', min: '0', half: true },
                    { name: 'file', label: 'Their offer', type: 'file', half: true, hint: 'Up to 20 MB.' },
                ]}
                data={rest}
                errors={errors}
                onChange={(name, value) => form.setData((d) => ({ ...d, [name]: value }))}
            />
            <fieldset>
                <legend className="form-label">{t('Price for one, without VAT')}</legend>
                <div className="grid gap-2">
                    {purchase.items.map((i) => (
                        <label key={i.id} className="grid grid-cols-[minmax(0,1fr)_140px] items-center gap-3">
                            <span className="min-w-0 break-words">
                                {i.quantity} × {i.description}
                            </span>
                            <input inputMode="decimal" className="form-input" placeholder={t('Not offered')} value={prices[i.id]} onChange={(e) => form.setData('prices', { ...prices, [i.id]: e.target.value })} />
                            {errors[`prices.${i.id}`] && <span role="alert" className="col-span-2 text-xs text-(--o-danger)">{errors[`prices.${i.id}`]}</span>}
                        </label>
                    ))}
                </div>
                {errors.prices && <p role="alert" className="mt-1 text-xs text-(--o-danger)">{errors.prices}</p>}
                <p className="mt-3 text-right font-semibold tabular-nums">{formatMoney(total, purchase.currency)}</p>
            </fieldset>
            <FormFields fields={[{ name: 'notes', label: 'Notes', type: 'textarea', rows: 2 }]} data={rest} errors={errors} onChange={(name, value) => form.setData((d) => ({ ...d, [name]: value }))} />
            <button type="submit" className="btn-primary justify-self-end" disabled={form.processing}>
                {t('Save prices')}
            </button>
        </form>
    );
}

export type OrderLine = { id: number; description: string; quantity: number; unit_price: number; accepted: number; rejected: number; billed: number; stock_item: (Option & { unit: string }) | null };

/** Counting a delivery. What is broken or wrong is rejected and stays expected. */
export function ReceiveForm({ url, lines, onDone }: { url: string; lines: OrderLine[]; onDone: () => void }) {
    const open = lines.filter((l) => l.quantity > l.accepted);
    const form = useForm<{ received_on: string; delivery_note: string; notes: string; file: File | null; signature: string; lines: Record<string, { accepted: string; rejected: string; reason: string }> }>({
        received_on: isoDate(),
        delivery_note: '',
        notes: '',
        file: null,
        signature: '',
        lines: Object.fromEntries(open.map((l) => [l.id, { accepted: String(l.quantity - l.accepted), rejected: '', reason: '' }])),
    });
    const { lines: counts, signature, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const set = (id: number, change: Partial<(typeof counts)[string]>) => form.setData('lines', { ...counts, [id]: { ...counts[id], ...change } });
    const change = (name: string, value: unknown) => form.setData((d) => ({ ...d, [name]: value }));

    return (
        <form
            className="grid gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(url, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <FormFields
                fields={[
                    { name: 'received_on', label: 'Came on', type: 'date', required: true, max: isoDate(), half: true },
                    { name: 'delivery_note', label: 'Number of the delivery note', half: true },
                ]}
                data={rest}
                errors={errors}
                onChange={change}
            />
            <div className="grid gap-4">
                {open.map((l) => (
                    <fieldset key={l.id} className="rounded-2xl border border-(--o-border) p-3">
                        <legend className="px-1 font-medium">{l.description}</legend>
                        <p className="mb-2 text-xs text-(--o-muted)">
                            {t('Still expected: :left of :all', { left: l.quantity - l.accepted, all: l.quantity })}
                            {l.stock_item && ` · ${t('Goes to stock: :item', { item: l.stock_item.name })}`}
                        </p>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-[110px_110px_minmax(0,1fr)]">
                            <label>
                                <span className="form-label">{t('Accepted')}</span>
                                <input type="number" min="0" className="form-input" value={counts[l.id].accepted} onChange={(e) => set(l.id, { accepted: e.target.value })} />
                            </label>
                            <label>
                                <span className="form-label">{t('Rejected')}</span>
                                <input type="number" min="0" className="form-input" value={counts[l.id].rejected} onChange={(e) => set(l.id, { rejected: e.target.value })} />
                            </label>
                            {Number(counts[l.id].rejected) > 0 && (
                                <label className="max-sm:col-span-2">
                                    <span className="form-label">{t('What is wrong')}</span>
                                    <input required className="form-input" value={counts[l.id].reason} onChange={(e) => set(l.id, { reason: e.target.value })} />
                                </label>
                            )}
                        </div>
                        {['accepted', 'rejected', 'reason'].map((k) => errors[`lines.${l.id}.${k}`] && <p key={k} role="alert" className="mt-1 text-xs text-(--o-danger)">{errors[`lines.${l.id}.${k}`]}</p>)}
                    </fieldset>
                ))}
            </div>
            {errors.lines && <p role="alert" className="text-xs text-(--o-danger)">{errors.lines}</p>}
            <FormFields
                fields={[
                    { name: 'file', label: 'Scan of the delivery note', type: 'file', half: true, hint: 'Up to 20 MB.' },
                    { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
                ]}
                data={rest}
                errors={errors}
                onChange={change}
            />
            <div>
                <SignaturePad value={signature} onChange={(v) => form.setData('signature', v)} label={t('Your signature, if your office wants one')} />
                {errors.signature && <p role="alert" className="mt-1 text-xs text-(--o-danger)">{errors.signature}</p>}
            </div>
            <button type="submit" className="btn-primary justify-self-end" disabled={form.processing}>
                {t('Save delivery')}
            </button>
        </form>
    );
}
