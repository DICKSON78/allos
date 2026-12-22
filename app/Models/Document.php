<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasAttachments;

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function signers(): HasMany
    {
        return $this->hasMany(DocumentSigner::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
