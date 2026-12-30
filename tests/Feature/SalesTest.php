<?php

namespace Tests\Feature;

use App\Mail\QuotationMail;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\PriceItem;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SalesActivity;
use App\Models\SalesTarget;
use App\Models\Setting;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = $this->person('Manager');
        $this->actingAs($this->seller);
    }

    private function lead(array $data = []): Lead
    {
        return Lead::create(['name' => 'Asha Juma', 'email' => 'asha@example.com', 'organization' => 'Asha Ltd', 'value' => 5000000, 'owner_id' => $this->seller->id, 'status' => 'new', ...$data]);
    }

    private function deal(array $data = []): Deal
    {
        $client = Client::firstOrCreate(['name' => 'Asha Ltd'], ['email' => 'asha@example.com', 'status' => 'prospect']);

        return app(SalesService::class)->create(['title' => 'School system', 'client_id' => $client->id, 'owner_id' => $this->seller->id, 'currency' => 'TZS', 'value' => 5000000, ...$data]);
    }

    /** @return array{deal_id: int, client_id: int} */
    private function for(Deal $deal): array
    {
        return $deal->only('client_id') + ['deal_id' => $deal->id];
    }

    private function quotation(array $data = []): Quotation
    {
        $this->post('/office/quotations', [
            'title' => 'School system', 'issued_on' => today()->toDateString(), 'valid_until' => today()->addDays(30)->toDateString(), 'currency' => 'TZS', 'discount_percent' => '10', 'tax_percent' => '18',
            'items' => [['description' => 'Design', 'quantity' => 2, 'unit_price' => '500,000'], ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => '333']], ...$data,
        ])->assertSessionHasNoErrors();

        return Quotation::latest('id')->first();
    }

    private function asClient(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->flush();
    }

    public function test_leads_move_through_the_pipeline_with_reasons_and_history(): void
    {
        $other = $this->person('Manager');
        $this->post('/office/leads', ['name' => 'Neema', 'email' => 'n@x.test', 'source' => 'referral', 'status' => 'new', 'value' => '2,000,000', 'owner_id' => $other->id])->assertSessionHasNoErrors();
        $lead = Lead::sole();
        $this->assertSame(1, $other->notifications()->count());
        $this->post('/office/leads', ['name' => 'x', 'email' => 'x@x.test', 'status' => 'won'])->assertSessionHasErrors('status');

        $url = "/office/leads/{$lead->id}";
        $this->post("{$url}/move", ['status' => 'qualified'])->assertSessionHasNoErrors();
        $this->post("{$url}/move", ['status' => 'converted'])->assertSessionHasErrors('status');
        $this->post("{$url}/move", ['status' => 'lost'])->assertSessionHasErrors('lost_reason');
        $this->post("{$url}/move", ['status' => 'lost', 'lost_reason' => 'price', 'lost_note' => 'Too high'])->assertSessionHasNoErrors();
        $this->assertSame(['lost', 'price'], [$lead->refresh()->status, $lead->lost_reason]);
        $this->assertNotNull($lead->closed_at);
        $this->post("{$url}/move", ['status' => 'contacted']);
        $this->assertSame(['contacted', null, null], [$lead->refresh()->status, $lead->lost_reason, $lead->closed_at]);
        $this->post("{$url}/convert", ['deal' => true])->assertSessionHasErrors('title');
        $this->post("{$url}/convert")->assertSessionHasNoErrors();
        $this->assertSame(['converted', 'Neema', 'prospect'], [$lead->refresh()->status, $lead->client->name, $lead->client->status]);
        $this->post("{$url}/convert")->assertSessionHasErrors('client_id');
        $this->post("{$url}/move", ['status' => 'new'])->assertStatus(422);
        $this->delete($url)->assertSessionHasErrors('lead');
        $this->assertSame(1, Client::count());
        $this->get($url)->assertInertia(fn ($p) => $p->where('lead.name', 'Neema')->has('activities', 5));

        // Another lead of the same person is pointed out.
        $again = $this->lead(['email' => 'n@x.test']);
        $this->get("/office/leads/{$again->id}")->assertInertia(fn ($p) => $p->has('similar.leads', 1)->has('similar.clients', 1));
        $this->delete("/office/leads/{$again->id}")->assertRedirect('/office/leads');
        $this->assertSame(1, Lead::count());
    }

    public function test_follow_ups_are_planned_done_and_reminded(): void
    {
        $lead = $this->lead();
        $data = ['lead_id' => $lead->id, 'type' => 'call', 'subject' => 'First call'];
        $this->post('/office/follow-ups', $data)->assertSessionHasErrors('due_at');
        $this->post('/office/follow-ups', ['type' => 'call', 'subject' => 'x', 'due_at' => now()->toDateTimeString()])->assertSessionHasErrors('lead_id');
        $this->post('/office/follow-ups', [...$data, 'due_at' => now()->subDay()->toDateTimeString()])->assertSessionHasNoErrors();
        $this->post('/office/follow-ups', [...$data, 'subject' => 'Met at an event', 'done' => true])->assertSessionHasNoErrors();
        [$planned, $done] = SalesActivity::orderBy('id')->get()->all();
        $this->assertNull($planned->done_at);
        $this->assertNotNull($done->done_at);
        $this->get('/office/follow-ups')->assertInertia(fn ($p) => $p->has('planned', 1)->has('done', 1));
        $this->get('/office/leads')->assertInertia(fn ($p) => $p->where('leads.0.next_due', fn ($v) => $v !== null));

        $this->artisan('office:remind daily')->assertSuccessful();
        $this->assertStringContainsString('Due today: 0. Overdue: 1.', json_encode($this->seller->notifications()->first()->data));
        $this->post("/office/follow-ups/{$planned->id}/toggle", ['notes' => 'Wants a price'])->assertSessionHasNoErrors();
        $this->assertSame('Wants a price', $planned->refresh()->notes);
        $this->post("/office/follow-ups/{$planned->id}/toggle");
        $this->assertNull($planned->refresh()->done_at);
        $this->delete("/office/follow-ups/{$planned->id}");
        $this->assertSame(1, SalesActivity::count());
        $this->actingAs($this->person())->post('/office/follow-ups', [...$data, 'due_at' => now()->toDateTimeString()])->assertForbidden();
    }

    public function test_the_client_accepts_online_and_work_begins(): void
    {
        $deal = $this->deal();
        $this->post('/office/quotations', ['client_id' => Client::create(['name' => 'Other'])->id, 'deal_id' => $deal->id])->assertSessionHasErrors('deal_id');
        $quotation = $this->quotation($this->for($deal));
        // 1,000,333 less 10% is 900,300; 18% of that is 162,054.
        $this->assertSame([1000333, 100033, 162054, 1062354, 'draft'], array_values($quotation->only('subtotal', 'discount', 'tax', 'total', 'status')));
        $this->assertMatchesRegularExpression('/^QUO-\d{4}-0001$/', $quotation->number);
        $page = "/quotation/{$quotation->token}";
        $this->get($page)->assertNotFound();

        $this->post("/office/quotations/{$quotation->id}/send")->assertSessionHasNoErrors();
        $this->assertSame('Proposal', $deal->refresh()->stage->name);
        $this->assertSame('Ask what they think of the quotation', $deal->contacts()->latest('id')->first()->subject);
        $this->put("/office/quotations/{$quotation->id}", [])->assertForbidden();
        $this->delete("/office/quotations/{$quotation->id}")->assertForbidden();
        $this->get($page)->assertOk();
        $this->assertNull($quotation->refresh()->viewed_at, 'The office itself does not count as the client.');

        $this->asClient();
        $this->get($page)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn ($p) => $p->component('site/quotation')->where('quotation.total', 1062354)->missing('quotation.id')->missing('quotation.decided_ip'));
        $this->assertNotNull($quotation->refresh()->viewed_at);
        $this->get("{$page}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post("{$page}/accept", ['name' => 'Asha Juma'])->assertSessionHasErrors('signature');
        $this->post("{$page}/accept", ['name' => 'Asha Juma', 'signature' => json_encode(['typed' => 'Somebody'])])->assertSessionHasErrors('signature');
        $this->post("{$page}/accept", ['name' => 'Asha Juma', 'signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->post("{$page}/decline", ['name' => 'Asha Juma'])->assertSessionHasErrors('decision');
        $this->assertSame(['accepted', 'Asha Juma'], [$quotation->refresh()->status, $quotation->decided_name]);
        $this->assertSame(['won', 900300], [$deal->refresh()->status, $deal->value]);
        $client = $deal->client;
        $this->assertSame(['active', 'Asha Ltd'], [$client->status, $client->name]);
        $this->assertSame(1, $this->seller->notifications()->where('data', 'like', '%Quotation accepted%')->count());

        // The project and invoices follow from it.
        $this->actingAs($this->seller)->post('/office/projects', ['name' => 'School system', 'key' => 'SCH', 'status' => 'active', 'client_id' => $client->id, 'quotation_id' => $quotation->id])->assertSessionHasNoErrors();
        $this->assertSame(Project::sole()->id, $quotation->refresh()->project_id);
        $invoice = "/office/quotations/{$quotation->id}/invoice";
        $due = today()->addDays(14)->toDateString();
        $this->post($invoice, ['percent' => '40', 'due_on' => $due])->assertSessionHasNoErrors();
        $first = Invoice::sole();
        $this->assertSame([360120, 64822, 424942, 'draft', $quotation->project_id], [$first->subtotal, $first->tax, $first->total, $first->status, $first->project_id]);
        $this->post($invoice, ['percent' => '60.5', 'due_on' => $due])->assertSessionHasErrors('percent');
        $this->post($invoice, ['percent' => '60', 'due_on' => $due])->assertSessionHasNoErrors();
        $this->assertSame(0, $quotation->uninvoiced());
        $this->post($invoice, ['percent' => '1', 'due_on' => $due])->assertSessionHasErrors('percent');
        $this->delete("/office/clients/{$client->id}")->assertStatus(422);
        $this->delete("/office/deals/{$deal->id}")->assertSessionHasErrors('deal');
    }

    public function test_a_whole_quotation_becomes_an_invoice_with_its_lines(): void
    {
        $client = Client::create(['name' => 'Big Co']);
        $quotation = $this->quotation(['client_id' => $client->id]);
        $this->post("/office/quotations/{$quotation->id}/invoice", ['percent' => 100, 'due_on' => today()->toDateString()])->assertSessionHasErrors('percent');
        $this->post("/office/quotations/{$quotation->id}/send");
        $this->post("/office/quotations/{$quotation->id}/decide", ['accept' => true, 'name' => 'Boss', 'note' => 'PO 77'])->assertSessionHasNoErrors();
        $finance = $this->person('Finance');
        $this->post("/office/quotations/{$quotation->id}/invoice", ['percent' => 100, 'due_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $invoice = Invoice::with('items')->sole();
        $this->assertSame([$quotation->total, 1000, 2], [$invoice->total, $invoice->discount_basis_points, $invoice->items->count()]);
        $this->assertSame(1, $finance->notifications()->count());
        $this->actingAs($finance)->get("/office/invoices/{$invoice->id}/pdf")->assertOk();
    }

    public function test_versions_replace_each_other_and_old_offers_expire(): void
    {
        $quotation = $this->quotation($this->for($this->deal()));
        $this->post("/office/quotations/{$quotation->id}/revise")->assertStatus(422);
        $this->post("/office/quotations/{$quotation->id}/send");
        $this->post("/office/quotations/{$quotation->id}/revise")->assertSessionHasNoErrors();
        $new = Quotation::latest('id')->first();
        $this->assertSame([$quotation->number.'-R2', 'draft', 2], [$new->number, $new->status, $new->items()->count()]);
        $this->assertNotSame($quotation->token, $new->token);
        $this->assertSame('sent', $quotation->refresh()->status);
        $this->post("/office/quotations/{$quotation->id}/revise")->assertSessionHasErrors('quotation');
        $this->post("/office/quotations/{$new->id}/send");
        $this->assertSame('replaced', $quotation->refresh()->status);
        $this->get("/quotation/{$quotation->token}")->assertNotFound();
        $this->assertStringEndsWith('-0002', $this->quotation($this->for(Deal::sole()))->number);

        $this->travel(31)->days();
        $this->assertSame('expired', $new->refresh()->displayStatus());
        $this->get('/office/quotations?status=expired')->assertInertia(fn ($p) => $p->has('quotations.data', 1));
        $this->asClient();
        $this->post("/quotation/{$new->token}/accept", ['name' => 'Asha', 'signature' => self::SIGNATURE])->assertSessionHasErrors('decision');
        // Somebody in the office may still record a late yes.
        $this->actingAs($this->seller)->post("/office/quotations/{$new->id}/decide", ['accept' => true, 'name' => 'Asha'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $new->refresh()->status);
    }

    public function test_quotations_are_emailed_with_the_link(): void
    {
        Mail::fake();
        $quotation = $this->quotation($this->for($this->deal()));
        Setting::insert([['key' => 'mail_host', 'value' => 'mail.example.com']]);
        $this->post("/office/quotations/{$quotation->id}/email", ['to' => 'asha@example.com', 'message' => 'Hello'])->assertSessionHasNoErrors();
        Mail::assertSent(QuotationMail::class, function (QuotationMail $mail) use ($quotation) {
            $mail->assertSeeInHtml($quotation->publicUrl());

            return $mail->hasTo('asha@example.com');
        });
        $this->assertSame('sent', $quotation->refresh()->status);
    }

    public function test_prices_targets_report_files_and_import(): void
    {
        Storage::fake('local');
        $this->post('/office/price-list', ['name' => 'Website', 'currency' => 'USD', 'unit_price' => '12.50', 'active' => true])->assertSessionHasNoErrors();
        $price = PriceItem::sole();
        $this->assertSame(1250, $price->unit_price);
        $this->put("/office/price-list/{$price->id}", ['name' => 'Website', 'currency' => 'TZS', 'unit_price' => '800000', 'active' => false])->assertSessionHasNoErrors();
        $this->get('/office/quotations/create')->assertInertia(fn ($p) => $p->has('prices', 0));

        $year = now()->year;
        $this->post('/office/sales-targets', ['user_id' => $this->seller->id, 'month' => "{$year}-03", 'amount' => '1,000,000', 'whole_year' => true])->assertSessionHasNoErrors();
        $this->assertSame(12, SalesTarget::count());
        $lead = $this->lead();
        $this->lead();
        $this->post("/office/leads/{$lead->id}/convert", ['deal' => true, 'title' => 'School system', 'value' => '5,000,000'])->assertSessionHasNoErrors();
        $won = Deal::sole();
        $this->deal(['value' => 1000000]);
        $lost = $this->deal();
        $this->deal(['currency' => 'USD', 'value' => 999]);
        $this->post("/office/deals/{$won->id}/move", ['to' => 'won'])->assertSessionHasNoErrors();
        $this->post("/office/deals/{$lost->id}/move", ['to' => 'lost'])->assertSessionHasErrors('lost_reason');
        $this->post("/office/deals/{$lost->id}/move", ['to' => 'lost', 'lost_reason' => 'price'])->assertSessionHasNoErrors();
        $this->get('/office/sales-report')->assertInertia(fn ($p) => $p->where('won.value', 5000000)->where('lost.count', 1)->where('pipelines.0.stages.0.weighted', 200000)->where('pipelines.0.stages.0.reached', 3)->where('pipelines.0.stages.3.reached', 1)->where('leads.converted', 1)->where('people.0.target', 12000000)->where('people.0.won', 5000000)->where('reasons.0.reason', 'price'));
        $this->delete("/office/sales-targets/{$this->seller->id}/{$year}");
        $this->assertSame(0, SalesTarget::count());

        $won = $lead;
        $this->post("/office/leads/{$won->id}/files", ['file' => UploadedFile::fake()->create('brief.pdf', 5)])->assertSessionHasNoErrors();
        $file = $won->attachments()->sole();
        $this->get("/office/attachments/{$file->id}")->assertOk();
        $this->actingAs($this->person())->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($this->seller)->delete("/office/leads/{$won->id}/files/{$file->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($file->path);

        $csv = fn (string $text) => ['file' => UploadedFile::fake()->createWithContent('leads.csv', $text)];
        $this->post('/office/leads/import', $csv("name,email,value\nA,a@x.test,\"1,000\"\nB,wrong,5"))->assertSessionHasErrors('file');
        $this->assertSame(2, Lead::count());
        $this->post('/office/leads/import', $csv("name,email,value,source\nA,a@x.test,\"1,000\",Referral\nB,b@x.test,,"))->assertSessionHasNoErrors();
        $this->assertSame([1000, 'referral', 'manual'], [Lead::firstWhere('name', 'A')->value, Lead::firstWhere('name', 'A')->source, Lead::firstWhere('name', 'B')->source]);
        $this->get('/office/leads/export')->assertOk();
    }
}
