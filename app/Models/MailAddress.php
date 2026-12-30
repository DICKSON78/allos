<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Whether somebody still wants mailings. Kept by address, so a new lead with the same address is not written to either. */
class MailAddress extends Model
{
    /** "link" is the person, "office" somebody of us who was asked, and "bounce" an address that does not exist. */
    public const HOW = ['link', 'office', 'bounce'];

    protected function casts(): array
    {
        return ['out_at' => 'datetime'];
    }

    public static function of(string $email): self
    {
        return static::firstOrCreate(['email' => Str::lower(trim($email))], ['token' => Str::lower(Str::random(40))]);
    }

    public static function isOut(string $email): bool
    {
        return static::out()->where('email', Str::lower(trim($email)))->exists();
    }

    public function scopeOut(Builder $query): void
    {
        $query->whereNotNull('out_at');
    }

    public function url(): string
    {
        return url("/unsubscribe/{$this->token}");
    }
}
