<?php

use App\Models\Client;
use App\Models\Deal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipelines', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('pipeline_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->unsignedTinyInteger('chance'); // percent of the deals here that are won
            $t->unsignedSmallInteger('position')->default(0);
            $t->unsignedSmallInteger('cold_days')->nullable(); // days without any contact until somebody is warned
            $t->string('todo')->nullable(); // planned by itself when a deal arrives here
            $t->unsignedSmallInteger('todo_days')->nullable();
            $t->boolean('on_quote')->default(false); // deals come here when their quotation is sent
            $t->timestamps();
        });
        Schema::create('deals', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pipeline_id')->constrained()->restrictOnDelete();
            $t->foreignId('pipeline_stage_id')->constrained()->restrictOnDelete();
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 10)->default('open')->index();
            $t->char('currency', 3);
            $t->unsignedBigInteger('value')->default(0);
            $t->date('expected_on')->nullable();
            $t->string('source', 20)->default('manual');
            $t->dateTime('stage_since');
            $t->dateTime('cold_told_at')->nullable();
            $t->dateTime('closed_at')->nullable()->index();
            $t->string('lost_reason', 30)->nullable();
            $t->string('lost_note')->nullable();
            $t->text('notes')->nullable();
            $t->json('custom')->nullable();
            $t->timestamps();
        });
        // Where a deal has been, and since when. The report counts from this.
        Schema::create('deal_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pipeline_stage_id')->nullable()->constrained()->nullOnDelete();
            $t->string('result', 10)->nullable(); // won or lost, when it left the stages
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('moved_at')->index();
        });

        Schema::create('tags', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('color', 20)->default('blue');
            $t->timestamps();
        });
        Schema::create('taggables', function (Blueprint $t) {
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->morphs('taggable');
            $t->primary(['tag_id', 'taggable_type', 'taggable_id']);
        });
        Schema::create('custom_fields', function (Blueprint $t) {
            $t->id();
            $t->string('on', 20); // lead, client or deal
            $t->string('key', 40);
            $t->string('label', 60);
            $t->string('type', 20);
            $t->json('options')->nullable();
            $t->boolean('required')->default(false);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['on', 'key']);
        });
        Schema::create('segments', function (Blueprint $t) {
            $t->id();
            $t->string('on', 20);
            $t->string('name', 100);
            $t->json('rules');
            $t->string('match', 5)->default('all');
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // only for this person; empty is for everybody
            $t->timestamps();
        });
        // Two records that look alike but are not the same.
        Schema::create('not_duplicates', function (Blueprint $t) {
            $t->string('on', 20);
            $t->unsignedBigInteger('a');
            $t->unsignedBigInteger('b');
            $t->primary(['on', 'a', 'b']);
        });

        Schema::table('leads', fn (Blueprint $t) => $t->json('custom')->nullable());
        Schema::table('clients', function (Blueprint $t) {
            $t->string('source', 20)->nullable();
            $t->json('custom')->nullable();
        });
        Schema::table('contacts', fn (Blueprint $t) => $t->boolean('is_primary')->default(false));
        Schema::table('quotations', fn (Blueprint $t) => $t->foreignId('deal_id')->nullable()->after('lead_id')->constrained()->nullOnDelete());
        Schema::table('sales_activities', fn (Blueprint $t) => $t->foreignId('deal_id')->nullable()->after('lead_id')->constrained()->cascadeOnDelete());

        $pipeline = DB::table('pipelines')->insertGetId(['name' => 'Sales', 'created_at' => now(), 'updated_at' => now()]);
        $stages = [];

        foreach ([['Needs', 20, 14, 'Call to learn what they need', 2, false], ['Demo', 40, 14, null, null, false], ['Proposal', 60, 10, 'Ask what they think of the quotation', 3, true], ['Negotiation', 80, 10, null, null, false]] as $i => [$name, $chance, $cold, $todo, $days, $quote]) {
            $stages[$name] = DB::table('pipeline_stages')->insertGetId(['pipeline_id' => $pipeline, 'name' => $name, 'chance' => $chance, 'position' => $i, 'cold_days' => $cold, 'todo' => $todo, 'todo_days' => $days, 'on_quote' => $quote, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->leadsToDeals($pipeline, $stages);
        Schema::table('quotations', fn (Blueprint $t) => $t->dropConstrainedForeignId('lead_id'));

        if (Role::exists()) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Permission::findOrCreate('crm.admin');
            Role::with('permissions')->whereIn('name', ['Admin', 'Manager'])->get()->each(fn ($r) => $r->givePermissionTo(['crm.admin']));
        }
    }

    /** A lead was a person and the work at once. From the moment that there is an offer, the work becomes a deal. */
    private function leadsToDeals(int $pipeline, array $stages): void
    {
        $leads = DB::table('leads')->where(fn ($q) => $q->whereIn('status', ['won', 'proposal'])->orWhereIn('id', DB::table('quotations')->whereNotNull('lead_id')->select('lead_id')))->orderBy('id')->get();

        foreach ($leads as $l) {
            $client = $l->client_id;

            if (! $client) {
                $same = DB::table('clients')->where('email', $l->email)->value('id');
                $client = $same ?? DB::table('clients')->insertGetId(['name' => $l->organization ?: $l->name, 'email' => $l->email, 'phone' => $l->phone, 'owner_id' => $l->owner_id, 'status' => 'prospect', 'source' => $l->source, 'created_at' => $l->created_at, 'updated_at' => now()]);
            }

            $contact = DB::table('contacts')->where('client_id', $client)->where('email', $l->email)->value('id')
                ?? DB::table('contacts')->insertGetId(['client_id' => $client, 'name' => $l->name, 'email' => $l->email, 'phone' => $l->phone, 'created_at' => now(), 'updated_at' => now()]);
            $quotes = DB::table('quotations')->where('lead_id', $l->id)->get();
            $offered = $l->status === 'proposal' || $quotes->contains(fn ($q) => $q->status !== 'draft');
            $status = in_array($l->status, ['won', 'lost'], true) ? $l->status : 'open';
            $stage = $stages[$offered || $status === 'won' ? 'Proposal' : 'Needs'];
            $since = $status === 'open' ? $l->updated_at : ($l->closed_at ?? $l->updated_at);
            $deal = DB::table('deals')->insertGetId([
                'title' => $quotes->last()->title ?? ($l->service ?: 'Work for '.($l->organization ?: $l->name)), 'client_id' => $client, 'contact_id' => $contact, 'lead_id' => $l->id, 'pipeline_id' => $pipeline, 'pipeline_stage_id' => $stage,
                'owner_id' => $l->owner_id, 'status' => $status, 'currency' => 'TZS', 'value' => $l->value, 'expected_on' => $l->expected_on, 'source' => $l->source, 'stage_since' => $since ?? now(), 'closed_at' => $status === 'open' ? null : $since,
                'lost_reason' => $l->lost_reason, 'lost_note' => $l->lost_note, 'created_at' => $l->created_at, 'updated_at' => now(),
            ]);
            DB::table('deal_moves')->insert(['deal_id' => $deal, 'pipeline_stage_id' => $stage, 'moved_at' => $l->created_at ?? now()]);
            $status !== 'open' && DB::table('deal_moves')->insert(['deal_id' => $deal, 'pipeline_stage_id' => $stage, 'result' => $status, 'moved_at' => $since ?? now()]);
            DB::table('quotations')->where('lead_id', $l->id)->update(['deal_id' => $deal]);
            DB::table('quotations')->where('lead_id', $l->id)->whereNull('client_id')->update(['client_id' => $client]);
            DB::table('sales_activities')->where('lead_id', $l->id)->update(['client_id' => $client, 'deal_id' => $deal]);
            DB::table('leads')->where('id', $l->id)->update(['status' => 'converted', 'client_id' => $client, 'closed_at' => $since ?? now(), 'lost_reason' => null, 'lost_note' => null]);
        }
    }

    /** The tables go. Clients that came out of leads stay clients. */
    public function down(): void
    {
        Schema::table('quotations', fn (Blueprint $t) => $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete());
        DB::statement('UPDATE quotations q JOIN deals d ON d.id = q.deal_id SET q.lead_id = d.lead_id');
        DB::statement("UPDATE leads l JOIN deals d ON d.lead_id = l.id SET l.status = IF(d.status = 'open', 'proposal', d.status), l.closed_at = d.closed_at, l.lost_reason = d.lost_reason, l.lost_note = d.lost_note, l.value = d.value");
        DB::table('leads')->where('status', 'converted')->update(['status' => 'won']);
        DB::table('clients')->where('status', 'prospect')->update(['status' => 'active']);
        DB::table('attachments')->where('attachable_type', Deal::class)->delete();
        DB::table('activities')->whereIn('subject_type', [Deal::class, Client::class])->delete();
        Schema::table('sales_activities', fn (Blueprint $t) => $t->dropConstrainedForeignId('deal_id'));
        Schema::table('quotations', fn (Blueprint $t) => $t->dropConstrainedForeignId('deal_id'));
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn('is_primary'));
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn(['source', 'custom']));
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('custom'));

        foreach (['not_duplicates', 'segments', 'custom_fields', 'taggables', 'tags', 'deal_moves', 'deals', 'pipeline_stages', 'pipelines'] as $table) {
            Schema::drop($table);
        }

        Permission::where('name', 'crm.admin')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
