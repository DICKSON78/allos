<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What came with one delivery. It is never changed: a wrong one is undone and entered again. */
class GoodsReceipt extends Model
{
    use HasAttachments, Numbered, Signable;

    public const PREFIX = 'GRN';

    protected function casts(): array
    {
        return ['received_on' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function content(): string
    {
        return json_encode([$this->number, $this->purchase_order_id, $this->received_on->toDateString(), $this->items()->orderBy('id')->get()->map->only('purchase_order_item_id', 'accepted', 'rejected')->all()]);
    }

    public function signedContent(Signature $signature): ?string
    {
        return $this->content();
    }

    public function signedLabel(): string
    {
        return "Goods received {$this->number}";
    }
}
