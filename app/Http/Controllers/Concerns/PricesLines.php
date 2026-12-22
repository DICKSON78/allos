<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Validation\Rule;

/** Lines with a quantity and a price, a discount and tax. Totals are always computed here, never taken from the browser. */
trait PricesLines
{
    /** @return array<string, list<mixed>> */
    protected function lineRules(): array
    {
        return [
            'currency' => ['required', Rule::in(config('office.currencies'))],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'], 'tax_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'], 'items.*.unit_price' => ['required'],
        ];
    }

    /** @return array{array<string, mixed>, list<array<string, mixed>>} */
    protected function priced(array $data): array
    {
        $items = collect($data['items'])->values()->map(fn ($i, $n) => [
            'description' => $i['description'], 'quantity' => (int) $i['quantity'],
            'unit_price' => $this->money($i['unit_price'], $data['currency'], "items.{$n}.unit_price", allowZero: true),
        ])->all();
        $discount = (int) round(($data['discount_percent'] ?? 0) * 100);
        $tax = (int) round($data['tax_percent'] * 100);
        unset($data['items'], $data['discount_percent'], $data['tax_percent']);

        return [[...$data, ...self::totals((int) collect($items)->sum(fn ($i) => $i['quantity'] * $i['unit_price']), $discount, $tax)], $items];
    }

    /** The discount comes off before the tax. */
    protected static function totals(int $subtotal, int $discountPoints, int $taxPoints): array
    {
        $discount = intdiv($subtotal * $discountPoints + 5000, 10000);
        $tax = intdiv(($subtotal - $discount) * $taxPoints + 5000, 10000);

        return ['discount_basis_points' => $discountPoints, 'tax_basis_points' => $taxPoints, 'subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => $subtotal - $discount + $tax];
    }
}
