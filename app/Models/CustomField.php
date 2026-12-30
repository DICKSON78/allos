<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** A question of our own on leads, clients or deals. The answers are in the column "custom" of the record. */
class CustomField extends Model
{
    public const TYPES = ['text', 'long_text', 'number', 'date', 'choice', 'yes_no'];

    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean'];
    }

    /** @return Collection<int, self> */
    public static function of(string $on): Collection
    {
        return static::query()->where('on', $on)->orderBy('position')->orderBy('id')->get(['id', 'key', 'label', 'type', 'options', 'required']);
    }

    /** @return array<string, list<mixed>> for a form, where each field is called "custom_" and its key */
    public static function formRules(string $on, bool $all = true): array
    {
        return static::of($on)->mapWithKeys(fn ($f) => ["custom_{$f->key}" => [
            // Lists from elsewhere may leave out what the form asks for.
            $f->required && $all && $f->type !== 'yes_no' ? 'required' : 'nullable',
            ...match ($f->type) {
                'number' => ['numeric', 'between:-999999999999,999999999999'], 'date' => ['date_format:Y-m-d'], 'yes_no' => ['boolean'],
                'choice' => [Rule::in($f->options ?? [])], 'long_text' => ['string', 'max:5000'], default => ['string', 'max:255'],
            },
        ]])->all();
    }

    /** Moves the answers out of the data of a form and into its "custom" entry. */
    public static function gather(string $on, array $data, ?array $before = null): array
    {
        $custom = $before ?? [];

        foreach (static::of($on) as $f) {
            if (array_key_exists("custom_{$f->key}", $data)) {
                $value = $data["custom_{$f->key}"];
                $custom[$f->key] = match (true) {
                    $value === null || $value === '' => null, $f->type === 'yes_no' => (int) (bool) $value, $f->type === 'number' => $value + 0, default => $value,
                };
            }

            unset($data["custom_{$f->key}"]);
        }

        return [...$data, 'custom' => array_filter($custom, fn ($v) => $v !== null) ?: null];
    }

    /** What a lead said, for the client or deal that comes out of it, where both have a field of the same name. */
    public static function carry(?array $custom, string $to): ?array
    {
        return array_intersect_key($custom ?? [], static::of($to)->keyBy('key')->all()) ?: null;
    }
}
