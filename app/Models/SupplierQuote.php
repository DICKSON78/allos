<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Prices of one supplier for a purchase request, without tax. Asked first, or entered at once. */
class SupplierQuote extends Model
{
    use HasAttachments;

    protected function casts(): array
    {
        return ['asked_at' => 'datetime', 'answer_by' => 'date:Y-m-d', 'quoted_on' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierQuoteItem::class);
    }

    /** @param Collection<int, PurchaseItem> $items */
    public function totalFor(Collection $items): int
    {
        $prices = $this->items->pluck('unit_price', 'purchase_item_id');

        return (int) $items->sum(fn ($i) => $i->quantity * ($prices[$i->id] ?? 0));
    }

    /** Whether there is a price for every item. A cheap offer for half of them is not cheaper. */
    public function covers(Collection $items): bool
    {
        return $items->pluck('id')->diff($this->items->pluck('purchase_item_id'))->isEmpty();
    }
}
