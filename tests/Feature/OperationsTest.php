<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Client;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Folder;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Meeting;
use App\Models\PurchaseRequest;
use App\Models\Room;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_leave_balance_follows_approval(): void
    {
        $this->travelTo('2026-03-02 09:00');
        [$staff, $hr] = [$this->person(), $this->person('HR')];
        $type = LeaveType::firstWhere('name', 'Annual leave');
        $type->update(['days_per_year' => 6]);
        $ask = fn ($from, $to) => $this->actingAs($staff)->post('/office/leave', ['leave_type_id' => $type->id, 'starts_on' => $from, 'ends_on' => $to]);

        $ask('2026-03-06', '2026-03-10')->assertSessionHasNoErrors(); // Friday to Tuesday
        $leave = LeaveRequest::sole();
        $this->assertSame(3, $leave->days);
        $ask('2026-03-10', '2026-03-12')->assertSessionHasErrors('starts_on');
        $ask('2026-04-06', '2026-04-09')->assertSessionHasErrors('ends_on'); // 4 days, 3 left
        $ask('2026-03-07', '2026-03-08')->assertSessionHasErrors();
        $this->post("/office/leave/{$leave->id}/decide", ['approve' => true])->assertForbidden();

        $this->actingAs($hr)->post("/office/leave/{$leave->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->post("/office/leave/{$leave->id}/decide", ['approve' => false])->assertSessionHasErrors('decision');
        $this->actingAs($staff)->get('/office/leave')->assertInertia(fn ($p) => $p->where('balances.0.remaining', 3)->where('balances.0.approved', 3));
    }

    public function test_dashboard_charts_count_the_right_people_and_tasks(): void
    {
        [$manager, $hr, $staff, $away] = [$this->person('Manager'), $this->person('HR'), $this->person(), $this->person()];
        $this->person('Staff', ['deactivated_at' => now()]);
        $active = User::active()->count();
        $project = $this->project($manager, [$staff]);
        $project->tasks()->create(['title' => 'One', 'number' => 1, 'status' => 'done', 'creator_id' => $manager->id]);
        LeaveRequest::create(['user_id' => $away->id, 'leave_type_id' => LeaveType::first()->id, 'starts_on' => today(), 'ends_on' => today(), 'days' => 1, 'status' => 'approved']);

        $this->actingAs($staff)->post('/office/attendance/in', ['signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->get('/office')->assertInertia(fn ($p) => $p->where('taskStatus.done', 1)->where('team', null));
        $this->actingAs($away)->get('/office')->assertInertia(fn ($p) => $p->count('taskStatus', 0));
        $this->actingAs($hr)->get('/office')->assertInertia(fn ($p) => $p->where('team', ['present' => 1, 'leave' => 1, 'absent' => $active - 2]));
    }

    public function test_nobody_approves_their_own_spending(): void
    {
        [$manager, $finance, $staff] = [$this->person('Manager'), $this->person('Finance'), $this->person()];
        $this->actingAs($manager)->post('/office/expenses', ['description' => 'Taxi', 'category' => 'transport', 'currency' => 'TZS', 'amount' => '15,000', 'spent_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $expense = Expense::sole();
        $this->assertSame(15000, $expense->amount);
        $this->post("/office/expenses/{$expense->id}/decide", ['approve' => true])->assertSessionHasErrors('decision');
        $this->actingAs($staff)->get('/office/expenses')->assertInertia(fn ($p) => $p->count('expenses.data', 0));
        $this->actingAs($finance)->post("/office/expenses/{$expense->id}/pay")->assertStatus(422);
        $this->post("/office/expenses/{$expense->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->post("/office/expenses/{$expense->id}/pay")->assertSessionHasNoErrors();
        $this->assertSame('paid', $expense->fresh()->status);
    }

    public function test_purchase_moves_from_request_to_received(): void
    {
        [$staff, $finance] = [$this->person(), $this->person('Finance')];
        $this->actingAs($staff)->post('/office/purchases', ['title' => 'Chairs', 'currency' => 'USD', 'items' => [['description' => 'Chair', 'quantity' => 3, 'unit_price' => '19.99']]])->assertSessionHasNoErrors();
        $p = PurchaseRequest::sole();
        $this->assertSame(5997, $p->total);
        $this->post("/office/purchases/{$p->id}/advance")->assertForbidden();
        $this->actingAs($finance)->post("/office/purchases/{$p->id}/advance")->assertStatus(422);
        $this->post("/office/purchases/{$p->id}/decide", ['approve' => true]);
        $this->post("/office/purchases/{$p->id}/advance");
        $this->post("/office/purchases/{$p->id}/advance");
        $this->assertSame('received', $p->fresh()->status);
    }

    public function test_invoice_totals_and_payments(): void
    {
        $this->actingAs($this->person('Finance'));
        $client = Client::create(['name' => 'C']);
        $body = ['client_id' => $client->id, 'issued_on' => today()->toDateString(), 'due_on' => today()->addDays(7)->toDateString(), 'currency' => 'USD', 'tax_percent' => 18, 'total' => 1,
            'items' => [['description' => 'A', 'quantity' => 3, 'unit_price' => '10.55'], ['description' => 'B', 'quantity' => 1, 'unit_price' => '0.10']]];
        $this->post('/office/invoices', $body)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $this->assertSame([3175, 572, 3747], [$invoice->subtotal, $invoice->tax, $invoice->total]);
        $pay = fn ($amount) => $this->post("/office/invoices/{$invoice->id}/payments", ['amount' => $amount, 'paid_on' => today()->toDateString(), 'method' => 'bank']);
        $pay('1')->assertSessionHasErrors('amount'); // still a draft
        $this->post("/office/invoices/{$invoice->id}/status", ['status' => 'sent'])->assertSessionHasNoErrors();
        $this->put("/office/invoices/{$invoice->id}", $body)->assertForbidden();
        $pay('37.48')->assertSessionHasErrors('amount');
        $pay('30')->assertSessionHasNoErrors();
        $this->assertSame('partial', $invoice->fresh('payments')->displayStatus());
        $pay('7.47')->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh('payments')->displayStatus());
        $this->get("/office/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post('/office/invoices', $body);
        $this->assertStringEndsWith('-0002', Invoice::latest('id')->first()->number);
    }

    public function test_restricted_folder_and_versions(): void
    {
        Storage::fake('local');
        [$hr, $staff] = [$this->person('HR'), $this->person()];
        $this->actingAs($hr)->post('/office/folders', ['name' => 'Contracts', 'roles' => ['HR']])->assertSessionHasNoErrors();
        $folder = Folder::sole();
        $this->post("/office/folders/{$folder->id}/documents", ['file' => UploadedFile::fake()->create('c.pdf', 5)])->assertSessionHasNoErrors();
        $doc = Document::sole();
        $this->post("/office/documents/{$doc->id}/versions", ['file' => UploadedFile::fake()->create('c2.pdf', 5)]);
        $file = $doc->attachments()->where('version', 2)->sole();
        $this->get("/office/attachments/{$file->id}")->assertOk();

        $this->actingAs($staff);
        $this->get("/office/documents?folder={$folder->id}")->assertNotFound();
        $this->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->post("/office/folders/{$folder->id}/documents", ['file' => UploadedFile::fake()->create('x.pdf', 5)])->assertNotFound();
    }

    public function test_room_cannot_be_double_booked_and_meetings_are_private(): void
    {
        $user = $this->person();
        $room = Room::create(['name' => 'R']);
        $book = fn ($from, $to) => $this->post('/office/meetings', ['title' => 'M', 'room_id' => $room->id, 'starts_at' => "2026-05-04T{$from}", 'ends_at' => "2026-05-04T{$to}"]);
        $this->actingAs($user);
        $book('10:00', '11:00')->assertSessionHasNoErrors();
        $book('10:30', '11:30')->assertSessionHasErrors('room_id');
        $book('11:00', '12:00')->assertSessionHasNoErrors();
        $this->actingAs($this->person())->get('/office/meetings/'.Meeting::first()->id)->assertNotFound();
    }

    public function test_asset_handover(): void
    {
        [$staff, $finance] = [$this->person(), $this->person('Finance')];
        $asset = Asset::create(['tag' => 'A1', 'name' => 'Laptop', 'category' => 'IT']);
        $this->actingAs($finance)->post("/office/assets/{$asset->id}/assign", ['user_id' => $staff->id])->assertSessionHasNoErrors();
        $this->post("/office/assets/{$asset->id}/assign", ['user_id' => $finance->id])->assertStatus(422);
        $this->actingAs($staff)->get('/office/assets')->assertInertia(fn ($p) => $p->count('assets', 1));
        $this->actingAs($finance)->post("/office/assets/{$asset->id}/return");
        $this->assertSame('available', $asset->fresh()->status);
        $this->assertSame(1, $asset->assignments()->whereNotNull('returned_at')->count());
    }

    public function test_reports_respect_roles_and_escape_formulas(): void
    {
        $this->actingAs($this->person('HR'));
        $this->get('/office/reports/attendance')->assertOk();
        $this->get('/office/reports/invoices')->assertForbidden();
        $this->get('/office/reports/nothing')->assertNotFound();
        $this->assertSame("'=1+1", Csv::cell('=1+1'));
        $this->assertSame('-5', Csv::cell(-5));

        foreach (['attendance', 'leave', 'time', 'expenses', 'invoices'] as $report) {
            $this->actingAs($this->person('Admin'))->get("/office/reports/{$report}")->assertOk()->streamedContent();
        }
    }
}
