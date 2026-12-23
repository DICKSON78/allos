<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Signable;
use App\Services\OrderService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What the company promises to buy from a supplier: draft, pending, approved, rejected, sent, partly_received, received, closed, cancelled. */
class PurchaseOrder extends Model
{
    use Approvable, HasAttachments, Numbered, RecordsActivity, Signable;

    public const PREFIX = 'PO';

    public const STATUSES = ['draft', 'pending', 'approved', 'rejected', 'sent', 'partly_received', 'received', 'closed', 'cancelled'];

    /** Orders the company is bound to, or was. */
    public const BOUND = ['approved', 'sent', 'partly_received', 'received', 'closed'];

    /** The supplier still has something to deliver. */
    public const COMING = ['sent', 'partly_received'];

    protected function casts(): array
    {
        return ['expected_on' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d', 'sent_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn (self $o) => $o->activities()->delete());
    }

    /** Finance and approvers see all orders, the store everything that is on its way or came, others what they asked for. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can('spending.approve') || $user->can('finance.manage')) {
            return;
        }

        $query->where(fn ($q) => $q->whereHas('request', fn ($r) => $r->where('user_id', $user->id))
            ->when($user->can('assets.manage'), fn ($q) => $q->orWhereIn('status', ['sent', 'partly_received', 'received', 'closed'])));
    }

    public function scopeLate(Builder $query): void
    {
        $query->whereIn('status', self::COMING)->whereDate('expected_on', '<', today());
    }

    public function isLate(): bool
    {
        return in_array($this->status, self::COMING, true) && $this->expected_on?->lt(today());
    }

    /** Whoever asked for it, the store or finance counts what came. */
    public function mayReceive(User $user): bool
    {
        return $user->can('finance.manage') || $user->can('assets.manage') || $this->request?->user_id === $user->id;
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function net(): int
    {
        return $this->subtotal - $this->discount;
    }

    public function approverPermission(): string
    {
        return 'spending.approve';
    }

    public function approvalLabel(): string
    {
        return "Purchase order {$this->number}";
    }

    public function approvalUrl(): string
    {
        return "/office/purchases/orders/{$this->id}";
    }

    public function approvalFields(): array
    {
        return ['number', 'revision', 'purchase_request_id', 'supplier_id', 'project_id', 'department_id', 'currency', 'discount_basis_points', 'tax_basis_points', 'total', 'expected_on', 'terms'];
    }

    public function approvalFacts(): array
    {
        return [
            'Supplier' => $this->supplier->name, 'Total' => Money::format($this->total, $this->currency), 'Tax' => $this->tax ? Money::format($this->tax, $this->currency) : null, 'Expected' => $this->expected_on?->format('j M Y'),
            'Request' => $this->request ? "{$this->request->number}, {$this->request->title}" : null, 'Why it needs approval' => implode("\n", app(OrderService::class)->concerns($this)),
            'Why this supplier' => $this->reason, 'Project' => $this->project?->name, 'Department' => $this->department?->name, 'Notes' => $this->notes,
        ];
    }

    public function approvalSize(): ?int
    {
        return $this->currency === 'TZS' ? $this->total : null;
    }

    public function approvalLines(): array
    {
        return $this->items()->get()->map(fn ($i) => ['text' => $i->description, 'quantity' => (string) $i->quantity, 'amount' => Money::format($i->quantity * $i->unit_price, $this->currency)])->all();
    }

    public function applyDecision(User $by, bool $approve, ?string $comment): void
    {
        $this->update(['status' => $approve ? 'approved' : 'rejected']);
        $this->record($approve ? 'approved the order' : 'rejected the order');
        app(OrderService::class)->refresh($this->purchase_request_id);
    }

    public function signedContent(Signature $signature): ?string
    {
        return $this->approvalContent();
    }

    public function signedLabel(): string
    {
        return $this->approvalLabel().($this->revision ? ", revision {$this->revision}" : '');
    }
}
