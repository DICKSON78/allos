<?php

namespace App\Models;

use App\Models\Concerns\Numbered;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    use Numbered, RecordsActivity;

    public const PREFIX = 'QUO';

    protected $hidden = ['decided_ip'];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d', 'sent_at' => 'datetime', 'viewed_at' => 'datetime', 'decided_at' => 'datetime', 'strokes' => 'array'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revisedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revised_from_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** What is left to invoice, before tax. */
    public function uninvoiced(): int
    {
        return $this->subtotal - $this->discount - (int) $this->invoices()->where('status', '!=', 'cancelled')->selectRaw('coalesce(sum(subtotal - discount), 0) as net')->value('net');
    }

    /** Stored status, refined by the last day it is valid. */
    public function displayStatus(): string
    {
        return $this->status === 'sent' && $this->valid_until->endOfDay()->isPast() ? 'expired' : $this->status;
    }

    public function publicUrl(): string
    {
        return url("/quotation/{$this->token}");
    }
}
