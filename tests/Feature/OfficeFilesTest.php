<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Document;
use App\Models\EmployeeFile;
use App\Models\EmployeeProfile;
use App\Models\Expense;
use App\Models\Folder;
use App\Models\Lead;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayProfile;
use App\Models\PerformanceReview;
use App\Models\PurchaseRequest;
use App\Models\SalaryRevision;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Visitor;
use App\Services\LeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Employee files, signed documents, budgets, imports and changing what was entered before. */
class OfficeFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->hr = $this->person('HR');
        $this->staff = $this->person('Staff', ['name' => 'Juma Ali']);
    }

    private function csv(string $text): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('list.csv', $text);
    }

    private function file(string $name, array $more = []): EmployeeFile
    {
        $this->actingAs($this->hr)->post("/office/people/{$this->staff->id}/files", ['name' => $name, 'kind' => 'contract', 'file' => UploadedFile::fake()->create('a.pdf', 5), ...$more])->assertSessionHasNoErrors();

        return EmployeeFile::latest('id')->first();
    }

    public function test_an_employee_file_is_private(): void
    {
        $colleague = $this->person();
        $manager = $this->person('Staff');
        $url = "/office/people/{$this->staff->id}";
        $this->actingAs($this->hr)->put("{$url}/profile", ['staff_number' => 'ALS-1', 'manager_id' => $manager->id, 'born_on' => '1995-02-03', 'gender' => 'male'])->assertSessionHasNoErrors();
        $this->put("/office/people/{$colleague->id}/profile", ['staff_number' => 'ALS-1'])->assertSessionHasErrors('staff_number');
        $open = $this->file('Contract', ['visible' => true]);
        $hidden = $this->file('Warning');

        $this->actingAs($this->staff)->put("{$url}/contact", ['phone' => '0712', 'address' => 'Mbezi', 'emergency_name' => 'Asha'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Mbezi', DB::table('employee_profiles')->where('user_id', $this->staff->id)->value('details'));
        $this->assertSame('ALS-1', EmployeeProfile::find($this->staff->id)->staff_number);
        $this->get($url)->assertInertia(fn (Page $p) => $p->where('profile.address', 'Mbezi')->has('files', 1)->where('open', null));
        $this->get('/office/attachments/'.$open->attachments()->value('id'))->assertOk();
        $this->get('/office/attachments/'.$hidden->attachments()->value('id'))->assertForbidden();
        $this->put("{$url}/profile", ['staff_number' => 'BOSS'])->assertForbidden();
        $this->post("{$url}/files", [])->assertForbidden();

        $this->actingAs($manager)->get($url)->assertInertia(fn (Page $p) => $p->missing('profile.address')->missing('profile.born_on')->has('files', 0)->where('contract', null)->where('canReview', true));
        $this->get('/office/attachments/'.$open->attachments()->value('id'))->assertForbidden();
        $this->put("{$url}/contact", [])->assertForbidden();
        $this->actingAs($colleague)->get($url)->assertForbidden();
        $this->get('/office/attachments/'.$open->attachments()->value('id'))->assertForbidden();
    }

    public function test_hr_cannot_work_on_their_own_file(): void
    {
        $url = "/office/people/{$this->hr->id}";
        $this->actingAs($this->person('HR'))->post("{$url}/files", ['name' => 'Warning', 'kind' => 'warning', 'file' => UploadedFile::fake()->create('a.pdf', 5)])->assertSessionHasNoErrors();
        $file = EmployeeFile::sole();
        $this->actingAs($this->hr)->get($url)->assertInertia(fn (Page $p) => $p->has('files', 0));
        $this->get("/office/attachments/{$file->attachments()->value('id')}")->assertForbidden();
        $this->delete("{$url}/files/{$file->id}")->assertForbidden();
        $this->post("{$url}/reviews", ['period' => 'x', 'rating' => 5, 'achievements' => 'All'])->assertForbidden();
        $this->put("{$url}/profile", ['manager_id' => $this->staff->id])->assertForbidden();
    }

    public function test_an_employee_signs_a_contract_once(): void
    {
        $contract = $this->file('Contract', ['needs_signature' => true]);
        $url = "/office/people/{$this->staff->id}/files/{$contract->id}/sign";
        $this->post($url, ['signature' => self::SIGNATURE])->assertForbidden();
        $this->actingAs($this->staff)->post($url, ['signature' => ''])->assertSessionHasErrors('signature');
        $this->post($url, ['signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $sign = $contract->signatures()->sole();
        $this->assertSame(hash('sha256', Storage::disk('local')->get($contract->attachments()->first()->path)), $sign->content_hash);
        $this->post($url, ['signature' => self::SIGNATURE])->assertStatus(422);
        $this->actingAs($this->hr)->delete("/office/people/{$this->staff->id}/files/{$contract->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Attachment::count());
    }

    public function test_a_review_is_shared_then_signed(): void
    {
        $manager = $this->person();
        EmployeeProfile::create(['user_id' => $this->staff->id, 'manager_id' => $manager->id]);
        $url = "/office/people/{$this->staff->id}";
        $data = ['period' => '2026', 'rating' => 4, 'achievements' => 'Delivered Helix'];
        $this->actingAs($this->person())->post("{$url}/reviews", $data)->assertForbidden();
        $this->actingAs($manager)->post("{$url}/reviews", [...$data, 'rating' => 6])->assertSessionHasErrors('rating');
        $this->post("{$url}/reviews", $data)->assertSessionHasNoErrors();
        $id = PerformanceReview::sole()->id;
        $this->actingAs($this->staff)->get($url)->assertInertia(fn (Page $p) => $p->has('reviews', 0));
        $this->post("{$url}/reviews/{$id}/sign", ['signature' => self::SIGNATURE])->assertNotFound();
        $this->actingAs($manager)->post("{$url}/reviews/{$id}/share")->assertSessionHasNoErrors();
        $this->put("{$url}/reviews/{$id}", $data)->assertNotFound();
        $this->delete("{$url}/reviews/{$id}")->assertNotFound();
        $this->actingAs($this->staff)->post("{$url}/reviews/{$id}/sign", ['signature' => self::SIGNATURE, 'employee_comment' => 'Thank you'])->assertSessionHasNoErrors();
        $this->assertSame(['signed', 'Thank you'], array_values(PerformanceReview::sole()->only('status', 'employee_comment')));
    }

    public function test_joining_list(): void
    {
        $url = "/office/people/{$this->staff->id}/steps";
        $this->actingAs($this->hr)->post("{$url}/start", ['kind' => 'joining'])->assertSessionHasNoErrors();
        $this->post("{$url}/start", ['kind' => 'joining']);
        $this->assertDatabaseCount('employee_steps', count(config('office.joining')));
        $this->post($url, ['kind' => 'joining', 'title' => 'Take a photo'])->assertSessionHasNoErrors();
        $id = DB::table('employee_steps')->max('id');
        $this->post("{$url}/{$id}/toggle");
        $this->assertDatabaseHas('employee_steps', ['id' => $id, 'done_by' => $this->hr->id]);
        $this->delete("{$url}/{$id}");
        $this->assertDatabaseMissing('employee_steps', ['id' => $id]);
        $this->actingAs($this->staff)->post("{$url}/start", ['kind' => 'leaving'])->assertForbidden();
    }

    public function test_people_sign_one_version_of_a_document(): void
    {
        $folder = Folder::create(['name' => 'Policies']);
        $secret = Folder::create(['name' => 'Secret', 'roles' => ['HR']]);
        $this->actingAs($this->hr)->post("/office/folders/{$folder->id}/documents", ['file' => UploadedFile::fake()->create('p.pdf', 5), 'name' => 'Policy'])->assertSessionHasNoErrors();
        $doc = Document::sole();
        $url = "/office/documents/{$doc->id}";
        $this->post("{$url}/signers", ['everybody' => false])->assertSessionHasErrors('user_ids');
        $this->post("{$url}/signers", ['user_ids' => [$this->staff->id]])->assertSessionHasNoErrors();
        $this->post("{$url}/signers", ['everybody' => true])->assertSessionHasNoErrors();
        $this->assertSame(2, $doc->signers()->count());

        $this->actingAs($this->staff)->get($url)->assertOk();
        $this->put($url, ['name' => 'x', 'folder_id' => $folder->id])->assertForbidden();
        $this->post("{$url}/signers", ['everybody' => true])->assertForbidden();
        $this->get("{$url}/signatures")->assertForbidden();
        $this->post("{$url}/sign", ['signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->post("{$url}/sign", ['signature' => self::SIGNATURE])->assertNotFound();
        $this->actingAs($this->hr)->get("{$url}/signatures")->assertOk()->assertHeader('content-type', 'application/pdf');

        // A new version needs new signatures, and the old one stays.
        $this->post("{$url}/versions", ['file' => UploadedFile::fake()->create('p2.pdf', 6)])->assertSessionHasNoErrors();
        $this->post("{$url}/signers", ['user_ids' => [$this->staff->id]]);
        $this->assertSame([1, 2], $doc->signers()->where('user_id', $this->staff->id)->orderBy('version')->pluck('version')->all());
        $this->put($url, ['name' => 'Secret policy', 'folder_id' => $secret->id])->assertSessionHasNoErrors();
        $this->post("{$url}/signers", ['user_ids' => [$this->staff->id]])->assertSessionHasErrors('user_ids');
        $this->actingAs($this->staff)->get($url)->assertNotFound();
        $this->post("{$url}/sign", ['signature' => self::SIGNATURE])->assertNotFound();
        $this->actingAs($this->hr)->delete($url)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('signatures', 0);
    }

    public function test_leave_can_be_changed_adjusted_and_taken_back(): void
    {
        $type = LeaveType::create(['name' => 'Test', 'days' => 5]);
        $from = today()->addYear()->startOfYear()->next('Monday')->addWeeks(2);
        $year = $from->year;
        $ask = fn (int $days) => ['leave_type_id' => $type->id, 'starts_on' => $from->toDateString(), 'ends_on' => $from->copy()->addDays($days)->toDateString()];
        $this->actingAs($this->staff)->post('/office/leave', $ask(4))->assertSessionHasNoErrors();
        $leave = LeaveRequest::sole();
        $this->put("/office/leave/{$leave->id}", $ask(3))->assertSessionHasNoErrors();
        $this->assertSame(4, $leave->refresh()->days);
        $this->put("/office/leave/{$leave->id}", $ask(7))->assertSessionHasErrors('ends_on');
        $adjust = ['leave_type_id' => $type->id, 'year' => $year, 'days' => 2, 'reason' => 'Carried over'];
        $this->post('/office/leave-adjustments', [...$adjust, 'user_id' => $this->staff->id])->assertForbidden();
        $this->actingAs($this->hr)->post('/office/leave-adjustments', [...$adjust, 'user_id' => $this->hr->id])->assertSessionHasErrors('user_id');
        $this->post('/office/leave-adjustments', [...$adjust, 'user_id' => $this->staff->id])->assertSessionHasNoErrors();
        $this->put("/office/leave/{$leave->id}", $ask(3))->assertForbidden();
        $this->actingAs($this->staff)->put("/office/leave/{$leave->id}", $ask(7))->assertSessionHasNoErrors();
        $this->assertSame(6, $leave->refresh()->days);

        $boss = $this->person('Manager');
        $this->actingAs($boss)->post("/office/leave/{$leave->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->put("/office/leave/{$leave->id}", $ask(1))->assertSessionHasErrors('starts_on');
        $this->post("/office/leave/{$leave->id}/revoke")->assertForbidden();
        $this->actingAs($boss)->post("/office/leave/{$leave->id}/revoke")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $leave->refresh()->status);
        $this->actingAs($this->hr)->delete("/office/leave-types/{$type->id}")->assertSessionHasErrors('type');
        $this->delete('/office/leave-adjustments/'.LeaveAdjustment::sole()->id)->assertSessionHasNoErrors();
        $this->get('/office/leave')->assertInertia(fn (Page $p) => $p->has('team')->has('adjustments', 0));
        $this->actingAs($this->staff)->get('/office/leave')->assertInertia(fn (Page $p) => $p->has('team', 0));
    }

    public function test_leave_follows_the_usual_rules(): void
    {
        $this->travelTo('2026-03-02 09:00');
        $old = $this->person('Staff', ['started_on' => '2022-05-01']); // cycles: 2022-24, 2025-27
        $new = $this->person('Staff', ['started_on' => '2026-07-01']);
        $type = fn (string $name) => LeaveType::firstWhere('name', $name);
        $service = app(LeaveService::class);
        $left = fn (User $u, string $name, int $year) => $service->balances($u, $year)->firstWhere('name', $name)['remaining'];
        $this->assertSame([28, 14, 28], [$left($old, 'Annual leave', 2026), $left($new, 'Annual leave', 2026), $left($new, 'Annual leave', 2027)]);

        // Friday to Monday is four calendar days.
        $this->actingAs($old)->post('/office/leave', ['leave_type_id' => $type('Annual leave')->id, 'starts_on' => '2026-03-06', 'ends_on' => '2026-03-09'])->assertSessionHasNoErrors();
        $this->assertSame(4, LeaveRequest::sole()->days);
        $sick = $type('Sick leave, full pay');
        LeaveRequest::create(['user_id' => $old->id, 'leave_type_id' => $sick->id, 'starts_on' => '2025-02-03', 'ends_on' => '2025-02-12', 'days' => 10, 'status' => 'approved']);
        LeaveRequest::create(['user_id' => $old->id, 'leave_type_id' => $sick->id, 'starts_on' => '2024-02-05', 'ends_on' => '2024-02-09', 'days' => 5, 'status' => 'approved']);
        $this->assertSame([53, 53, 63], [$left($old, $sick->name, 2026), $left($old, $sick->name, 2027), $left($old, $sick->name, 2028)]);

        $this->post('/office/leave', ['leave_type_id' => $sick->id, 'starts_on' => '2026-04-06', 'ends_on' => '2026-04-07', 'proof' => UploadedFile::fake()->create('sheet.pdf', 5)])->assertSessionHasNoErrors();
        $id = LeaveRequest::latest('id')->first()->attachments()->value('id');
        $this->get("/office/attachments/{$id}")->assertOk();
        $this->actingAs($this->hr)->get("/office/attachments/{$id}")->assertOk();
        $this->actingAs($new)->get("/office/attachments/{$id}")->assertForbidden();
    }

    public function test_expenses_change_until_decided_and_count_in_the_budget(): void
    {
        $department = Department::create(['name' => 'Field']);
        $this->staff->update(['department_id' => $department->id]);
        $data = ['description' => 'Taxi', 'category' => Expense::CATEGORIES[0], 'currency' => 'TZS', 'amount' => '10,000', 'spent_on' => today()->toDateString()];
        $this->actingAs($this->staff)->post('/office/expenses', $data)->assertSessionHasNoErrors();
        $expense = Expense::sole();
        $this->put("/office/expenses/{$expense->id}", [...$data, 'amount' => '15,000'])->assertSessionHasNoErrors();
        $finance = $this->person('Finance');
        $this->actingAs($finance)->put("/office/expenses/{$expense->id}", $data)->assertForbidden();
        $this->post("/office/expenses/{$expense->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->put("/office/expenses/{$expense->id}", $data)->assertStatus(422);
        $this->delete("/office/expenses/{$expense->id}")->assertForbidden();
        $this->actingAs($finance)->post("/office/expenses/{$expense->id}/pay", ['payment_reference' => 'MP123'])->assertSessionHasNoErrors();
        $this->assertSame([15000, 'paid', 'MP123'], array_values($expense->refresh()->only('amount', 'status', 'payment_reference')));

        $this->post('/office/budgets', ['department_id' => $department->id, 'year' => now()->year, 'amount' => '1,000,000'])->assertSessionHasNoErrors();
        $this->post('/office/budgets', ['department_id' => $department->id, 'year' => now()->year, 'amount' => '2,000,000'])->assertSessionHasNoErrors();
        $this->assertSame(2000000, Budget::sole()->amount);
        $this->get('/office/budgets')->assertInertia(fn (Page $p) => $p->where('rows', fn ($rows) => collect($rows)->firstWhere('id', $department->id)['expenses'] === 15000));
        $this->actingAs($this->person('Manager'))->post('/office/budgets', [])->assertForbidden();
        $this->actingAs($this->staff)->post('/office/expenses', $data);
        $second = Expense::latest('id')->first();
        $this->post("/office/expenses/{$second->id}/cancel");
        $this->delete("/office/expenses/{$second->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($second);
    }

    public function test_purchases_change_with_project_and_quote(): void
    {
        $project = $this->project($this->person('Manager'));
        $supplier = Supplier::create(['name' => 'Shop']);
        $data = ['title' => 'Chairs', 'currency' => 'TZS', 'supplier_id' => $supplier->id, 'items' => [['description' => 'Chair', 'quantity' => 2, 'unit_price' => '50,000']]];
        $this->actingAs($this->staff)->post('/office/purchases', [...$data, 'project_id' => $project->id])->assertForbidden();
        $this->post('/office/purchases', [...$data, 'quote' => UploadedFile::fake()->create('q.pdf', 5)])->assertSessionHasNoErrors();
        $purchase = PurchaseRequest::sole();
        $this->assertSame(1, $purchase->attachments()->count());
        $this->put("/office/purchases/{$purchase->id}", [...$data, 'items' => [['description' => 'Chair', 'quantity' => 3, 'unit_price' => '50,000']]])->assertSessionHasNoErrors();
        $this->assertSame([150000, 1], [$purchase->refresh()->total, $purchase->items()->count()]);
        $finance = $this->person('Finance');
        $this->actingAs($finance)->put("/office/purchases/{$purchase->id}", $data)->assertForbidden();
        $this->delete("/office/suppliers/{$supplier->id}")->assertSessionHasErrors('supplier');
        $this->actingAs($this->staff)->post("/office/purchases/{$purchase->id}/cancel");
        $this->delete("/office/purchases/{$purchase->id}")->assertSessionHasNoErrors();
        $this->actingAs($finance)->delete("/office/suppliers/{$supplier->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, Attachment::count());
    }

    public function test_visitors_and_leads_can_be_corrected(): void
    {
        $this->actingAs($this->staff)->post('/office/visitors', ['name' => 'Guest'])->assertSessionHasNoErrors();
        $visitor = Visitor::sole();
        $this->put("/office/visitors/{$visitor->id}", ['name' => 'Guest Two', 'host_id' => $this->hr->id])->assertSessionHasNoErrors();
        $this->assertSame(['Guest Two', $this->staff->id], array_values($visitor->refresh()->only('name', 'host_id')));
        $this->actingAs($this->person())->put("/office/visitors/{$visitor->id}", ['name' => 'x'])->assertForbidden();
        $this->actingAs($this->person())->post("/office/visitors/{$visitor->id}/answer", ['answer' => 'coming'])->assertForbidden();
        $visitor->update(['checked_in_at' => now()]);
        $this->actingAs($this->staff)->delete("/office/visitors/{$visitor->id}")->assertForbidden();

        $boss = $this->person('Manager');
        $this->actingAs($boss)->post('/office/leads', ['name' => 'Neema', 'email' => 'n@x.test', 'status' => 'new', 'value' => '5,000,000', 'owner_id' => $boss->id])->assertSessionHasNoErrors();
        $lead = Lead::sole();
        $this->post('/office/follow-ups', ['lead_id' => $lead->id, 'type' => 'call', 'subject' => 'Wants a demo', 'due_at' => today()->setTime(9, 0)->toDateTimeString()])->assertSessionHasNoErrors();
        $this->assertSame([5000000, 1], [$lead->refresh()->value, $lead->contacts()->count()]);
        PayProfile::create(['user_id' => $this->staff->id, 'contract_type' => 'fixed_term', 'contract_starts_on' => today()->subYear(), 'contract_ends_on' => today()->addDays(30), 'tax_status' => 'resident', 'nssf' => true, 'heslb' => false, 'active' => true, 'payment_method' => 'cash', 'details' => []]);
        $this->artisan('office:remind daily')->assertSuccessful();
        $this->assertSame(1, $boss->notifications()->where('data', 'like', '%Follow-ups today%')->count());
        $this->assertSame(1, $this->hr->notifications()->where('data', 'like', '%contract ends%')->count());
    }

    public function test_employees_are_imported_all_or_nothing(): void
    {
        Department::firstOrCreate(['name' => 'Engineering']);
        $url = '/office/people/import';
        $this->actingAs($this->hr)->post($url, ['file' => $this->csv("name,email,role\nA,a@x.test,Staff")])->assertForbidden();
        $this->actingAs($this->person('Admin'))->post($url, ['file' => $this->csv("name,mail,role\nA,a@x.test,Staff")])->assertSessionHasErrors('file');
        $this->post($url, ['file' => $this->csv("name,email,role\nA,a@x.test,Staff\nB,b@x.test,King")])->assertSessionHasErrors('file');
        $this->assertSame(0, User::where('email', 'like', '%@x.test')->count());
        // Excel saves semicolons and a byte order mark in many countries.
        $this->post($url, ['file' => $this->csv("\xEF\xBB\xBFName;Email;Role;Department\r\nAsha;A@x.test;staff;engineering\r\n;;;\r\nBaraka;b@x.test;Finance;\r\n")])->assertSessionHasNoErrors();
        $this->assertSame(['Asha', 'Baraka'], User::where('email', 'like', '%@x.test')->orderBy('email')->pluck('name')->all());
        $this->assertTrue(User::firstWhere('email', 'b@x.test')->hasRole('Finance'));
        $this->assertNotNull(User::firstWhere('email', 'a@x.test')->department_id);
    }

    public function test_pay_details_are_imported_and_salaries_wait_for_approval(): void
    {
        $url = '/office/payroll/employees/import';
        $head = 'email,basic_salary,contract_type,contract_starts_on,payment_method,bank_name,account_number';
        $line = "{$this->staff->email},\"900,000\",permanent,2025-01-01,bank,CRDB,0150001";
        $this->actingAs($this->staff)->post($url, ['file' => $this->csv("{$head}\n{$line}")])->assertForbidden();
        $this->actingAs($this->hr)->post($url, ['file' => $this->csv("{$head}\n{$line}\n{$this->hr->email},1,permanent,2025-01-01,cash,,")])->assertSessionHasErrors('file');
        $this->assertSame(0, PayProfile::count());
        $this->post($url, ['file' => $this->csv("{$head}\n{$line}")])->assertSessionHasNoErrors();
        $this->post($url, ['file' => $this->csv("{$head}\n{$line}")])->assertSessionHasNoErrors();
        $this->assertSame('0150001', PayProfile::sole()->details['account_number']);
        $this->assertSame([900000, 'pending'], array_values(SalaryRevision::sole()->only('basic_salary', 'status')));
    }
}
