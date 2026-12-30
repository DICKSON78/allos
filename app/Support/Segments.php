<?php

namespace App\Support;

use App\Models\Client;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Questions such as "clients in health without a contact for 60 days", for lists and mailings. */
class Segments
{
    public const ON = ['lead' => Lead::class, 'client' => Client::class, 'deal' => Deal::class];

    /** What can be asked of each kind of field. */
    public const OPS = [
        'text' => ['contains', 'contains_not', 'is', 'is_not', 'empty', 'filled'],
        'number' => ['more', 'less', 'is'],
        'date' => ['older_than', 'within', 'next', 'before', 'after', 'empty', 'filled'],
        'choice' => ['is', 'is_not', 'empty', 'filled'],
        'tag' => ['is', 'is_not'],
        'yes_no' => ['yes', 'no'],
    ];

    /**
     * The fields of a kind of record. The SQL never holds anything from outside: the keys of custom fields are made by us.
     *
     * @return array<string, array{label: string, type: string, sql: string, options?: list<array{id: mixed, name: string}>}>
     */
    public static function fields(string $on): array
    {
        $names = fn (array $list) => array_map(fn ($x) => ['id' => $x, 'name' => ucfirst(str_replace('_', ' ', $x))], $list);
        $table = (new (self::ON[$on]))->getTable();
        $contact = fn (string $column) => ['label' => 'Last contact', 'type' => 'date', 'sql' => "(select max(s.done_at) from sales_activities s where s.{$column} = {$table}.id)"];
        $people = ['label' => 'Responsible', 'type' => 'choice', 'sql' => "{$table}.owner_id", 'options' => User::options()->map(fn ($u) => ['id' => $u['id'], 'name' => $u['name']])->all()];
        $deals = fn (string $status) => "(select count(*) from deals d where d.client_id = clients.id and d.status = '{$status}')";
        $common = [
            'owner' => $people,
            'source' => ['label' => 'Source', 'type' => 'choice', 'sql' => "{$table}.source", 'options' => $names(Lead::SOURCES)],
            'tag' => ['label' => 'Tag', 'type' => 'tag', 'sql' => '', 'options' => Tag::orderBy('name')->get(['id', 'name'])->toArray()],
            'created' => ['label' => 'Added', 'type' => 'date', 'sql' => "{$table}.created_at"],
        ];
        $own = match ($on) {
            'lead' => [
                'status' => ['label' => 'Status', 'type' => 'choice', 'sql' => 'leads.status', 'options' => $names(Lead::STATUSES)],
                'organization' => ['label' => 'Organization', 'type' => 'text', 'sql' => 'leads.organization'],
                'service' => ['label' => 'Interested in', 'type' => 'text', 'sql' => 'leads.service'],
                'email' => ['label' => 'Email', 'type' => 'text', 'sql' => 'leads.email'],
                'phone' => ['label' => 'Phone', 'type' => 'text', 'sql' => 'leads.phone'],
                'score' => ['label' => 'Score', 'type' => 'number', 'sql' => 'leads.score'],
                'answered' => ['label' => 'Answered an email', 'type' => 'yes_no', 'sql' => 'exists(select 1 from crm_emails m where m.lead_id = leads.id and m.from_client = 1)'],
                'value' => ['label' => 'Expected value (TZS)', 'type' => 'number', 'sql' => 'leads.value'],
                'contact' => $contact('lead_id'),
            ],
            'client' => [
                'status' => ['label' => 'Status', 'type' => 'choice', 'sql' => 'clients.status', 'options' => $names(Client::STATUSES)],
                'name' => ['label' => 'Name', 'type' => 'text', 'sql' => 'clients.name'],
                'industry' => ['label' => 'Industry', 'type' => 'text', 'sql' => 'clients.industry'],
                'address' => ['label' => 'Address', 'type' => 'text', 'sql' => 'clients.address'],
                'email' => ['label' => 'Email', 'type' => 'text', 'sql' => 'clients.email'],
                'contact' => $contact('client_id'),
                'open_deals' => ['label' => 'Open deals', 'type' => 'number', 'sql' => $deals('open')],
                'won_deals' => ['label' => 'Won deals', 'type' => 'number', 'sql' => $deals('won')],
                'projects' => ['label' => 'Projects', 'type' => 'number', 'sql' => '(select count(*) from projects p where p.client_id = clients.id)'],
                'contracts' => ['label' => 'Active contracts', 'type' => 'number', 'sql' => "(select count(*) from contracts k where k.client_id = clients.id and k.status = 'active')"],
                'tickets' => ['label' => 'Open tickets', 'type' => 'number', 'sql' => "(select count(*) from tickets t where t.client_id = clients.id and t.status in ('new', 'open', 'waiting'))"],
            ],
            'deal' => [
                'status' => ['label' => 'Status', 'type' => 'choice', 'sql' => 'deals.status', 'options' => $names(Deal::STATUSES)],
                'title' => ['label' => 'Title', 'type' => 'text', 'sql' => 'deals.title'],
                'stage' => ['label' => 'Stage', 'type' => 'choice', 'sql' => 'deals.pipeline_stage_id', 'options' => Pipeline::choices()->flatMap(fn ($p) => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => "{$p->name}: {$s->name}"]))->all()],
                'currency' => ['label' => 'Currency', 'type' => 'choice', 'sql' => 'deals.currency', 'options' => array_map(fn ($c) => ['id' => $c, 'name' => $c], config('office.currencies'))],
                'value' => ['label' => 'Value', 'type' => 'number', 'sql' => "(deals.value / if(deals.currency = 'TZS', 1, 100))"],
                'expected' => ['label' => 'Expected to close on', 'type' => 'date', 'sql' => 'deals.expected_on'],
                'closed' => ['label' => 'Closed', 'type' => 'date', 'sql' => 'deals.closed_at'],
                'contact' => $contact('deal_id'),
            ],
        };
        $custom = CustomField::of($on)->mapWithKeys(fn ($f) => ["custom_{$f->key}" => [
            'label' => $f->label, 'type' => $f->type === 'long_text' ? 'text' : $f->type,
            'sql' => $f->type === 'number' ? "cast(json_value({$table}.custom, '$.{$f->key}') as decimal(20, 4))" : "json_value({$table}.custom, '$.{$f->key}')",
            ...($f->type === 'choice' ? ['options' => array_map(fn ($o) => ['id' => $o, 'name' => $o], $f->options ?? [])] : []),
        ]])->all();

        return [...$own, ...$common, ...$custom];
    }

    /** @return list<array<string, mixed>> the same for the browser, without the SQL */
    public static function describe(string $on): array
    {
        return array_values(array_map(fn ($key, $f) => ['key' => $key, ...array_diff_key($f, ['sql' => 1]), 'ops' => self::OPS[$f['type']]], array_keys($f = self::fields($on)), $f));
    }

    /**
     * @return list<array{field: string, op: string, value: mixed}>
     *
     * @throws ValidationException
     */
    public static function clean(string $on, mixed $rules): array
    {
        $rules = is_string($rules) ? json_decode($rules, true) : $rules;
        $fail = fn (string $why) => throw ValidationException::withMessages(['rules' => $why]);

        if (! is_array($rules) || count($rules) > 20) {
            $fail('These conditions cannot be read.');
        }

        $fields = self::fields($on);

        return array_map(function ($r) use ($fields, $fail) {
            $field = $fields[is_array($r) && is_string($r['field'] ?? null) ? $r['field'] : ''] ?? $fail('One of the conditions asks for a field that is no longer there.');
            $op = $r['op'] ?? null;
            $value = $r['value'] ?? null;
            in_array($op, self::OPS[$field['type']], true) || $fail("Choose what to ask about {$field['label']}.");

            if (in_array($op, ['empty', 'filled', 'yes', 'no'], true)) {
                return ['field' => $r['field'], 'op' => $op, 'value' => null];
            }

            $ok = is_scalar($value) && $value !== '' && match (true) {
                in_array($op, ['older_than', 'within', 'next'], true) => ctype_digit((string) $value) && $value <= 3650,
                $field['type'] === 'date' => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) && strtotime((string) $value),
                $field['type'] === 'number' => is_numeric($value),
                isset($field['options']) => in_array((string) $value, array_map(strval(...), array_column($field['options'], 'id')), true),
                default => mb_strlen((string) $value) <= 200,
            };
            $ok || $fail("Fill in the condition about {$field['label']}.");

            return ['field' => $r['field'], 'op' => $op, 'value' => $value];
        }, array_values($rules));
    }

    /** @param list<array{field: string, op: string, value: mixed}> $rules checked with clean() */
    public static function apply(Builder $query, string $on, array $rules, string $match = 'all'): Builder
    {
        if (! $rules) {
            return $query;
        }

        $fields = self::fields($on);

        return $query->where(function (Builder $all) use ($rules, $fields, $match) {
            foreach ($rules as $r) {
                // A field that was removed since: nobody fits, instead of everybody.
                $one = isset($fields[$r['field']]) ? fn (Builder $q) => self::rule($q, $r['field'], $fields[$r['field']], $r['op'], $r['value'] ?? null) : fn (Builder $q) => $q->whereRaw('0 = 1');
                $match === 'any' ? $all->orWhere($one) : $all->where($one);
            }
        });
    }

    private static function rule(Builder $q, string $key, array $f, string $op, mixed $value): void
    {
        $sql = $f['sql'];
        $day = fn (int $days) => today()->addDays($days)->toDateString();
        $has = fn ($t) => $t->where('tags.id', $value);
        $like = '%'.addcslashes((string) $value, '%_\\').'%';

        match (true) {
            $f['type'] === 'tag' => $op === 'is' ? $q->whereHas('tags', $has) : $q->whereDoesntHave('tags', $has),
            $op === 'yes' => $q->whereRaw("{$sql} = 1"),
            $op === 'no' => $q->whereRaw("coalesce({$sql}, 0) = 0"),
            $op === 'empty' => $q->whereRaw("({$sql} is null or cast({$sql} as char) = '')"),
            $op === 'filled' => $q->whereRaw("({$sql} is not null and cast({$sql} as char) <> '')"),
            $op === 'is' => $q->whereRaw("{$sql} = ?", [$value]),
            $op === 'is_not' => $q->whereRaw("not ({$sql} <=> ?)", [$value]),
            $op === 'contains' => $q->whereRaw("{$sql} like ?", [$like]),
            $op === 'contains_not' => $q->whereRaw("coalesce({$sql}, '') not like ?", [$like]),
            $op === 'more' => $q->whereRaw("{$sql} > ?", [$value + 0]),
            $op === 'less' => $q->whereRaw("coalesce({$sql}, 0) < ?", [$value + 0]),
            $op === 'before' => $q->whereRaw("date({$sql}) < ?", [$value]),
            $op === 'after' => $q->whereRaw("date({$sql}) > ?", [$value]),
            // Somebody who was never contacted was not contacted for a long time either.
            $op === 'older_than' => $q->whereRaw("(date({$sql}) < ?".($key === 'contact' ? " or {$sql} is null" : '').')', [$day(-(int) $value)]),
            $op === 'within' => $q->whereRaw("date({$sql}) between ? and ?", [$day(-(int) $value), $day(0)]),
            $op === 'next' => $q->whereRaw("date({$sql}) between ? and ?", [$day(0), $day((int) $value)]),
        };
    }

    /**
     * What a list is asked for in its address: a saved segment, or conditions that are not saved.
     *
     * @return array{rules: list<array<string, mixed>>, match: string, segment: ?int}
     */
    public static function asked(Request $request, string $on): array
    {
        $request->validate(['segment' => ['nullable', 'integer'], 'match' => ['nullable', 'in:all,any'], 'rules' => ['nullable', 'string', 'max:5000']]);

        if ($request->filled('segment') && ($s = Segment::for($request->user(), $on)->find($request->integer('segment')))) {
            return ['rules' => $s->rules, 'match' => $s->match, 'segment' => $s->id];
        }

        return ['rules' => $request->filled('rules') ? self::clean($on, $request->input('rules')) : [], 'match' => $request->input('match') ?? 'all', 'segment' => null];
    }

    /** Everything the bar above a list needs. */
    public static function bar(Request $request, string $on, array $asked): array
    {
        return ['on' => $on, 'fields' => self::describe($on), 'saved' => Segment::for($request->user(), $on)->get(['id', 'name', 'rules', 'match', 'user_id']), ...$asked];
    }
}
