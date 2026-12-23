<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\ApprovalLevel;
use App\Models\ApprovalStep;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $lead;

    private User $finance;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->person();
        $this->lead = $this->person();
        $this->finance = $this->person('Finance');
        $this->director = $this->person('Director');
        $this->staff->update(['department_id' => Department::create(['name' => 'Works', 'lead_id' => $this->lead->id])->id]);
    }

    private function levels(string $type = 'expense'): void
    {
        $this->actingAs($this->person('Admin'))->put("/office/approvals/levels/{$type}", ['levels' => [
            ['name' => 'Manager', 'kind' => 'manager'], ['name' => 'Finance', 'kind' => 'role', 'role' => 'Finance'], ['name' => 'Director', 'kind' => 'role', 'role' => 'Director', 'min_size' => 1000000, 'signature' => true],
        ]])->assertSessionHasNoErrors();
    }

    private function claim(string $amount = '2,000,000', string $currency = 'TZS'): Expense
    {
        $this->actingAs($this->staff)->post('/office/expenses', ['category' => 'transport', 'description' => 'Trip', 'amount' => $amount, 'currency' => $currency, 'spent_on' => today()->toDateString()])->assertSessionHasNoErrors();

        return Expense::latest('id')->first();
    }

    private function ids(Expense $e): string
    {
        return "expense:{$e->id}";
    }

    public function test_a_request_passes_its_levels_in_order_and_is_signed_at_the_end(): void
    {
        $this->levels();
        $e = $this->claim();
        $url = "/office/approvals/expense/{$e->id}";
        $this->assertSame(['Manager', 'Finance', 'Director'], $e->approvalSteps()->pluck('name')->all());
        $this->assertSame($url, $this->lead->notifications()->sole()->data['url']);
        $this->assertSame(0, $this->finance->notifications()->count());

        // The lead has no permission for spending, only this one request.
        $this->actingAs($this->finance)->post("{$url}/decide", ['approve' => true])->assertSessionHasErrors('decision');
        $this->actingAs($this->person())->get($url)->assertForbidden();
        $this->post("{$url}/decide", ['approve' => true])->assertForbidden();
        $this->actingAs($this->lead)->get('/office/approvals')->assertInertia(fn ($p) => $p->has('waiting', 1)->where('waiting.0.level', 'Manager')->where('auth.approvals', [$this->ids($e) => ['level' => 'Manager', 'signature' => false]]));
        $this->get($url)->assertOk();
        $this->post("{$url}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame('pending', $e->refresh()->status);
        $this->get('/office/approvals')->assertInertia(fn ($p) => $p->has('waiting', 0));
        $this->get($url)->assertOk(); // they keep what they decided
        $this->post("{$url}/decide", ['approve' => true])->assertSessionHasErrors('decision');

        $this->actingAs($this->staff)->get('/office/approvals/mine')->assertInertia(fn ($p) => $p->where('items.0.steps.1.people', [$this->finance->name]));
        $this->actingAs($this->finance)->post("/office/expenses/{$e->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame('pending', $e->refresh()->status);

        $this->actingAs($this->director)->post("{$url}/decide", ['approve' => true])->assertSessionHasErrors('signature');
        $this->post("{$url}/decide", ['approve' => true, 'signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->assertSame('approved', $e->refresh()->status);
        $this->assertSame(['Manager', 'Finance', 'Director'], $e->approvals()->pluck('level')->all());
        $this->assertStringContainsString('approved', $this->staff->notifications()->get()->pluck('data.title')->join(' '));
        $this->assertStringStartsWith('%PDF', $this->get("{$url}/pdf")->assertOk()->getContent());
        $this->get('/office/approvals/decided')->assertInertia(fn ($p) => $p->has('approvals.data', 1));

        // Anybody with the code can check it. A change of the request or of the signature shows.
        auth()->logout();
        $code = Signature::sole()->code;
        $check = fn (bool $genuine, bool $unchanged) => $this->get("/verify/{$code}")->assertInertia(fn ($p) => $p->where('signature.genuine', $genuine)->where('signature.unchanged', $unchanged)->where('signature.name', $this->director->name)->missing('signature.strokes'));
        $check(true, true);
        DB::table('expenses')->update(['status' => 'paid']);
        $check(true, true);
        DB::table('expenses')->update(['amount' => 9000000]);
        $check(true, false);
        DB::table('expenses')->update(['amount' => 2000000]);
        DB::table('signatures')->update(['created_at' => now()->subDay()]);
        $check(false, true);
        $this->get('/verify/nothing')->assertInertia(fn ($p) => $p->where('signature', null));
    }

    public function test_small_requests_skip_levels_and_rules_do_not_change_what_is_on_its_way(): void
    {
        $this->levels();
        $small = $this->claim('5,000');
        $this->assertSame(2, $small->approvalSteps()->count());
        $this->assertSame(3, $this->claim('5', 'USD')->approvalSteps()->count()); // cannot be compared
        ApprovalLevel::query()->delete();
        $this->assertSame(1, $this->claim()->approvalSteps()->count());
        $this->assertSame(2, $small->approvalSteps()->count());

        // A rejection ends it at once.
        $this->actingAs($this->lead)->post("/office/approvals/expense/{$small->id}/decide", ['approve' => false, 'comment' => 'No'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $small->refresh()->status);
        $this->actingAs($this->finance)->get('/office/approvals')->assertInertia(fn ($p) => $p->has('waiting', 1));
        $this->actingAs($this->staff)->delete("/office/expenses/{$small->id}")->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [ApprovalStep::where('approvable_id', $small->id)->count(), Approval::count()]);

        $this->put('/office/approvals/levels/expense', ['levels' => []])->assertForbidden();
        $this->actingAs($this->person('Admin'))->put('/office/approvals/levels/expense', ['levels' => [['name' => 'X', 'kind' => 'role']]])->assertSessionHasErrors('levels.0.role');
        $this->put('/office/approvals/levels/nothing', ['levels' => []])->assertNotFound();
    }

    public function test_a_change_starts_the_levels_again_and_nobody_approves_what_they_did_not_read(): void
    {
        $this->levels();
        $e = $this->claim('5,000');
        $url = "/office/approvals/expense/{$e->id}";
        $this->actingAs($this->lead)->post("{$url}/decide", ['approve' => true]);
        $seen = $this->actingAs($this->finance)->get($url)->viewData('page')['props']['decide']['seen'];
        $change = fn (string $amount) => $this->actingAs($this->staff)->put("/office/expenses/{$e->id}", ['category' => 'transport', 'description' => 'Trip', 'amount' => $amount, 'currency' => 'TZS', 'spent_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $change('3,000,000');
        $this->assertSame(['current', 'waiting', 'waiting'], $e->approvalSteps()->pluck('status')->all());
        $this->assertSame(2, $this->lead->notifications()->count());
        $this->actingAs($this->lead)->post("{$url}/decide", ['approve' => true, 'seen' => $seen])->assertSessionHasErrors('decision');
        $this->post("{$url}/decide", ['approve' => true])->assertSessionHasNoErrors();

        $this->actingAs($this->staff)->post("/office/expenses/{$e->id}/cancel")->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->get('/office/approvals')->assertInertia(fn ($p) => $p->has('waiting', 0));
    }

    public function test_missing_people_are_replaced_and_nobody_decides_twice_or_about_themselves(): void
    {
        $this->levels();
        // The lead asks: there is no manager above, so whoever has the permission decides, and not on both levels.
        $this->staff = $this->lead;
        $this->lead->update(['department_id' => Department::first()->id]);
        $e = $this->claim('5,000');
        $url = "/office/approvals/expense/{$e->id}";
        $this->actingAs($this->finance)->post("{$url}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->post("{$url}/decide", ['approve' => true])->assertSessionHasErrors('decision');
        $this->actingAs($this->director)->post("{$url}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame('approved', $e->refresh()->status);

        // Finance asks: nobody else is in Finance, so somebody with the permission takes that level.
        $this->staff = $this->finance;
        $e = $this->claim('5,000');
        $url = "/office/approvals/expense/{$e->id}";
        $this->post("{$url}/decide", ['approve' => true])->assertSessionHasErrors('decision');
        $this->actingAs($this->director)->post("{$url}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame('pending', $e->refresh()->status);
    }

    public function test_a_colleague_decides_while_somebody_is_away(): void
    {
        $this->levels();
        $deputy = $this->person();
        $this->actingAs($this->lead)->post('/office/approvals/away', ['delegate_id' => $this->lead->id, 'starts_on' => today()->toDateString(), 'ends_on' => today()->toDateString()])->assertSessionHasErrors('delegate_id');
        $this->post('/office/approvals/away', ['delegate_id' => $deputy->id, 'starts_on' => today()->toDateString(), 'ends_on' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $e = $this->claim('5,000');
        $this->actingAs($deputy)->get('/office/approvals')->assertInertia(fn ($p) => $p->has('waiting', 1)->has('standing', 1));
        $this->travel(3)->days();
        $this->get('/office/approvals')->assertInertia(fn ($p) => $p->has('waiting', 0));
        $this->travelBack();
        $this->post("/office/approvals/expense/{$e->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame([$deputy->id, $this->lead->id], [Approval::sole()->decided_by, Approval::sole()->on_behalf_of]);
    }

    public function test_a_saved_signature_needs_the_password(): void
    {
        $this->levels();
        $saved = json_encode(['saved' => true, 'password' => 'password']);
        $e = $this->claim();
        ApprovalStep::where('position', '<', 3)->delete();
        ApprovalStep::query()->update(['status' => 'current']);
        $url = "/office/approvals/expense/{$e->id}/decide";
        $this->actingAs($this->director)->post($url, ['approve' => true, 'signature' => $saved])->assertSessionHasErrors('signature');
        $this->post('/office/my-signature', ['signature' => self::SIGNATURE, 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/office/my-signature', ['signature' => json_encode(['typed' => $this->director->name]), 'password' => 'password'])->assertSessionHasErrors('signature');
        $this->post('/office/my-signature', ['signature' => self::SIGNATURE, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->get('/office/my-signature')->assertInertia(fn ($p) => $p->where('auth.signature', true)->has('saved.strokes', 1));

        $this->post($url, ['approve' => true, 'signature' => json_encode(['saved' => true, 'password' => 'wrong'])])->assertSessionHasErrors('signature');
        $this->assertArrayNotHasKey('signature', session()->getOldInput());
        $this->post($url, ['approve' => true, 'signature' => $saved])->assertSessionHasNoErrors();
        $this->assertSame(['saved', json_decode(self::SIGNATURE)], [Signature::sole()->method, Signature::sole()->strokes]);
        $this->assertTrue(Signature::sole()->genuine());
    }

    public function test_approvers_read_the_papers_of_their_request_only(): void
    {
        Storage::fake('local');
        $this->levels();
        $this->actingAs($this->staff)->post('/office/expenses', ['category' => 'transport', 'description' => 'Trip', 'amount' => '500', 'currency' => 'TZS', 'spent_on' => today()->toDateString(), 'receipt' => UploadedFile::fake()->create('r.pdf', 5)])->assertSessionHasNoErrors();
        $file = Expense::sole()->attachments()->sole();
        $this->actingAs($this->lead)->get("/office/attachments/{$file->id}")->assertOk();
        $this->actingAs($this->person())->get("/office/attachments/{$file->id}")->assertForbidden();
    }
}
