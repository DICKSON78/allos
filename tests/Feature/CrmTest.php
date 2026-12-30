<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\SalesActivity;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\DuplicateService;
use App\Services\SalesService;
use App\Support\Segments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = $this->person('Manager');
        $this->actingAs($this->seller);
        $this->client = Client::create(['name' => 'Helix Ltd', 'email' => 'info@helix.test', 'status' => 'prospect', 'owner_id' => $this->seller->id]);
    }

    private function deal(array $data = []): Deal
    {
        return app(SalesService::class)->create(['title' => 'Portal', 'client_id' => $this->client->id, 'owner_id' => $this->seller->id, 'currency' => 'TZS', 'value' => 1000000, ...$data]);
    }

    private function csv(string $text): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('list.csv', $text);
    }

    public function test_a_lead_becomes_a_client_a_person_and_a_deal(): void
    {
        $lead = Lead::create(['name' => 'Asha Juma', 'email' => 'asha@helix.test', 'organization' => 'Helix', 'status' => 'qualified', 'owner_id' => $this->seller->id, 'source' => 'referral', 'custom' => ['region' => 'Dar', 'size' => 'x']]);
        CustomField::create(['on' => 'client', 'key' => 'region', 'label' => 'Region', 'type' => 'text']);
        $lead->addTags(['School', ' school ', 'Dar']);
        $this->post('/office/follow-ups', ['lead_id' => $lead->id, 'type' => 'whatsapp', 'subject' => 'Said hello', 'done' => true])->assertSessionHasNoErrors();

        // To a client that is there already.
        $this->post("/office/leads/{$lead->id}/convert", ['client_id' => $this->client->id, 'deal' => true, 'title' => 'School system', 'currency' => 'USD', 'value' => '1,200.50', 'expected_on' => today()->addMonth()->toDateString()])->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $this->assertSame([$this->client->id, 120050, 'USD', 'referral', 'Needs', $lead->id], [$deal->client_id, $deal->value, $deal->currency, $deal->source, $deal->stage->name, $deal->lead_id]);
        $this->assertSame(['Asha Juma', true], [$deal->contact->name, $deal->contact->is_primary]);
        $this->assertSame(['Dar', 'School'], $deal->tags->pluck('name')->all());
        $this->assertSame([$deal->id, $this->client->id], array_values(SalesActivity::firstWhere('subject', 'Said hello')->only('deal_id', 'client_id')));
        // The first stage plans its own follow-up.
        $this->assertSame(1, $deal->contacts()->whereNull('done_at')->where('subject', 'Call to learn what they need')->count());

        // Or to a new one, with what the lead said about itself.
        $other = Lead::create(['name' => 'Juma', 'email' => 'j@new.test', 'status' => 'new', 'custom' => ['region' => 'Dodoma', 'size' => 'x']]);
        $this->post("/office/leads/{$other->id}/convert", ['client_name' => 'New School'])->assertSessionHasNoErrors();
        $new = Client::firstWhere('name', 'New School');
        $this->assertSame([['region' => 'Dodoma'], 'prospect', 1, $this->seller->id], [$new->custom, $new->status, $new->contacts()->count(), $new->owner_id]);
        $this->assertSame(1, Deal::count());
    }

    public function test_deals_move_close_and_open_again(): void
    {
        $colleague = $this->person('Manager');
        $contact = $this->client->contacts()->create(['name' => 'Ali']);
        $stranger = Client::create(['name' => 'Else'])->contacts()->create(['name' => 'Zed']);
        $form = ['title' => 'App', 'client_id' => $this->client->id, 'contact_id' => $contact->id, 'currency' => 'TZS', 'value' => '2,000,000', 'owner_id' => $colleague->id, 'source' => 'tender'];
        $this->post('/office/deals', [...$form, 'contact_id' => $stranger->id])->assertSessionHasErrors('contact_id');
        $this->post('/office/deals', $form)->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $this->assertSame(1, $colleague->notifications()->count());
        [$needs, $demo, $proposal] = Pipeline::sole()->stages->all();

        $url = "/office/deals/{$deal->id}";
        $this->post("{$url}/move", ['to' => $demo->id])->assertSessionHasNoErrors();
        $this->post("{$url}/move", ['to' => 'lost'])->assertSessionHasErrors('lost_reason');
        $this->post("{$url}/move", ['to' => 9999])->assertSessionHasErrors('to');
        $this->post("{$url}/move", ['to' => 'lost', 'lost_reason' => 'budget'])->assertSessionHasErrors('lost_reason');
        $this->post("{$url}/move", ['to' => 'lost', 'lost_reason' => 'no_budget'])->assertSessionHasNoErrors();
        $this->assertSame(['lost', 'no_budget'], [$deal->refresh()->status, $deal->lost_reason]);
        $this->post("{$url}/move", ['to' => $needs->id]);
        $this->assertSame(['open', null, null], [$deal->refresh()->status, $deal->lost_reason, $deal->closed_at]);
        // The step of the stage is still planned, so it does not come twice.
        $this->assertSame(1, $deal->contacts()->where('subject', $needs->todo)->count());
        $this->post("{$url}/move", ['to' => 'won']);
        $this->post("{$url}/move", ['to' => 'won']);
        $this->assertSame(['won', 'active'], [$deal->refresh()->status, $this->client->refresh()->status]);
        $this->assertSame([null, null, 'lost', null, 'won'], $deal->moves()->orderBy('id')->pluck('result')->all());
        $this->assertSame(1, $colleague->notifications()->where('data', 'like', '%Deal won%')->count());

        $this->put($url, [...$form, 'title' => 'App 2', 'value' => '5'])->assertSessionHasNoErrors();
        $this->assertSame(['App 2', 'won'], [$deal->refresh()->title, $deal->status]);
        $this->get($url)->assertInertia(fn ($p) => $p->component('office/deals/show')->has('stages', 4));
        $this->get('/office/deals')->assertInertia(fn ($p) => $p->has('deals', 1)->has('stages', 4));
        $this->get('/office/deals/export')->assertOk();
        $this->delete($url)->assertRedirect('/office/deals');
        $this->assertSame([0, 0], [Deal::count(), SalesActivity::count()]);
    }

    public function test_cold_deals_are_found_and_told_once_a_week(): void
    {
        $quiet = $this->deal();
        $busy = $this->deal(['title' => 'Busy']);
        DB::table('sales_activities')->delete();
        $this->travel(15)->days();
        SalesActivity::create(['deal_id' => $busy->id, 'client_id' => $this->client->id, 'type' => 'call', 'subject' => 'x', 'done_at' => now(), 'owner_id' => $this->seller->id]);
        $this->assertSame([$quiet->id], Deal::cold()->pluck('id')->all());
        $this->get('/office/crm')->assertInertia(fn ($p) => $p->component('office/crm/overview')->where('tiles.cold', 1)->where('tiles.open', 2000000)->where('tiles.likely', 400000)->has('cold', 1)->has('forecast', 7)->where('forecast.0.all', 2000000));
        $count = fn () => $this->seller->notifications()->where('data', 'like', '%getting cold%')->count();
        app(SalesService::class)->warnCold();
        app(SalesService::class)->warnCold();
        $this->assertSame(1, $count());
        $this->travel(8)->days();
        app(SalesService::class)->warnCold();
        $this->assertSame(2, $count());
    }

    public function test_segments_answer_questions_about_records(): void
    {
        $this->post('/office/crm/setup/fields', ['on' => 'client', 'label' => 'Number of pupils', 'type' => 'number'])->assertSessionHasNoErrors();
        $this->post('/office/crm/setup/fields', ['on' => 'client', 'label' => 'Kind', 'type' => 'choice', 'options' => ''])->assertSessionHasErrors('options');
        $this->post('/office/crm/setup/fields', ['on' => 'client', 'label' => 'Kind', 'type' => 'choice', 'options' => "School\nClinic\nSchool\n"])->assertSessionHasNoErrors();
        $this->post('/office/crm/setup/fields', ['on' => 'client', 'label' => 'Uses Helix', 'type' => 'yes_no'])->assertSessionHasNoErrors();
        $this->assertSame(['School', 'Clinic'], CustomField::firstWhere('key', 'kind')->options);
        $this->post('/office/clients', ['name' => 'Bad', 'custom_kind' => 'Bank'])->assertSessionHasErrors('custom_kind');
        $this->post('/office/clients', ['name' => 'Big School', 'industry' => 'Education', 'custom_number_of_pupils' => '1500', 'custom_kind' => 'School', 'custom_uses_helix' => true])->assertSessionHasNoErrors();
        $this->post('/office/clients', ['name' => 'Small Clinic', 'industry' => 'Health 100%', 'custom_number_of_pupils' => '90', 'custom_kind' => 'Clinic'])->assertSessionHasNoErrors();
        $big = Client::firstWhere('name', 'Big School');
        $this->assertEquals(['number_of_pupils' => 1500, 'kind' => 'School', 'uses_helix' => 1], $big->custom);
        $this->post("/office/crm/tags/client/{$big->id}", ['name' => 'vip'])->assertSessionHasNoErrors();
        $vip = Tag::sole();
        SalesActivity::create(['client_id' => $big->id, 'type' => 'call', 'subject' => 'x', 'done_at' => now()->subDays(10), 'owner_id' => $this->seller->id]);

        $find = fn (array $rules, string $match = 'all') => Segments::apply(Client::query(), 'client', Segments::clean('client', $rules), $match)->orderBy('id')->pluck('name')->all();
        $r = fn ($field, $op, $value = null) => compact('field', 'op', 'value');
        $this->assertSame(['Big School'], $find([$r('custom_number_of_pupils', 'more', 100)]), 'Numbers are compared as numbers.');
        $this->assertSame(['Helix Ltd', 'Small Clinic'], $find([$r('custom_uses_helix', 'no')]));
        $this->assertSame(['Big School'], $find([$r('custom_uses_helix', 'yes'), $r('custom_kind', 'is', 'School')]));
        $this->assertSame(['Small Clinic'], $find([$r('industry', 'contains', '100%')]));
        $this->assertSame([], $find([$r('industry', 'contains', '_')]));
        $this->assertSame(['Helix Ltd'], $find([$r('industry', 'empty')]));
        $this->assertSame(['Big School'], $find([$r('tag', 'is', $vip->id)]));
        $this->assertSame(['Helix Ltd', 'Small Clinic'], $find([$r('tag', 'is_not', $vip->id)]));
        $this->assertSame(['Helix Ltd', 'Small Clinic'], $find([$r('contact', 'older_than', 30)]), 'Never contacted counts as long ago.');
        $this->assertSame(['Big School'], $find([$r('contact', 'within', 30)]));
        $this->assertSame(['Big School', 'Small Clinic'], $find([$r('tag', 'is', $vip->id), $r('custom_kind', 'is', 'Clinic')], 'any'));
        $this->assertSame([], $find([$r('won_deals', 'more', 0)]));

        // Every field with every question gives valid SQL.
        foreach (array_keys(Segments::ON) as $on) {
            foreach (Segments::describe($on) as $f) {
                foreach ($f['ops'] as $op) {
                    $value = isset($f['options']) ? ($f['options'][0]['id'] ?? null) : ($f['type'] === 'date' && in_array($op, ['before', 'after'], true) ? '2026-01-01' : 5);
                    $value === null || Segments::apply(Segments::ON[$on]::query(), $on, Segments::clean($on, [$r($f['key'], $op, $value)]))->count();
                }
            }
        }

        foreach ([[$r('name; drop', 'is', 1)], [$r('name', 'more', 1)], [$r('owner', 'is', 999999)], [$r('created', 'before', 'yesterday')], [$r('industry', 'contains', '')], ['x'], [$r('industry', 'contains', ['a'])]] as $bad) {
            $this->post('/office/crm/segments', ['on' => 'client', 'name' => 'Bad', 'match' => 'all', 'rules' => $bad])->assertSessionHasErrors('rules');
        }

        // Saved ones are private, or for everybody.
        $data = ['on' => 'client', 'name' => 'Schools', 'match' => 'all', 'rules' => [$r('custom_kind', 'is', 'School')], 'shared' => true];
        $this->post('/office/crm/segments', $data)->assertSessionHasNoErrors();
        $segment = Segment::sole();
        $this->assertNull($segment->user_id);
        $this->get("/office/clients?segment={$segment->id}")->assertInertia(fn ($p) => $p->has('clients.data', 1)->where('clients.data.0.name', 'Big School')->where('segments.segment', $segment->id));
        $this->get('/office/clients?rules='.urlencode(json_encode([$r('custom_kind', 'is', 'Clinic')])))->assertInertia(fn ($p) => $p->has('clients.data', 1));
        $sales = $this->person();
        $sales->givePermissionTo('crm.manage');
        $this->actingAs($sales)->delete("/office/crm/segments/{$segment->id}")->assertForbidden();
        $this->post('/office/crm/segments', $data)->assertSessionHasNoErrors();
        $this->assertSame($sales->id, Segment::latest('id')->first()->user_id, 'Only those who set up sales share one.');
        $this->get('/office/crm/setup')->assertForbidden();
        $this->get('/office/crm/duplicates')->assertForbidden();

        // A field that goes takes its answers with it, and nobody fits a question about it.
        $this->actingAs($this->seller)->delete('/office/crm/setup/fields/'.CustomField::firstWhere('key', 'kind')->id)->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('kind', $big->refresh()->custom);
        $this->get("/office/clients?segment={$segment->id}")->assertInertia(fn ($p) => $p->has('clients.data', 0));
    }

    public function test_duplicates_are_found_and_put_together(): void
    {
        Storage::fake('local');
        $twin = Client::create(['name' => 'HELIX Limited', 'phone' => '0712 345 678', 'email' => 'other@helix.test', 'tax_id' => '123', 'custom' => ['a' => 1], 'notes' => 'Old notes']);
        $third = Client::create(['name' => 'Third', 'phone' => '+255 712 345 678']);
        $a = $this->client->contacts()->create(['name' => 'Asha', 'email' => 'asha@helix.test', 'is_primary' => true]);
        $b = $twin->contacts()->create(['name' => 'Asha J', 'email' => 'ASHA@helix.test', 'phone' => '0700', 'is_primary' => true]);
        $twin->contacts()->create(['name' => 'Boss', 'is_primary' => true]);
        $deal = $this->deal(['client_id' => $twin->id, 'contact_id' => $b->id]);
        $twin->addTags(['vip']);
        $file = $twin->attach(UploadedFile::fake()->create('a.pdf', 2), $this->seller->id);
        Invoice::create(['number' => 'INV-1', 'client_id' => $twin->id, 'issued_on' => today(), 'due_on' => today(), 'currency' => 'TZS', 'tax_basis_points' => 0, 'subtotal' => 1, 'tax' => 0, 'total' => 1, 'status' => 'sent']);

        $groups = app(DuplicateService::class)->find('client');
        $this->assertEqualsCanonicalizing([[$this->client->id, $twin->id], [$twin->id, $third->id]], array_column($groups, 'ids'));
        $this->get('/office/crm/duplicates')->assertInertia(fn ($p) => $p->where('total', 2));
        $this->post('/office/crm/duplicates/different', ['on' => 'client', 'ids' => [$third->id, $twin->id]])->assertSessionHasNoErrors();
        $this->assertCount(1, app(DuplicateService::class)->find('client'));

        $this->post('/office/crm/duplicates/merge', ['on' => 'client', 'keep' => $this->client->id, 'gone' => $this->client->id])->assertSessionHasErrors('gone');
        $this->post('/office/crm/duplicates/merge', ['on' => 'client', 'keep' => $this->client->id, 'gone' => $twin->id])->assertSessionHasNoErrors();
        $this->assertNull(Client::find($twin->id));
        $kept = $this->client->refresh();
        $this->assertSame(['Helix Ltd', 'info@helix.test', '0712 345 678', '123', 'active', ['a' => 1], 'Old notes'], array_values($kept->only('name', 'email', 'phone', 'tax_id', 'status', 'custom', 'notes')));
        $this->assertSame([$kept->id, $a->id, '0700'], [$deal->refresh()->client_id, $deal->contact_id, $a->refresh()->phone]);
        $this->assertSame([2, 1, 1, 1, 1], [$kept->contacts()->count(), $kept->contacts()->where('is_primary', true)->count(), $kept->invoices()->count(), $kept->tags()->count(), $kept->attachments()->count()]);
        Storage::disk('local')->assertExists($file->path);

        $one = Lead::create(['name' => 'Asha', 'email' => 'l@x.test', 'status' => 'new']);
        $two = Lead::create(['name' => 'Asha', 'email' => 'L@x.test', 'organization' => 'Org', 'status' => 'contacted']);
        $this->post('/office/crm/duplicates/merge', ['on' => 'lead', 'keep' => $one->id, 'gone' => $two->id])->assertSessionHasNoErrors();
        $this->assertSame('Org', Lead::sole()->organization);
    }

    /** A new table with a client in it would lose its rows, or stop the merge. */
    public function test_merging_knows_every_table_with_a_client_or_a_lead(): void
    {
        $tables = fn (string $column) => DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())->where('column_name', $column)->pluck('table_name')->map(strval(...))->sort()->values()->all();
        $this->assertSame(DuplicateService::CLIENT_TABLES, $tables('client_id'));
        // Departments have a lead too, but that is a person of ours.
        $this->assertSame(DuplicateService::LEAD_TABLES, array_values(array_diff($tables('lead_id'), ['departments'])));
    }

    public function test_clients_come_in_and_go_out_as_a_table(): void
    {
        CustomField::create(['on' => 'client', 'key' => 'region', 'label' => 'Region', 'type' => 'choice', 'options' => ['Dar', 'Mwanza'], 'required' => true]);
        $this->get('/office/clients/import-template')->assertOk();
        $head = "name,email,phone,status,tags,region,contact_name,contact_email\n";
        $this->post('/office/clients/import', ['file' => $this->csv($head."A,a@x.test,,,,,,\nB,b@x.test,,,,Arusha,,")])->assertSessionHasErrors('file');
        $this->assertSame(1, Client::count());
        $file = fn () => $this->csv($head."A,a@x.test,0711,Prospect,\"school, dar\",Dar,Asha,asha@x.test\nHelix Ltd,,0722,,vip,,,\nB,,,,,,,");
        $this->post('/office/clients/import', ['file' => $file()])->assertSessionHasNoErrors();
        $a = Client::firstWhere('name', 'A');
        $this->assertSame(['prospect', ['region' => 'Dar'], ['dar', 'school'], 'Asha'], [$a->status, $a->custom, $a->tags->pluck('name')->all(), $a->contacts()->sole()->name]);
        $this->assertSame([3, null], [Client::count(), $this->client->refresh()->phone]);
        $this->post('/office/clients/import', ['file' => $file(), 'update' => true])->assertSessionHasNoErrors();
        $this->assertSame([3, '0722', 'info@helix.test', 1], [Client::count(), $this->client->refresh()->phone, $this->client->email, Contact::count()]);
        $this->assertStringContainsString('Region', $this->get('/office/clients/export')->streamedContent());
        $this->get('/office/contacts?search=ash')->assertInertia(fn ($p) => $p->component('office/clients/contacts')->has('contacts.data', 1));
    }

    public function test_the_history_of_a_client_shows_only_what_a_person_may_read(): void
    {
        $deal = $this->deal();
        $this->post('/office/follow-ups', ['deal_id' => $deal->id, 'type' => 'note', 'subject' => 'Likes blue', 'done' => true])->assertSessionHasNoErrors();
        Contract::create(['number' => 'CON-1', 'token' => str_repeat('a', 48), 'client_id' => $this->client->id, 'type' => 'service', 'title' => 'Care', 'body' => 'x', 'currency' => 'TZS', 'starts_on' => today(), 'status' => 'active', 'sent_at' => now(), 'decided_at' => now(), 'decided_name' => 'Asha']);
        Invoice::create(['number' => 'INV-1', 'client_id' => $this->client->id, 'issued_on' => today(), 'due_on' => today(), 'currency' => 'TZS', 'tax_basis_points' => 0, 'subtotal' => 1, 'tax' => 0, 'total' => 1, 'status' => 'sent']);
        Ticket::create(['number' => 'TIC-1', 'token' => str_repeat('b', 40), 'client_id' => $this->client->id, 'subject' => 'Broken', 'name' => 'Asha', 'channel' => 'phone', 'respond_minutes' => 60, 'resolve_minutes' => 60, 'respond_by' => now()->addHour(), 'resolve_by' => now()->addDay()]);
        $url = "/office/clients/{$this->client->id}/history";
        $kinds = fn () => collect($this->getJson($url)->assertOk()->json('items'))->pluck('kind')->unique()->sort()->values()->all();
        $this->assertSame(['contact', 'contract', 'deal', 'ticket'], $kinds());
        $this->getJson("{$url}?kind=invoice")->assertJsonCount(0, 'items');
        $sales = $this->person();
        $sales->givePermissionTo('crm.manage');
        $this->actingAs($sales);
        $this->assertSame(['contact', 'deal'], $kinds());
        $this->actingAs($this->person('Admin'));
        $this->assertSame(['contact', 'contract', 'deal', 'invoice', 'ticket'], $kinds());

        // Pages follow each other without gaps, also when much has the same time.
        foreach (range(1, 70) as $i) {
            SalesActivity::create(['client_id' => $this->client->id, 'type' => 'call', 'subject' => "Call {$i}", 'done_at' => now()->subDays(2)->subMinutes(intdiv($i, 5)), 'owner_id' => $this->seller->id]);
        }

        [$seen, $before] = [[], null];

        do {
            $page = $this->getJson("{$url}?kind=contact".($before ? '&before='.urlencode($before) : ''))->json();
            $seen = [...$seen, ...array_column($page['items'], 'title')];
            $before = $page['next'];
        } while ($before);

        $this->assertCount(71, $seen);
        $this->assertCount(71, array_unique($seen));
        $this->get("/office/clients/{$this->client->id}")->assertInertia(fn ($p) => $p->has('history.items')->has('deals', 1));
        $this->actingAs($this->person())->getJson($url)->assertForbidden();
    }

    public function test_pipelines_and_stages_are_set_up_without_losing_deals(): void
    {
        $deal = $this->deal();
        $first = $deal->pipeline;
        $this->delete("/office/crm/setup/pipelines/{$first->id}")->assertSessionHasErrors('pipeline');
        $this->post('/office/crm/setup/pipelines', ['name' => 'Renewals'])->assertSessionHasNoErrors();
        $second = Pipeline::latest('id')->first();
        $this->assertCount(2, $second->stages);
        $this->delete("/office/crm/setup/pipelines/{$first->id}")->assertSessionHasErrors('pipeline');
        $this->put("/office/crm/setup/pipelines/{$first->id}", ['name' => 'Sales', 'active' => false])->assertSessionHasErrors('active');
        $this->delete("/office/crm/setup/stages/{$deal->pipeline_stage_id}")->assertSessionHasErrors('stage');

        $this->post("/office/crm/setup/pipelines/{$second->id}/stages", ['name' => 'Signed offer', 'chance' => 90, 'on_quote' => true, 'todo' => 'Call', 'todo_days' => 1])->assertSessionHasNoErrors();
        $last = PipelineStage::latest('id')->first();
        $this->assertSame(1, $second->stages()->where('on_quote', true)->count());
        $this->post("/office/crm/setup/stages/{$last->id}/move", ['by' => -1])->assertSessionHasNoErrors();
        $this->assertSame(['First talk', 'Signed offer', 'Proposal'], $second->refresh()->stages->pluck('name')->all());
        $this->put("/office/crm/setup/stages/{$last->id}", ['name' => 'Offer', 'chance' => 101])->assertSessionHasErrors('chance');

        // A deal may change to another pipeline.
        $this->post("/office/deals/{$deal->id}/move", ['to' => $last->id])->assertSessionHasNoErrors();
        $this->assertSame([$second->id, $last->id], [$deal->refresh()->pipeline_id, $deal->pipeline_stage_id]);
        $this->get('/office/crm/setup')->assertInertia(fn ($p) => $p->component('office/crm/setup')->has('pipelines', 2));
        $this->put("/office/crm/setup/pipelines/{$first->id}", ['name' => 'Sales', 'active' => false])->assertSessionHasNoErrors();
        $this->get('/office/deals')->assertInertia(fn ($p) => $p->where('pipeline', $second->id)->has('deals', 1));

        $deal->addTags(['one']);
        $tag = Tag::sole();
        $this->put("/office/crm/setup/tags/{$tag->id}", ['name' => 'Two', 'color' => 'green'])->assertSessionHasNoErrors();
        $this->delete("/office/crm/tags/deal/{$deal->id}/{$tag->id}");
        $this->assertSame(0, $deal->tags()->count());
        $this->post("/office/crm/tags/user/{$this->seller->id}", ['name' => 'x'])->assertNotFound();
    }
}
