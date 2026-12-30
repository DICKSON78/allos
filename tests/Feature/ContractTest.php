<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\RecurringInvoice;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\ContractService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $director;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->sales = $this->person('Manager');
        $this->director = $this->person('Director');
        $this->client = Client::create(['name' => 'Helix', 'address' => "Mikocheni\nDar es Salaam"]);
        $this->actingAs($this->sales);
    }

    private function data(array $change = []): array
    {
        return [
            'client_id' => $this->client->id, 'owner_id' => $this->sales->id, 'type' => 'maintenance', 'title' => 'Support', 'body' => 'For :client, :client_address: :value until :ends_on.', 'currency' => 'TZS', 'value' => '1,200,000',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addYear()->subDay()->toDateString(), 'notice_days' => 30, 'renewal' => 'manual', ...$change,
        ];
    }

    private function contract(array $change = []): Contract
    {
        $this->post('/office/contracts', $this->data($change))->assertSessionHasNoErrors();

        return Contract::latest('id')->first();
    }

    private function approved(array $change = []): Contract
    {
        $contract = $this->contract($change);
        $this->post("/office/contracts/{$contract->id}/submit")->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post("/office/contracts/{$contract->id}/decide", ['approve' => true, 'signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->actingAs($this->sales);

        return $contract->fresh();
    }

    private function signed(array $change = []): Contract
    {
        $contract = $this->approved($change);
        $this->post("/office/contracts/{$contract->id}/send")->assertSessionHasNoErrors();
        app(ContractService::class)->answer($contract, true, ['decided_name' => 'Asha']);

        return $contract->fresh();
    }

    private function asOutsider(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->flush();
    }

    public function test_a_director_signs_and_then_the_client_signs_online(): void
    {
        $contract = $this->contract();
        $url = "/office/contracts/{$contract->id}";
        $this->assertSame([1200000, 'draft', 'CON-'.now()->year.'-0001'], [$contract->value, $contract->status, $contract->number]);
        $this->get("/contract/{$contract->token}")->assertNotFound();
        $this->post("{$url}/send")->assertStatus(422);
        $this->post("{$url}/submit")->assertSessionHasNoErrors();
        $this->put($url, $this->data(['title' => 'Other']))->assertStatus(422);
        $this->post("{$url}/decide", ['approve' => true, 'signature' => self::SIGNATURE])->assertForbidden();
        $this->actingAs($this->director)->get($url)->assertInertia(fn ($p) => $p->where("auth.approvals.contract:{$contract->id}.signature", true)->missing('contract.token'));
        $this->post("{$url}/decide", ['approve' => true])->assertSessionHasErrors('signature');
        $this->post("{$url}/decide", ['approve' => true, 'signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->post("{$url}/send")->assertForbidden();
        $this->actingAs($this->sales)->post("{$url}/send")->assertSessionHasNoErrors();

        // The text is fixed, whatever happens to the client in the office.
        $this->client->update(['name' => 'New name']);
        $this->asOutsider();
        $public = "/contract/{$contract->token}";
        $this->get($public)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn ($p) => $p
            ->where('contract.text', 'For Helix, Mikocheni Dar es Salaam: TZS 1,200,000 until '.$contract->ends_on->format('j F Y').'.')->missing('contract.decided_ip')->missing('contract.body'));
        $this->assertNotNull($contract->fresh()->viewed_at);
        $answer = ['name' => 'Asha Juma', 'position' => 'Director', 'signature' => json_encode(['typed' => 'Asha Juma'])];
        $this->post("{$public}/accept", $answer)->assertSessionHasErrors('authorized');
        $this->post("{$public}/accept", [...$answer, 'authorized' => true])->assertSessionHasNoErrors();
        $this->post("{$public}/decline", ['name' => 'Asha Juma'])->assertSessionHasErrors('decision');
        $this->assertSame(['active', 'Asha Juma'], [$contract->fresh()->status, $contract->fresh()->decided_name]);
        $this->assertStringStartsWith('%PDF', $this->get("{$public}/pdf")->getContent());
    }

    public function test_the_text_must_be_complete(): void
    {
        $template = ContractTemplate::where('type', 'service')->sole();
        $contract = $this->contract(['body' => $template->body]);
        $this->post("/office/contracts/{$contract->id}/submit")->assertSessionHasErrors('status');
        $empty = $this->contract(['body' => null]);
        $this->post("/office/contracts/{$empty->id}/submit")->assertSessionHasErrors('status');
        $this->assertSame(['draft'], Contract::pluck('status')->unique()->all());
        $this->post('/office/contracts', $this->data(['renewal' => 'automatic', 'renewal_months' => 1, 'notice_days' => 60]))->assertSessionHasErrors('notice_days');
        $this->post('/office/contracts', $this->data(['renewal' => 'automatic', 'renewal_months' => 1, 'ends_on' => null]))->assertSessionHasErrors('ends_on');
    }

    public function test_changes_after_approval_need_approval_and_a_new_link(): void
    {
        $contract = $this->approved();
        $this->post("/office/contracts/{$contract->id}/send")->assertSessionHasNoErrors();
        $this->post("/office/contracts/{$contract->id}/reopen")->assertSessionHasNoErrors();
        $this->assertNotSame($contract->token, $contract->fresh()->token);
        $this->asOutsider();
        $this->get("/contract/{$contract->token}")->assertNotFound();
        $this->actingAs($this->sales)->put("/office/contracts/{$contract->id}", $this->data(['value' => '5']))->assertSessionHasNoErrors();
        $this->post("/office/contracts/{$contract->id}/send")->assertStatus(422);
        $this->post("/office/contracts/{$contract->id}/submit")->assertSessionHasNoErrors();
        $this->assertStringContainsString('TZS 5 ', $contract->fresh()->final_body);
    }

    public function test_a_late_or_withdrawn_contract_cannot_be_signed_online(): void
    {
        $contract = $this->approved();
        $this->post("/office/contracts/{$contract->id}/send");
        $answer = ['name' => 'Asha', 'position' => 'CEO', 'authorized' => true, 'signature' => json_encode(['typed' => 'Asha'])];
        $this->travel(15)->days();
        $this->asOutsider();
        $this->post("/contract/{$contract->token}/accept", $answer)->assertSessionHasErrors('decision');
        $this->actingAs($this->sales)->post("/office/contracts/{$contract->id}/extend", ['answer_by' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->post("/office/contracts/{$contract->id}/withdraw")->assertSessionHasNoErrors();
        $this->asOutsider();
        $this->get("/contract/{$contract->token}")->assertInertia(fn ($p) => $p->where('contract.status', 'withdrawn')->missing('contract.text'));
        $this->get("/contract/{$contract->token}/pdf")->assertNotFound();
        $this->post("/contract/{$contract->token}/accept", $answer)->assertSessionHasErrors('decision');
    }

    public function test_a_contract_signed_on_paper_needs_its_scan_and_a_director(): void
    {
        $contract = $this->contract(['on_paper' => true, 'body' => null]);
        $url = "/office/contracts/{$contract->id}";
        $this->post("{$url}/submit")->assertSessionHasErrors('status');
        $this->post("{$url}/files", ['file' => UploadedFile::fake()->create('scan.pdf', 5, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post("{$url}/submit")->assertSessionHasNoErrors();
        $file = $contract->attachments()->sole();
        $this->delete("{$url}/files/{$file->id}")->assertStatus(422);
        $this->actingAs($this->director)->get("/office/attachments/{$file->id}")->assertOk();
        $this->post("{$url}/decide", ['approve' => true, 'signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->assertSame('active', $contract->fresh()->status);
        $this->actingAs($this->person())->get("/office/attachments/{$file->id}")->assertForbidden();
    }

    public function test_reminders_go_out_once_for_each_step(): void
    {
        $contract = $this->signed(['ends_on' => today()->addDays(130)->toDateString()]);
        Notification::fake();
        $service = app(ContractService::class);
        $service->daily();
        Notification::assertNothingSent();
        $this->travelTo($contract->noticeDay()->subDays(89));
        $service->daily();
        $service->daily();
        Notification::assertSentToTimes($this->sales, OfficeNotification::class, 1);
        $this->travelTo($contract->noticeDay()->subDays(5));
        $service->daily();
        $service->daily();
        Notification::assertSentToTimes($this->sales, OfficeNotification::class, 2);
        $this->travelTo($contract->ends_on->copy()->subDays(3));
        $service->daily();
        Notification::assertSentToTimes($this->sales, OfficeNotification::class, 2);
    }

    public function test_a_contract_renews_by_itself_unless_it_was_ended(): void
    {
        $this->travelTo('2027-01-01 09:00');
        $dates = ['starts_on' => '2027-01-01', 'ends_on' => '2027-06-30', 'renewal' => 'automatic', 'renewal_months' => 6];
        [$goes, $stops] = [$this->signed($dates), $this->signed($dates)];
        $this->post("/office/contracts/{$stops->id}/terminate", ['ends_on' => '2027-06-30', 'reason' => 'Too expensive'])->assertSessionHasNoErrors();
        $this->travelTo('2027-05-31 08:00');
        app(ContractService::class)->daily();
        $this->assertSame('2027-06-30', $goes->fresh()->ends_on->toDateString());
        $this->travelTo('2027-06-01 08:00');
        app(ContractService::class)->daily();
        app(ContractService::class)->daily();
        $this->assertSame(['2027-12-31', '2027-06-30'], [$goes->fresh()->ends_on->toDateString(), $stops->fresh()->ends_on->toDateString()]);
        $this->travelTo('2027-07-01 08:00');
        $this->assertSame(['active', 'terminated'], [$goes->fresh()->displayStatus(), $stops->fresh()->displayStatus()]);
    }

    public function test_a_renewal_starts_when_the_old_contract_ends_and_is_made_once(): void
    {
        $this->travelTo('2027-01-01 09:00');
        $old = $this->signed(['starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $this->post("/office/contracts/{$old->id}/renew")->assertSessionHasNoErrors();
        $new = Contract::latest('id')->first();
        $this->assertSame(['2028-01-01', '2028-12-31', 'draft', $old->id], [$new->starts_on->toDateString(), $new->ends_on->toDateString(), $new->status, $new->renewed_from_id]);
        $this->post("/office/contracts/{$old->id}/renew")->assertSessionHasErrors('status');
        $this->delete("/office/contracts/{$new->id}")->assertSessionHasNoErrors();
        $this->post("/office/contracts/{$old->id}/renew")->assertSessionHasNoErrors();
    }

    public function test_ending_a_contract_stops_its_invoices(): void
    {
        $contract = $this->signed();
        $finance = $this->person('Finance');
        $this->actingAs($finance)->get("/office/recurring-invoices/create?contract={$contract->id}")->assertInertia(fn ($p) => $p->where('contract.id', $contract->id));
        $plan = ['client_id' => $this->client->id, 'title' => 'Support', 'repeats' => 'monthly', 'next_on' => today()->addDays(20)->toDateString(), 'due_days' => 30, 'currency' => 'TZS', 'tax_percent' => 18, 'items' => [['description' => 'Support', 'quantity' => 1, 'unit_price' => '100000']], 'contract_id' => $contract->id];
        $this->post('/office/recurring-invoices', $plan)->assertSessionHasNoErrors();
        $this->assertNotNull($contract->fresh()->recurring_invoice_id);
        $this->actingAs($this->sales)->post("/office/contracts/{$contract->id}/terminate", ['ends_on' => today()->subDay()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors('ends_on');
        $this->post("/office/contracts/{$contract->id}/terminate", ['ends_on' => today()->addDays(5)->toDateString(), 'reason' => 'x', 'stop_invoices' => true])->assertSessionHasNoErrors();
        $this->assertFalse(RecurringInvoice::sole()->active);
    }

    public function test_who_may_do_what(): void
    {
        $active = $this->signed();
        $contract = $this->contract();
        $this->actingAs($this->person())->get('/office/contracts')->assertForbidden();
        $this->actingAs($this->person('Finance'))->get("/office/contracts/{$contract->id}")->assertOk();
        $this->post('/office/contracts', $this->data())->assertForbidden();
        $this->post("/office/contracts/{$contract->id}/submit")->assertForbidden();
        $this->get('/office/contract-templates')->assertForbidden();
        $this->actingAs($this->sales)->delete("/office/clients/{$this->client->id}")->assertStatus(422);
        $this->get("/office/clients/{$this->client->id}")->assertInertia(fn ($p) => $p->has('contracts', 2));
        $this->get('/office/contracts?status=draft&search=heli')->assertInertia(fn ($p) => $p->has('contracts.data', 1)->where('stats.active', 1)->where('stats.value.TZS', $active->value));
        $this->assertStringContainsString($contract->number, $this->get('/office/contracts/export')->streamedContent());
        $this->put('/office/contract-templates/'.ContractTemplate::first()->id, ['name' => 'NDA', 'type' => 'nda', 'body' => 'Text', 'reviewed' => true])->assertSessionHasNoErrors();
        $this->assertTrue(ContractTemplate::first()->reviewed);
    }
}
