<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\Payable;
use App\Models\Concerns\RecordsActivity;
use App\Services\OrderService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An invoice the company received: pending, approved, rejected, cancelled. */
class Bill extends Model
{
    use Approvable, HasAttachments, Numbered, Payable, RecordsActivity;

    public const PREFIX = 'BILL';

    public const CATEGORIES = ['rent', 'utilities', 'office', 'software', 'equipment', 'stock', 'services', 'transport', 'meals', 'marketing', 'insurance', 'repairs', 'training', 'other'];

    protected $with = ['payments'];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'next_on' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BillPayment::class);
    }

    public function balance(): int
    {
        return $this->total - $this->paid();
    }

    public function displayStatus(): string
    {
        return match (true) {
            $this->status !== 'approved' => $this->status,
            $this->balance() <= 0 => 'paid',
            $this->late() => 'overdue',
            $this->paid() > 0 => 'partial',
            default => 'to_pay',
        };
    }

    public function approverPermission(): string
    {
        return 'spending.approve';
    }

    public function approvalLabel(): string
    {
        return "Bill {$this->number}";
    }

    public function approvalUrl(): string
    {
        return "/office/bills/{$this->id}";
    }

    public function approvalFields(): array
    {
        return ['supplier_id', 'supplier_reference', 'category', 'issued_on', 'due_on', 'currency', 'subtotal', 'discount', 'tax', 'total'];
    }

    public function approvalFacts(): array
    {
        return [
            'Supplier' => $this->supplier->name, 'Their number' => $this->supplier_reference, 'Category' => ucfirst($this->category), 'Total' => Money::format($this->total, $this->currency),
            'Tax' => $this->tax ? Money::format($this->tax, $this->currency) : null, 'Due' => $this->due_on->format('j M Y'), 'Project' => $this->project?->name, 'Department' => $this->department?->name, 'Order' => $this->order?->number,
            'Different from the order' => $this->order ? implode("\n", app(OrderService::class)->differences($this)) : null, 'Notes' => $this->notes,
        ];
    }

    public function approvalSize(): ?int
    {
        return $this->currency === 'TZS' ? $this->total : null;
    }

    public function approvalLines(): array
    {
        return $this->items()->orderBy('id')->get()->map(fn ($i) => ['text' => $i->description, 'quantity' => (string) $i->quantity, 'amount' => Money::format($i->quantity * $i->unit_price, $this->currency)])->all();
    }

    public function applyDecision(User $by, bool $approve, ?string $comment): void
    {
        $this->update(['status' => $approve ? 'approved' : 'rejected']);
        $this->record($approve ? 'approved the bill' : 'rejected the bill');
    }
}
