<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Somebody who was asked to sign one version of a document. */
class DocumentSigner extends Model
{
    use Signable;

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function signedContent(Signature $signature): ?string
    {
        $path = $this->document?->attachments()->where('version', $this->version)->value('path');

        return $path ? Storage::disk('local')->get($path) : null;
    }

    public function signedLabel(): string
    {
        return "Document: {$this->document->name}, version {$this->version}";
    }
}
