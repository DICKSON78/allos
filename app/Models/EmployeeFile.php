<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class EmployeeFile extends Model
{
    use HasAttachments, Signable;

    public const KINDS = ['contract', 'identity', 'certificate', 'medical', 'warning', 'other'];

    protected function casts(): array
    {
        return ['expires_on' => 'date:Y-m-d', 'visible' => 'boolean', 'needs_signature' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function signedContent(Signature $signature): ?string
    {
        $path = $this->attachments()->first()?->path;

        return $path ? Storage::disk('local')->get($path) : null;
    }
}
