<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** From the client, to the client, or an internal note that the client never sees. */
class TicketMessage extends Model
{
    use HasAttachments;

    protected $hidden = ['message_id'];

    protected function casts(): array
    {
        return ['from_client' => 'boolean', 'internal' => 'boolean', 'emailed_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
