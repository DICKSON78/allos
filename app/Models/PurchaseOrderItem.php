<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    public $timestamps = false;

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /** Adds accepted, rejected and billed: what came and what was invoiced so far. */
    public function scopeCounted(Builder $query): void
    {
        $came = fn (string $column) => GoodsReceiptItem::join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')->whereNull('goods_receipts.cancelled_at')
            ->whereColumn('purchase_order_item_id', 'purchase_order_items.id')->selectRaw("cast(coalesce(sum({$column}), 0) as signed)");
        $query->select('purchase_order_items.*')->addSelect([
            'accepted' => $came('accepted'), 'rejected' => $came('rejected'),
            'billed' => BillItem::join('bills', 'bills.id', '=', 'bill_items.bill_id')->whereNotIn('bills.status', ['cancelled', 'rejected'])->whereColumn('bill_items.purchase_order_item_id', 'purchase_order_items.id')->selectRaw('cast(coalesce(sum(bill_items.quantity), 0) as signed)'),
        ]);
    }
}
