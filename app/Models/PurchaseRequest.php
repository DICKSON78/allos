<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something the office should buy: pending, approved, rejected, cancelled, ordered, received. */
class PurchaseRequest extends Model
{
    use Approvable, HasAttachments, Numbered, RecordsActivity;

    public const PREFIX = 'PR';

    /** The company said yes, so it counts in budgets. */
    public const BOUND = ['approved', 'ordered', 'received'];

    protected function casts(): array
    {
        return ['needed_by' => 'date:Y-m-d', 'received_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $p) => $p->number ??= self::nextNumber());
        // Until there are orders, the whole request is what the company is bound to.
        static::saving(fn (self $p) => $p->isDirty('total') ? $p->committed = $p->total : null);
        static::deleting(fn (self $p) => $p->activities()->delete());
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when(! $user->can('spending.approve') && ! $user->can('finance.manage'), fn ($q) => $q->where('purchase_requests.user_id', $user->id));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(SupplierQuote::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function approverPermission(): string
    {
        return 'spending.approve';
    }

    public function approvalLabel(): string
    {
        return "Purchase request {$this->number}";
    }

    public function approvalUrl(): string
    {
        return "/office/purchases/{$this->id}";
    }

    public function approvalFields(): array
    {
        return ['title', 'supplier_id', 'project_id', 'currency', 'total'];
    }

    public function approvalFacts(): array
    {
        $items = $this->items()->get();
        $quotes = $this->quotes()->with('supplier:id,name', 'items')->whereNotNull('quoted_on')->get()
            ->map(fn (SupplierQuote $q) => "{$q->supplier->name}: ".Money::format($q->totalFor($items), $this->currency).($q->covers($items) ? '' : ', not all items'))->join("\n");

        return [
            'For' => $this->title, 'Total' => Money::format($this->total, $this->currency), 'Supplier' => $this->supplier?->name, 'Project' => $this->project?->name,
            'Needed by' => $this->needed_by?->format('j M Y'), 'Reason' => $this->justification, 'Offers' => $quotes,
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
}
