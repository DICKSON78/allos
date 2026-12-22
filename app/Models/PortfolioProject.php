<?php

namespace App\Models;

use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class PortfolioProject extends Model
{
    use Publishable;

    protected $appends = ['image_url', 'logo_url'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'technologies' => 'array', 'services' => 'array'];
    }

    /** Relative, so it works on any host name. */
    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? "/storage/{$this->image}" : null;
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo ? "/storage/{$this->logo}" : null;
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $p) => Storage::disk('public')->delete(array_filter([$p->image, $p->logo])));
    }
}
