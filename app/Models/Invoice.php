<?php

namespace App\Models;

use App\Models\Concerns\Numbered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use Numbered;

    public const PREFIX = 'INV';

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function paid(): int
    {
        return (int) $this->payments->sum('amount');
    }

    public function balance(): int
    {
        return $this->total - $this->paid();
    }

    /** Stored status, refined by payments and due date. */
    public function displayStatus(): string
    {
        return match (true) {
            $this->status !== 'sent' => $this->status,
            $this->total > 0 && $this->balance() <= 0 => 'paid',
            $this->due_on->endOfDay()->isPast() => 'overdue',
            $this->paid() > 0 => 'partial',
            default => 'sent',
        };
    }
}
