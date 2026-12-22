<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Drawn on a 600 by 200 sheet and kept as lines, each a list of x, y, x, y… */
class Signature extends Model
{
    protected $hidden = ['ip', 'signable_type', 'signable_id'];

    protected function casts(): array
    {
        return ['strokes' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** For the PDF. The browser draws the same lines itself. */
    public function svg(): string
    {
        $lines = collect($this->strokes)->map(fn ($s) => '<polyline points="'.implode(' ', array_map(fn ($p) => implode(',', $p), array_chunk($s, 2))).'"/>')->join('');

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="200" viewBox="0 0 600 200"><g fill="none" stroke="#17233f" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">'.$lines.'</g></svg>');
    }
}
