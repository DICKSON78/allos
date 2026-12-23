<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

class Mentions
{
    /**
     * People written as "@Full Name" in a text.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, User>
     */
    public static function in(string $text, Collection $people): Collection
    {
        return $people->filter(fn (User $u) => self::has($text, $u->name))->values();
    }

    public static function has(string $text, string $name): bool
    {
        return preg_match('/@'.preg_quote(mb_strtolower($name), '/').'(?![\p{L}\p{N}]|-[\p{L}\p{N}])/u', mb_strtolower($text)) === 1;
    }
}
