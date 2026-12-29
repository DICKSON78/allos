<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    private const INLINE = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public function show(Request $request, Attachment $attachment): StreamedResponse
    {
        $this->authorize('view', $attachment);

        return self::stream($request, $attachment);
    }

    /** Ask first whether this person may have the file. */
    public static function stream(Request $request, Attachment $attachment): StreamedResponse
    {
        $inline = in_array($attachment->mime, self::INLINE, true) && ! $request->boolean('download');

        return Storage::disk('local')->response($attachment->path, $attachment->name, [
            'Content-Type' => $inline ? $attachment->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }

    /** Removes a record's files from disk as well as the database. */
    public static function purge(Model $owner): void
    {
        $paths = $owner->attachments()->pluck('path')->all();
        $owner->attachments()->delete();
        DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
    }

    public static function remove(Attachment $attachment): void
    {
        $path = $attachment->path;
        $attachment->delete();
        DB::afterCommit(fn () => Storage::disk('local')->delete($path));
    }
}
