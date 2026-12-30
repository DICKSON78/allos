<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** draft, pending, approved or rejected in the office; then sent, active, declined or withdrawn. */
class Contract extends Model
{
    use Approvable, HasAttachments, Numbered, RecordsActivity;

    public const PREFIX = 'CON';

    public const TYPES = ['service', 'maintenance', 'retainer', 'licence', 'nda', 'other'];

    public const RENEWALS = ['none', 'manual', 'automatic'];

    /** What the lists can be narrowed to. */
    public const FILTERS = ['draft', 'pending', 'approved', 'sent', 'active', 'ending', 'expired', 'terminated', 'declined', 'withdrawn'];

    /** Days before the last day of notice on which somebody is reminded. */
    public const REMIND = [90, 30, 7];

    protected $hidden = ['token', 'decided_ip'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'answer_by' => 'date:Y-m-d', 'on_paper' => 'boolean', 'carry_over' => 'boolean', 'strokes' => 'array',
            'sent_at' => 'datetime', 'viewed_at' => 'datetime', 'decided_at' => 'datetime', 'terminated_at' => 'datetime',
        ];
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

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(RecurringInvoice::class, 'recurring_invoice_id');
    }

    /** The times that support promises. Without one, those of the standard. */
    public function slaPolicy(): BelongsTo
    {
        return $this->belongsTo(SlaPolicy::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(self::class, 'renewed_from_id');
    }

    /** Signed, and not over yet. */
    public function scopeRunning(Builder $query): void
    {
        $query->where('status', 'active')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
    }

    /** Runs out within the days, and nobody has ended or renewed it. */
    public function scopeEnding(Builder $query, int $days = 90): void
    {
        $query->running()->whereDate('ends_on', '<=', today()->addDays($days))->whereNull('terminated_at');
    }

    public function scopeOfStatus(Builder $query, string $status): void
    {
        match ($status) {
            'active' => $query->running(),
            'ending' => $query->ending(),
            'expired' => $query->where('status', 'active')->whereNull('terminated_at')->whereDate('ends_on', '<', today()),
            'terminated' => $query->where('status', 'active')->whereNotNull('terminated_at')->whereDate('ends_on', '<', today()),
            default => $query->where('status', $status),
        };
    }

    /** Stored status, refined by the dates. */
    public function displayStatus(): string
    {
        return match (true) {
            $this->status === 'sent' => $this->answer_by?->endOfDay()->isPast() ? 'late' : 'sent',
            $this->status !== 'active' => $this->status,
            $this->ends_on?->endOfDay()->isPast() => $this->terminated_at ? 'terminated' : 'expired',
            $this->starts_on->isFuture() => 'upcoming',
            $this->terminated_at !== null => 'ending',
            default => 'active',
        };
    }

    public function isRunning(): bool
    {
        return $this->status === 'active' && ! $this->ends_on?->endOfDay()->isPast();
    }

    /** The last day on which either side can say that it does not want to go on. */
    public function noticeDay(): ?CarbonImmutable
    {
        return $this->ends_on ? CarbonImmutable::instance($this->ends_on)->subDays($this->notice_days) : null;
    }

    /** What the client signs. */
    public function text(): string
    {
        $company = Setting::company();
        $day = fn ($date) => $date?->format('j F Y');
        $line = fn (?string $text) => $text ? trim(preg_replace('/\s*\n\s*/', ' ', $text)) : null;

        return $this->final_body ?? strtr((string) $this->body, array_map(strval(...), [
            ':client' => $this->client->name, ':client_address' => $line($this->client->address) ?? '[address of the client]',
            ':company' => $company['name'], ':company_address' => $line($company['address']), ':title' => $this->title, ':number' => $this->number,
            ':value' => $this->value ? Money::format($this->value, $this->currency) : '[price]',
            ':starts_on' => $day($this->starts_on), ':ends_on' => $day($this->ends_on) ?? 'the day on which one party ends it', ':notice_days' => $this->notice_days,
            ':hours' => $this->included_minutes / 60, ':extra_rate' => $this->extra_rate ? Money::format($this->extra_rate, $this->currency) : '[price of an extra hour]',
        ]));
    }

    public function publicUrl(): string
    {
        return url("/contract/{$this->token}");
    }

    public function approverPermission(): string
    {
        return 'contracts.approve';
    }

    public static function approvalNeedsSignature(): bool
    {
        return true;
    }

    public function approvalLabel(): string
    {
        return "Contract {$this->number}";
    }

    public function approvalUrl(): string
    {
        return "/office/contracts/{$this->id}";
    }

    public function approvalFields(): array
    {
        return ['client_id', 'type', 'title', 'final_body', 'on_paper', 'currency', 'value', 'starts_on', 'ends_on', 'notice_days', 'renewal', 'renewal_months', 'included_minutes', 'carry_over', 'extra_rate', 'sla_policy_id'];
    }

    public function approvalFacts(): array
    {
        return [
            'Client' => $this->client->name, 'Contract' => $this->title, 'Type' => ucfirst($this->type), 'Value' => $this->value ? Money::format($this->value, $this->currency) : null,
            'First day' => $this->starts_on->format('j M Y'), 'Last day' => $this->ends_on?->format('j M Y') ?? 'Open', 'Renewal' => ucfirst($this->renewal),
            'Support each month' => $this->included_minutes ? ($this->included_minutes / 60).' hours' : null,
            'Answer times' => $this->slaPolicy?->name,
            'Signed on paper' => $this->on_paper ? 'Yes, the scan is attached' : null, 'Text' => $this->on_paper ? null : $this->text(),
        ];
    }

    public function approvalSize(): ?int
    {
        return $this->currency === 'TZS' ? $this->value : null;
    }

    public function applyDecision(User $by, bool $approve, ?string $comment): void
    {
        // The client has signed a paper contract already, so nobody has to send it.
        $this->update(match (true) {
            ! $approve => ['status' => 'rejected'],
            $this->on_paper => ['status' => 'active', 'decided_at' => now(), 'decided_name' => $this->client->name],
            default => ['status' => 'approved'],
        });
        $this->record($approve ? 'approved it' : 'did not approve it');
    }
}
