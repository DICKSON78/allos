<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Drawn on a 600 by 200 sheet and kept as lines, each a list of x, y, x, y…
 * The seal is made with the secret key of the office. Nobody can change a row, or write one, in the database without breaking it.
 */
class Signature extends Model
{
    protected $hidden = ['ip', 'signable_type', 'signable_id', 'seal', 'content_hash'];

    protected function casts(): array
    {
        return ['strokes' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function signable(): MorphTo
    {
        return $this->morphTo();
    }

    public function makeSeal(?string $key = null): string
    {
        return hash_hmac('sha256', json_encode([
            $this->code, $this->signable_type, (int) $this->signable_id, (int) $this->user_id, $this->name, $this->purpose, $this->label, $this->method, $this->content_hash, $this->strokes, $this->created_at->timestamp,
        ]), $key ?? (string) config('app.key'));
    }

    /** Whether this is what the person signed, letter for letter. */
    public function genuine(): bool
    {
        foreach ([config('app.key'), ...(array) config('app.previous_keys')] as $key) {
            if ($this->seal && $key && hash_equals($this->seal, $this->makeSeal((string) $key))) {
                return true;
            }
        }

        return false;
    }

    /** Whether the thing itself is still the same. Null when that cannot be told. */
    public function unchanged(): ?bool
    {
        if (! $this->content_hash || ! $this->signable) {
            return null;
        }

        $now = $this->signable->signedContent($this);

        return $now === null ? null : hash_equals($this->content_hash, hash('sha256', $now));
    }

    public function verifyUrl(): ?string
    {
        return $this->code ? url("/verify/{$this->code}") : null;
    }

    /** For the PDF. The browser draws the same lines itself. */
    public function svg(): string
    {
        $lines = collect($this->strokes)->map(fn ($s) => '<polyline points="'.implode(' ', array_map(fn ($p) => implode(',', $p), array_chunk($s, 2))).'"/>')->join('');

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="200" viewBox="0 0 600 200"><g fill="none" stroke="#17233f" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">'.$lines.'</g></svg>');
    }
}
