<?php

namespace App\Models;

use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class PortfolioProject extends Model
{
    use Publishable;

    protected $appends = ['image_url'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'technologies' => 'array'];
    }

    /** Relative, so it works on any host name. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? "/storage/{$this->image}" : null;
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $p) => $p->image && Storage::disk('public')->delete($p->image));
    }
}
