<?php

namespace App\Models\Concerns;

use App\Models\Signature;
use App\Rules\SignatureRule;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

trait Signable
{
    public static function bootSignable(): void
    {
        static::deleting(fn ($item) => $item->signatures()->delete());
    }

    public function signatures(): MorphMany
    {
        return $this->morphMany(Signature::class, 'signable');
    }

    /** Stores the validated "signature" field of the request as the signature of whoever is signed in. */
    public function sign(Request $request, string $purpose, ?string $content = null): Signature
    {
        $signature = $this->signatures()->make([
            'purpose' => $purpose, 'user_id' => $request->user()->id, 'name' => $request->user()->name,
            'strokes' => SignatureRule::strokes((string) $request->input('signature')), 'method' => SignatureRule::method((string) $request->input('signature')), 'ip' => $request->ip(),
            'content_hash' => $content === null ? null : hash('sha256', $content), 'label' => mb_substr($this->signedLabel(), 0, 255),
            'code' => bin2hex(random_bytes(16)), 'created_at' => now()->startOfSecond(),
        ]);
        $signature->seal = $signature->makeSeal();
        $signature->save();

        return $signature;
    }

    /** What the signature was tied to, as it is now. Null when there is nothing to compare. */
    public function signedContent(Signature $signature): ?string
    {
        return null;
    }

    /** Names what was signed on the page that checks signatures. Anybody with the code can read it, so it has no details. */
    public function signedLabel(): string
    {
        return ucfirst(Str::lower(Str::headline(class_basename($this))))." {$this->getKey()}";
    }
}
