<?php

namespace Tests\Feature;

use App\Mail\InvoiceMail;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\JobApplication;
use App\Models\Meeting;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\OfficeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_are_private_and_reach_the_website(): void
    {
        $this->actingAs($this->person('Manager'))->put('/office/settings/company', ['tin' => '1'])->assertForbidden();
        $this->actingAs($this->person('Admin'));
        $this->put('/office/settings/company', ['linkedin' => 'javascript:alert(1)'])->assertSessionHasErrors('linkedin');
        $this->put('/office/settings/company', ['phone' => '+255 700 000 000', 'tin' => '123-456-789'])->assertSessionHasNoErrors();
        $this->put('/office/settings/mail', ['mail_host' => 'mail.example.com', 'mail_port' => 465, 'mail_username' => 'a', 'mail_password' => 'secret-one', 'mail_from' => 'a@example.com'])->assertSessionHasNoErrors();
        $this->put('/office/settings/mail', ['mail_host' => 'mail.example.com', 'mail_port' => 465, 'mail_username' => 'a', 'mail_password' => '', 'mail_from' => 'a@example.com'])->assertSessionHasNoErrors();
        $this->get('/office/settings')->assertOk()->assertDontSee('secret-one')->assertInertia(fn ($p) => $p->where('mail.has_password', true)->missing('mail.mail_password'));
        $this->assertStringNotContainsString('secret-one', DB::table('settings')->pluck('value')->join(' '));

        Setting::applyMail();
        $this->assertSame(['smtps', 'secret-one'], [config('mail.mailers.smtp.scheme'), config('mail.mailers.smtp.password')]);
        $this->get('/')->assertInertia(fn ($p) => $p->where('company.phone', '+255 700 000 000')->missing('company.tin'));
    }

    public function test_job_application_with_cv(): void
    {
        Storage::fake('local');
        [$hr, $staff] = [$this->person('HR'), $this->person()];
        $vacancy = Vacancy::create(['title' => 'Developer', 'slug' => 'developer', 'location' => 'Dar', 'type' => 'full_time', 'body' => 'x', 'published_at' => now()->subHour()]);
        $form = ['name' => 'Asha', 'email' => 'asha@example.com', 'phone' => '0700', 'cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')];

        $this->post('/careers/developer', [...$form, 'cv' => UploadedFile::fake()->create('cv.exe', 5)])->assertSessionHasErrors('cv');
        $this->post('/careers/developer', $form)->assertSessionHasNoErrors();
        $this->post('/careers/developer', $form)->assertSessionHasErrors('email');
        $application = JobApplication::sole();
        $file = $application->attachments()->sole();
        $this->assertCount(1, $hr->notifications);
        $this->actingAs($staff)->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->get("/office/vacancies/{$vacancy->id}/applications")->assertForbidden();
        $this->actingAs($hr)->get("/office/attachments/{$file->id}")->assertOk();
        $this->post("/office/candidates/{$application->id}/move", ['status' => 'interview'])->assertSessionHasNoErrors();
        $this->delete("/office/vacancies/{$vacancy->id}");
        Storage::disk('local')->assertMissing($file->path);
        $this->assertDatabaseCount('job_applications', 0);

        Vacancy::create(['title' => 'Old', 'slug' => 'old', 'location' => 'Dar', 'type' => 'full_time', 'body' => 'x', 'published_at' => now()->subMonth(), 'closes_on' => today()->subDay()]);
        $this->post('/careers/old', [...$form, 'cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')])->assertSessionHasErrors('cv');
    }

    public function test_invoice_is_emailed_and_payments_can_be_removed(): void
    {
        Mail::fake();
        $this->actingAs($this->person('Finance'));
        $client = Client::create(['name' => 'Client', 'email' => 'c@example.com']);
        $make = fn ($n) => Invoice::create(['number' => $n, 'client_id' => $client->id, 'issued_on' => today(), 'due_on' => today(), 'currency' => 'TZS', 'tax_basis_points' => 0, 'subtotal' => 100, 'tax' => 0, 'total' => 100, 'status' => 'draft'])
            ->items()->create(['description' => 'x', 'quantity' => 1, 'unit_price' => 100]);
        $make('INV-1');
        $make('INV-2');
        [$invoice, $draft] = Invoice::orderBy('id')->get();

        $this->post("/office/invoices/{$invoice->id}/email", ['to' => 'c@example.com'])->assertSessionHasNoErrors();
        Mail::assertSent(InvoiceMail::class, fn ($m) => $m->hasTo('c@example.com') && str_contains($m->render(), 'INV-1'));
        $this->assertSame('sent', $invoice->fresh()->status);
        $this->post("/office/invoices/{$invoice->id}/payments", ['amount' => '40', 'paid_on' => today()->toDateString(), 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->delete("/office/invoices/{$invoice->id}/payments/".$invoice->payments()->sole()->id)->assertSessionHasNoErrors();
        $this->assertSame(100, $invoice->fresh()->load('payments')->balance());
        $this->delete("/office/invoices/{$invoice->id}")->assertForbidden();
        $this->delete("/office/invoices/{$draft->id}")->assertRedirect('/office/invoices');
    }

    public function test_hr_corrects_attendance(): void
    {
        [$hr, $staff] = [$this->person('HR'), $this->person()];
        $day = ['user_id' => $staff->id, 'date' => today()->subDay()->toDateString(), 'in' => '08:00', 'out' => '17:00'];
        $this->actingAs($staff)->post('/office/attendance', $day)->assertForbidden();
        $this->actingAs($hr)->post('/office/attendance', [...$day, 'out' => '07:00'])->assertSessionHasErrors('out');
        $this->post('/office/attendance', $day)->assertSessionHasNoErrors();
        $this->post('/office/attendance', [...$day, 'in' => '09:00'])->assertSessionHasNoErrors();
        $this->assertSame('09:00', Attendance::sole()->checked_in_at->format('H:i'));
    }

    public function test_reminders_are_sent_once(): void
    {
        Notification::fake();
        [$manager, $staff, $finance] = [$this->person('Manager'), $this->person(), $this->person('Finance')];
        $meeting = Meeting::create(['title' => 'Stand-up', 'organizer_id' => $manager->id, 'starts_at' => now()->addMinutes(10), 'ends_at' => now()->addHour()]);
        $meeting->attendees()->attach($staff);
        $this->artisan('office:remind meetings');
        $this->artisan('office:remind meetings');
        Notification::assertSentToTimes($staff, OfficeNotification::class, 1);

        $project = $this->project($manager, [$staff]);
        $project->tasks()->create(['title' => 'Late', 'number' => 1, 'assignee_id' => $staff->id, 'due_on' => today()->subDay()]);
        Invoice::create(['number' => 'INV-1', 'client_id' => Client::create(['name' => 'C'])->id, 'issued_on' => today()->subMonth(), 'due_on' => today()->subDay(), 'currency' => 'TZS', 'tax_basis_points' => 0, 'subtotal' => 1, 'tax' => 0, 'total' => 1, 'status' => 'sent']);
        $this->artisan('office:remind daily');
        Notification::assertSentTo($staff, OfficeNotification::class, fn ($n) => $n->title === 'Your tasks today' && $n->body === 'Due today: 0. Overdue: 1.');
        Notification::assertSentTo($finance, OfficeNotification::class, fn ($n) => $n->title === 'Invoice overdue');
    }

    public function test_go_live_replaces_samples_only(): void
    {
        $sample = $this->person('Admin', ['email' => 'admin@allos.test']);
        $this->project($sample);
        Vacancy::create(['title' => 'Kept', 'slug' => 'kept', 'location' => 'Dar', 'type' => 'full_time', 'body' => 'x']);
        $ask = 'Choose a password (at least 10 characters)';
        $this->artisan('office:go-live', ['name' => 'Real Person', 'email' => 'real@example.com'])->expectsQuestion($ask, 'long-password')
            ->expectsQuestion('Type the password again', 'long-password')->expectsConfirmation('Continue?', 'yes')->assertSuccessful();
        $this->assertSame(['real@example.com'], User::pluck('email')->all());
        $this->assertTrue(User::sole()->can('settings.manage'));
        $this->assertDatabaseCount('projects', 0);
        $this->assertDatabaseCount('vacancies', 1);
        $this->artisan('office:go-live', ['name' => 'Again', 'email' => 'again@example.com'])->assertFailed();
    }
}
