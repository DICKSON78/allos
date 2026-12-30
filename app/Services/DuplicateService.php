<?php

namespace App\Services;

use App\Http\Controllers\Office\AttachmentController;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Lead;
use App\Support\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Finds clients and leads that were entered twice, and puts them together. */
class DuplicateService
{
    /** Every table that belongs to a client. A test compares this with the database. */
    public const CLIENT_TABLES = ['campaign_recipients', 'contacts', 'contracts', 'crm_emails', 'deals', 'invoices', 'leads', 'projects', 'quotations', 'recurring_invoices', 'sales_activities', 'tickets'];

    public const LEAD_TABLES = ['campaign_recipients', 'crm_emails', 'deals', 'sales_activities', 'sequence_runs'];

    /** @return list<array{why: string, ids: list<int>}> */
    public function find(string $on): array
    {
        [$rows, $emails] = $on === 'client'
            ? [Client::get(['id', 'name', 'email', 'phone']), Contact::whereNotNull('email')->get(['client_id', 'email'])->map(fn ($c) => [$c->client_id, $c->email])]
            : [Lead::whereNotIn('status', ['converted'])->get(['id', 'name', 'organization', 'email', 'phone']), collect()];
        $keys = [];

        foreach ($rows as $r) {
            $r->email && $keys['email '.Str::lower($r->email)][] = $r->id;
            strlen($phone = self::digits($r->phone)) >= 7 && $keys["phone {$phone}"][] = $r->id;
            strlen($name = self::plain($on === 'client' ? $r->name : $r->name.' '.$r->organization)) >= 3 && $keys["name {$name}"][] = $r->id;
        }

        foreach ($emails as [$id, $email]) {
            $keys['email '.Str::lower($email)][] = $id;
        }

        $not = DB::table('not_duplicates')->where('on', $on)->get()->mapWithKeys(fn ($n) => ["{$n->a}-{$n->b}" => true]);
        $seen = $groups = [];

        foreach ($keys as $key => $ids) {
            $ids = array_values(array_unique($ids));
            sort($ids);
            $pairs = collect($ids)->crossJoin($ids)->filter(fn ($p) => $p[0] < $p[1] && ! isset($not["{$p[0]}-{$p[1]}"]));
            $ids = $pairs->flatten()->unique()->sort()->values()->all();

            if ($ids && ! isset($seen[$id = implode('-', $ids)])) {
                $seen[$id] = true;
                $groups[] = ['why' => Str::before($key, ' '), 'ids' => $ids];
            }
        }

        return $groups;
    }

    /** @param list<int> $ids */
    public function different(string $on, array $ids): void
    {
        sort($ids);
        DB::table('not_duplicates')->insertOrIgnore(collect($ids)->crossJoin($ids)->filter(fn ($p) => $p[0] < $p[1])->map(fn ($p) => ['on' => $on, 'a' => $p[0], 'b' => $p[1]])->values()->all());
    }

    /** Everything of the second goes to the first, which only takes over what it did not know itself. */
    public function merge(Client|Lead $keep, Client|Lead $gone): void
    {
        abort_if($keep::class !== $gone::class || $keep->is($gone), 422, 'Choose two different records of the same kind.');

        DB::transaction(function () use ($keep, $gone) {
            $client = $keep instanceof Client;
            $keep = $keep::lockForUpdate()->findOrFail($keep->id);
            $gone = $gone::lockForUpdate()->findOrFail($gone->id);
            abort_if(! $client && ($keep->status === 'converted' || $gone->status === 'converted'), 422, 'A converted lead belongs to its client.');

            if ($client) {
                $this->contacts($keep, $gone);
            }

            foreach ($client ? self::CLIENT_TABLES : self::LEAD_TABLES as $table) {
                DB::table($table)->where($client ? 'client_id' : 'lead_id', $gone->id)->update([$client ? 'client_id' : 'lead_id' => $keep->id]);
            }

            Attachment::where('attachable_type', $keep::class)->where('attachable_id', $gone->id)->update(['attachable_id' => $keep->id]);
            $gone->activities()->update(['subject_id' => $keep->id]);
            $keep->tags()->syncWithoutDetaching($gone->tags()->pluck('tags.id')->all());
            $this->fill($keep, $gone);
            DB::table('not_duplicates')->where('on', $client ? 'client' : 'lead')->where(fn ($q) => $q->where('a', $gone->id)->orWhere('b', $gone->id))->delete();
            AttachmentController::purge($gone);
            $gone->delete();
            $keep->record("put {$gone->name} (no. {$gone->id}) together with this one");
            AuditLog::write('merged', class_basename($keep), $keep->id, $keep->name, ['from' => [$gone->name, $keep->name]]);
        });
    }

    /** The same person is not kept twice. Their tickets and deals follow. */
    private function contacts(Client $keep, Client $gone): void
    {
        $known = $keep->contacts()->whereNotNull('email')->get()->keyBy(fn ($c) => Str::lower($c->email));

        foreach ($gone->contacts()->get() as $c) {
            if ($c->email && ($same = $known[Str::lower($c->email)] ?? null)) {
                foreach (['tickets', 'deals', 'crm_emails', 'sequence_runs', 'campaign_recipients'] as $table) {
                    DB::table($table)->where('contact_id', $c->id)->update(['contact_id' => $same->id]);
                }

                $same->update(['phone' => $same->phone ?: $c->phone, 'position' => $same->position ?: $c->position]);
                $c->delete();
            } elseif ($c->is_primary && $keep->contacts()->where('is_primary', true)->exists()) {
                $c->update(['is_primary' => false]);
            }
        }
    }

    private function fill(Model $keep, Model $gone): void
    {
        foreach (['email', 'phone', 'address', 'tax_id', 'industry', 'website', 'owner_id', 'organization', 'service', 'message', 'expected_on', 'source'] as $field) {
            if (array_key_exists($field, $keep->getAttributes()) && blank($keep->{$field})) {
                $keep->{$field} = $gone->{$field};
            }
        }

        if (filled($gone->notes) && $gone->notes !== $keep->notes) {
            $keep->notes = trim("{$keep->notes}\n\n{$gone->notes}");
        }

        if ($keep instanceof Client && $gone->status === 'active') {
            $keep->status = 'active';
        }

        $keep->custom = [...($gone->custom ?? []), ...($keep->custom ?? [])] ?: null;
        $keep->save();
    }

    /** "+255 712 345 678" and "0712345678" are one number. */
    private static function digits(?string $phone): string
    {
        return substr(preg_replace('/\D/', '', (string) $phone), -9);
    }

    /** "Helix Ltd." and "HELIX Limited" are one name. */
    private static function plain(string $name): string
    {
        return preg_replace('/\b(ltd|limited|company|co|plc|inc|llc|group|the)\b|[^\pL\pN]/u', '', Str::lower($name)) ?? '';
    }
}
