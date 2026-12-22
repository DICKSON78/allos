<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\Payable;
use App\Models\Concerns\RecordsActivity;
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
}
