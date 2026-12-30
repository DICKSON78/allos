<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email with somebody we sell to. Emails with the same token are one conversation. */
class CrmEmail extends Model
{
    use HasAttachments;

    protected function casts(): array
    {
        return ['from_client' => 'boolean', 'read_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(SequenceRun::class, 'sequence_run_id');
    }

    public function scopeUnread(Builder $query): void
    {
        $query->where('from_client', true)->whereNull('read_at');
    }

    public function messageId(): string
    {
        return "crm.{$this->token}.{$this->id}@".(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
    }

    public function url(): string
    {
        return "/office/crm/emails/{$this->id}";
    }
}
