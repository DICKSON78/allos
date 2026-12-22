import { Icon } from '@/components/icon';
import { currencyDecimals, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';

export type LineItem = {
    description: string;
    quantity: string;
    unit_price: string;
};

export const emptyLine = (): LineItem => ({
    description: '',
    quantity: '1',
    unit_price: '',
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
    onChange,
}: {
    items: LineItem[];
    currency: string;
    errors: Partial<Record<string, string>>;
    onChange: (items: LineItem[]) => void;
}) {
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
            <div className="mt-3 flex items-center justify-between">
                <button
                    type="button"
                    className="btn-outline btn-xs"
                    onClick={() => onChange([...items, emptyLine()])}
                >
                    <Icon name="Plus" /> {t('Add item')}
                </button>
                <p className="font-semibold tabular-nums">
                    {formatMoney(lineTotal(items, currency), currency)}
                </p>
            </div>
        </fieldset>
    );
}
