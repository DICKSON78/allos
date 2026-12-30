<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Texts with words in braces, such as "Dear {first_name|Sir or Madam}", written in simple Markdown. */
class MailText
{
    public const FIELDS = ['first_name', 'name', 'organization', 'service', 'sender', 'company'];

    private const FIELD = '/\{([a-zA-Z_]+)(?:\|([^{}\n]{0,80}))?\}/';

    /**
     * A word that nobody can fill in would go out to a client as it is.
     *
     * @throws ValidationException
     */
    public static function check(string $field, ?string $text): void
    {
        preg_match_all(self::FIELD, (string) $text, $found);

        if ($wrong = array_diff($found[1], self::FIELDS)) {
            throw ValidationException::withMessages([$field => '{'.reset($wrong).'} is not known. You can use {'.implode('}, {', self::FIELDS).'}.']);
        }
    }

    /** @return array<string, string> what is known about somebody */
    public static function values(string $name, ?string $organization, ?string $service, ?User $sender): array
    {
        return [
            'first_name' => Str::before(trim($name), ' '), 'name' => trim($name), 'organization' => trim((string) $organization), 'service' => trim((string) $service),
            'sender' => (string) $sender?->name, 'company' => (string) Setting::company()['name'],
        ];
    }

    public static function valuesOf(Lead|Contact $person, ?User $sender): array
    {
        return $person instanceof Lead ? self::values($person->name, $person->organization, $person->service, $sender) : self::values($person->name, $person->client?->name, null, $sender);
    }

    /** With `$markdown`, a name with stars or brackets in it stays a name. */
    public static function fill(string $text, array $values, bool $markdown = false): string
    {
        return preg_replace_callback(self::FIELD, function ($m) use ($values, $markdown) {
            $value = ($values[$m[1]] ?? '') !== '' ? preg_replace('/\s+/u', ' ', $values[$m[1]]) : ($m[2] ?? '');

            return $markdown ? preg_replace('/([\\\\`*_{}\[\]()#+!|<>~:\/@.-])/', '\\\\$1', $value) : $value;
        }, $text);
    }

    /** Safe HTML. What looks like HTML in the text is shown, not used. */
    public static function html(string $markdown): string
    {
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]);

        return trim(str_replace(['<a ', '<p>'], ['<a style="color:#0a6fb5" ', '<p style="margin:0 0 16px">'], $html));
    }

    /** For readers without HTML: no stars, and the address of a link behind its words. */
    public static function plain(string $markdown): string
    {
        return preg_replace(['/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '/\[([^\]\n]+)\]\((https?:[^)\s]+)\)/u'], ['$1', '$1 ($2)'], $markdown) ?? $markdown;
    }

    /** @return list<string> the web addresses in a text, each once */
    public static function links(string $markdown): array
    {
        preg_match_all('/href="(https?:[^"]+)"/', self::html($markdown), $found);

        return array_values(array_unique(array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES), $found[1])));
    }
}
