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
        $text = mb_strtolower($text);

        return $people->filter(fn (User $u) => preg_match('/@'.preg_quote(mb_strtolower($u->name), '/').'(?![\p{L}\p{N}])/u', $text) === 1)->values();
    }
}
