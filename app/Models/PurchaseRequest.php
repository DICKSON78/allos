<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequest extends Model
{
    use Approvable, HasAttachments;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
        return $this->hasMany(PurchaseItem::class);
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
        return 'Purchase request';
    }

    public function approvalUrl(): string
    {
        return '/office/purchases';
    }

    public function approvalFields(): array
    {
        return ['title', 'supplier_id', 'project_id', 'currency', 'total'];
    }

    public function approvalFacts(): array
    {
        return [
            'For' => $this->title, 'Total' => Money::format($this->total, $this->currency), 'Supplier' => $this->supplier?->name, 'Project' => $this->project?->name, 'Reason' => $this->justification,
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
}
