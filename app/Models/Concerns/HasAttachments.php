<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\UploadedFile;

trait HasAttachments
{
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Stores a file on the private disk; it is only reachable through AttachmentController. */
    public function attach(UploadedFile $file, ?int $userId, int $version = 1): Attachment
    {
        return $this->attachments()->create([
            'user_id' => $userId,
            'name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'path' => $file->store('attachments/'.now()->format('Y/m'), 'local'),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'version' => $version,
        ]);
    }
}
