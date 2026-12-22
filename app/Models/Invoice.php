<?php

namespace App\Models;

use App\Models\Concerns\Numbered;
use App\Models\Concerns\Payable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use Numbered, Payable;

    public const PREFIX = 'INV';

    /** Needed for every balance and status. */
    protected $with = ['payments', 'credits'];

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

    public function recurring(): BelongsTo
    {
        return $this->belongsTo(RecurringInvoice::class, 'recurring_invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Credit notes that still count. */
    public function credits(): HasMany
    {
        return $this->hasMany(CreditNote::class)->whereNull('cancelled_at');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function credited(): int
    {
        return (int) $this->credits->sum('total');
    }

    /** Below zero when the client has paid more than what is left after a credit note. */
    public function balance(): int
    {
        return $this->total - $this->credited() + (int) $this->credits->sum('refund') - $this->paid();
    }

    /** Stored status, refined by payments and due date. */
    public function displayStatus(): string
    {
        return match (true) {
            $this->status !== 'sent' => $this->status,
            $this->total > 0 && $this->credited() >= $this->total => 'credited',
            $this->total > 0 && $this->balance() <= 0 => 'paid',
            $this->late() => 'overdue',
            $this->paid() > 0 => 'partial',
            default => 'sent',
        };
    }
}
