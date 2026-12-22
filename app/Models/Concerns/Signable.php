<?php

namespace App\Models\Concerns;

use App\Models\Signature;
use App\Rules\SignatureRule;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;

trait Signable
{
    public function signatures(): MorphMany
    {
        return $this->morphMany(Signature::class, 'signable');
    }

    /** Stores the validated "signature" field of the request as the signature of whoever is signed in. */
    public function sign(Request $request, string $purpose, ?string $content = null): Signature
    {
        return $this->signatures()->create([
            'purpose' => $purpose, 'user_id' => $request->user()->id, 'name' => $request->user()->name,
            'strokes' => SignatureRule::strokes((string) $request->input('signature')), 'ip' => $request->ip(),
            'content_hash' => $content === null ? null : hash('sha256', $content),
        ]);
    }
}
