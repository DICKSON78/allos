import { Icon } from '@/components/icon';
import { currencyDecimals, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

export type LineItem = {
    description: string;
    quantity: string;
    unit_price: string;
    /** What the line stands for: an item of a purchase request, of an order, or of the stock. */
    purchase_item_id?: number | null;
    purchase_order_item_id?: number | null;
    stock_item_id?: number | string | null;
};

export const emptyLine = (): LineItem => ({
    description: '',
    quantity: '1',
    unit_price: '',
});

/** A line of the price list, to fill in an item. */
export type Price = {
    id: number;
    name: string;
    description: string | null;
    unit_price: number;
    currency: string;
};

export const toLine = (i: {
    description: string;
    quantity: number;
    unit_price: number;
} & Pick<LineItem, 'purchase_item_id' | 'purchase_order_item_id' | 'stock_item_id'>, currency: string): LineItem => ({
    purchase_item_id: i.purchase_item_id ?? null,
    purchase_order_item_id: i.purchase_order_item_id ?? null,
    stock_item_id: i.stock_item_id ?? null,
    description: i.description,
    quantity: String(i.quantity),
    unit_price: String(i.unit_price / 10 ** currencyDecimals(currency)),
});

/** Preview only. The server works out the saved totals. */
export function lineTotal(items: LineItem[], currency: string): number {
    const factor = 10 ** currencyDecimals(currency);

    return items.reduce((sum, i) => {
        const price = Math.round(
            Number(i.unit_price.replaceAll(',', '')) * factor,
        );

        return sum + (Number(i.quantity) * price || 0);
    }, 0);
}

export function LineItems({
    items,
    currency,
    errors,
    prices = [],
    stock = [],
    onChange,
}: {
    items: LineItem[];
    currency: string;
    errors: Partial<Record<string, string>>;
    prices?: Price[];
    /** Lets a line say which stock item it fills up. */
    stock?: Option[];
    onChange: (items: LineItem[]) => void;
}) {
    const offered = prices.filter((p) => p.currency === currency);
    const add = (id: string) => {
        const price = offered.find((p) => String(p.id) === id);

        if (price) {
            const line = toLine({ description: price.description || price.name, quantity: 1, unit_price: price.unit_price }, currency);
            // The empty line of a new form is replaced instead of kept.
            onChange([...items.filter((i) => i.description || i.unit_price), line]);
        }
    };
    const set = (at: number, change: Partial<LineItem>) =>
        onChange(items.map((x, i) => (i === at ? { ...x, ...change } : x)));

    return (
        <fieldset>
            <legend className="form-label">{t('Items')}</legend>
            <div className="space-y-3">
                {items.map((item, i) => (
                    <div key={i}>
                        <div className="grid grid-cols-[1fr_1fr_auto] gap-2 sm:grid-cols-[1fr_90px_140px_auto]">
                            <input
                                required
                                className="form-input max-sm:col-span-3"
                                aria-label={t('Description')}
                                placeholder={t('Description')}
                                value={item.description}
                                onChange={(e) =>
                                    set(i, { description: e.target.value })
                                }
                            />
                            <input
                                required
                                type="number"
                                min="1"
                                className="form-input"
                                aria-label={t('Quantity')}
                                value={item.quantity}
                                onChange={(e) =>
                                    set(i, { quantity: e.target.value })
                                }
                            />
                            <input
                                required
                                inputMode="decimal"
                                className="form-input"
                                aria-label={t('Unit price')}
                                placeholder={t('Unit price')}
                                value={item.unit_price}
                                onChange={(e) =>
                                    set(i, { unit_price: e.target.value })
                                }
                            />
                            <button
                                type="button"
                                disabled={items.length === 1}
                                aria-label={t('Remove item')}
                                className="px-2 text-(--o-muted) hover:text-(--o-danger) disabled:opacity-30"
                                onClick={() =>
                                    onChange(items.filter((_, n) => n !== i))
                                }
                            >
                                <Icon name="Trash" size={18} />
                            </button>
                        </div>
                        {stock.length > 0 && (
                            <select className="form-select mt-1.5 w-auto! max-w-full py-1.5! text-xs" aria-label={t('Goes to stock')} value={item.stock_item_id ?? ''} onChange={(e) => set(i, { stock_item_id: e.target.value })}>
                                <option value="">{t('Not for the stock')}</option>
                                {stock.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {t('Goes to stock: :item', { item: x.name })}
                                    </option>
                                ))}
                            </select>
                        )}
                        {['description', 'quantity', 'unit_price'].map((k) => {
                            const error = errors[`items.${i}.${k}`];

                            return (
                                error && (
                                    <p
                                        key={k}
                                        role="alert"
                                        className="mt-1 text-xs text-(--o-danger)"
                                    >
                                        {error}
                                    </p>
                                )
                            );
                        })}
                    </div>
                ))}
            </div>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                <span className="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        className="btn-outline btn-xs"
                        onClick={() => onChange([...items, emptyLine()])}
                    >
                        <Icon name="Plus" /> {t('Add item')}
                    </button>
                    {offered.length > 0 && (
                        <select
                            className="form-select w-auto! py-1.5! text-xs"
                            aria-label={t('Add from the price list')}
                            value=""
                            onChange={(e) => add(e.target.value)}
                        >
                            <option value="">
                                {t('Add from the price list')}
                            </option>
                            {offered.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name},{' '}
                                    {formatMoney(p.unit_price, currency)}
                                </option>
                            ))}
                        </select>
                    )}
                </span>
                <p className="font-semibold tabular-nums">
                    {formatMoney(lineTotal(items, currency), currency)}
                </p>
            </div>
        </fieldset>
    );
}

/** Preview of the discount, tax and total under the items. Same rounding as the server. */
export function Totals({
    items,
    currency,
    discount,
    tax,
}: {
    items: LineItem[];
    currency: string;
    /** In percent. */
    discount: string;
    tax: string;
}) {
    const share = (amount: number, percent: string) =>
        Math.floor(
            (amount * Math.round((Number(percent) || 0) * 100) + 5000) / 10000,
        );
    const subtotal = lineTotal(items, currency);
    const off = share(subtotal, discount);
    const added = share(subtotal - off, tax);
    const money = (n: number) => formatMoney(n, currency);

    return (
        <p className="text-right tabular-nums">
            {off > 0 && `${t('Discount')} -${money(off)} · `}
            {t('Tax')} {money(added)} ·{' '}
            <strong>
                {t('Total')} {money(subtotal - off + added)}
            </strong>
        </p>
    );
}
