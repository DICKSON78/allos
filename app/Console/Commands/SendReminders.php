<?php

namespace App\Console\Commands;

use App\Models\Applicant;
use App\Models\Assessment;
use App\Models\AssetAssignment;
use App\Models\AssetMaintenance;
use App\Models\Bill;
use App\Models\EmployeeFile;
use App\Models\Interview;
use App\Models\Invoice;
use App\Models\JobOffer;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\Parcel;
use App\Models\PayProfile;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\SalesActivity;
use App\Models\Setting;
use App\Models\SupplierQuote;
use App\Models\Task;
use App\Models\User;
use App\Models\Vacancy;
use App\Models\Visitor;
use App\Notifications\OfficeNotification;
use App\Services\ContractService;
use App\Services\SalesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

class SendReminders extends Command
{
    protected $signature = 'office:remind {what : "meetings" that start soon, or "daily" for tasks and invoices}';

    protected $description = 'Remind people of meetings, deadlines and unpaid invoices';

    public function handle(): int
    {
        $this->argument('what') === 'meetings' ? $this->meetings() : $this->daily();

        return self::SUCCESS;
    }

    private function meetings(): void
    {
        $soon = Meeting::with('attendees')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addMinutes(15)])->get();

        foreach ($soon as $meeting) {
            $meeting->update(['reminded_at' => now()]);
            Notification::send($meeting->attendees->whereNull('deactivated_at')->reject(fn ($u) => $u->pivot->answer === 'no'), new OfficeNotification('Meeting starts soon', "{$meeting->title}, {$meeting->starts_at->format('H:i')}", $meeting->url()));
        }
    }

    private function daily(): void
    {
        $due = Task::where('status', '!=', 'done')->whereNotNull('assignee_id')->whereDate('due_on', '<=', today())
            ->whereHas('project', fn ($q) => $q->whereNotIn('status', ['completed', 'archived']))
            ->selectRaw('assignee_id, sum(due_on = ?) as today, sum(due_on < ?) as late', [today()->toDateString(), today()->toDateString()])->groupBy('assignee_id')->get();

        foreach ($due as $row) {
            User::active()->find($row->assignee_id)?->notify(new OfficeNotification('Your tasks today', "Due today: {$row->today}. Overdue: {$row->late}.", '/office/my-tasks', mail: true));
        }

        // Each invoice is reported once, on the first day after its due date.
        $late = Invoice::with('client:id,name', 'payments')->where('status', 'sent')->whereDate('due_on', today()->subDay())->get()->filter(fn ($i) => $i->balance() > 0);

        foreach ($late as $invoice) {
            Notification::send(User::active()->permission('finance.manage')->get(), new OfficeNotification('Invoice overdue', "{$invoice->number}, {$invoice->client->name}", "/office/invoices/{$invoice->id}", mail: true));
        }

        $bills = Bill::with('supplier:id,name')->where('status', 'approved')->whereDate('due_on', today()->addDays(3))->get()->filter(fn ($b) => $b->balance() > 0);

        foreach ($bills as $bill) {
            Notification::send(User::active()->permission('finance.manage')->get(), new OfficeNotification('A bill is due in 3 days', "{$bill->number}, {$bill->supplier->name}", "/office/bills/{$bill->id}", mail: true));
        }

        foreach (PurchaseOrder::with('supplier:id,name', 'request:id,user_id')->whereIn('status', PurchaseOrder::COMING)->whereDate('expected_on', today()->subDay())->get() as $order) {
            $people = User::active()->permission('finance.manage')->get()->merge(User::active()->whereKey($order->request?->user_id)->get());
            Notification::send($people, new OfficeNotification('A delivery is late', "{$order->number}, {$order->supplier->name}. It was expected yesterday.", "/office/purchases/orders/{$order->id}", mail: true));
        }

        foreach (SupplierQuote::with('supplier:id,name', 'request:id,number')->whereHas('request', fn ($q) => $q->whereIn('status', ['pending', 'approved']))->whereNull('quoted_on')->whereDate('answer_by', today()->subDay())->get() as $quote) {
            Notification::send(User::active()->permission('finance.manage')->get(), new OfficeNotification('A supplier did not send prices', "{$quote->supplier->name}, {$quote->request->number}", "/office/purchases/{$quote->purchase_request_id}"));
        }

        $late = AssetAssignment::with('user', 'asset:id,tag,name')->whereNull('returned_at')->whereDate('due_back_on', today())->get();

        foreach ($late as $loan) {
            $loan->user->notify(new OfficeNotification('Please return equipment today', "{$loan->asset->tag} {$loan->asset->name}", '/office/my-equipment', mail: true));
        }

        $hr = fn () => User::active()->permission('people.manage')->get();

        foreach (PayProfile::with('user:id,name')->where('active', true)->whereDate('contract_ends_on', today()->addDays(30))->get() as $contract) {
            Notification::send($hr(), new OfficeNotification('A contract ends in 30 days', $contract->user->name, "/office/people/{$contract->user_id}", mail: true));
        }

        foreach (EmployeeFile::with('user:id,name')->whereDate('expires_on', today()->addDays(30))->get() as $file) {
            Notification::send($hr(), new OfficeNotification('An employee file expires in 30 days', "{$file->user->name}: {$file->name}", "/office/people/{$file->user_id}", mail: true));
        }

        $contacts = SalesActivity::whereNull('done_at')->whereDate('due_at', '<=', today())->selectRaw('owner_id, sum(date(due_at) = ?) as today, sum(date(due_at) < ?) as late', [today()->toDateString(), today()->toDateString()])->groupBy('owner_id')->get();

        foreach ($contacts as $row) {
            User::active()->find($row->owner_id)?->notify(new OfficeNotification('Follow-ups today', "Due today: {$row->today}. Overdue: {$row->late}.", '/office/follow-ups', mail: true));
        }

        app(SalesService::class)->warnCold();

        foreach (Quotation::where('status', 'sent')->whereDate('valid_until', today()->addDays(3))->get() as $quotation) {
            User::active()->find($quotation->created_by)?->notify(new OfficeNotification('A quotation ends in 3 days', "{$quotation->number}, {$quotation->to_name}", "/office/quotations/{$quotation->id}", mail: true));
        }

        $cards = User::active()->whereHas('meetings', fn ($q) => $q->has('interview'))->get()->mapWithKeys(fn ($u) => [$u->id => Interview::waitingFor($u)->count()])->filter();

        foreach ($cards as $id => $count) {
            User::find($id)->notify(new OfficeNotification('Interview scorecards to fill in', "Waiting for your points: {$count}.", '/office/interviews', mail: true));
        }

        foreach (MeetingAction::open()->whereNull('task_id')->whereDate('due_on', '<=', today())->selectRaw('user_id, count(*) as total')->groupBy('user_id')->get() as $row) {
            User::active()->find($row->user_id)?->notify(new OfficeNotification('Action points from meetings', "Due by today: {$row->total}.", '/office/meetings', mail: true));
        }

        // A badge that was not given back, or a guest nobody checked out.
        $left = Visitor::inside()->whereDate('checked_in_at', '<', today())->count();

        if ($left) {
            Notification::send(User::active()->permission('reception.manage')->get(), new OfficeNotification('Visitors were not checked out', "Still in the list from earlier days: {$left}.", '/office/reception'));
        }

        foreach (Parcel::with('user')->where('direction', 'in')->whereNull('done_at')->whereNotNull('user_id')->whereDate('created_at', today()->subDays(3))->get() as $parcel) {
            $parcel->user->notify(new OfficeNotification('A parcel still waits for you', "From {$parcel->outside}. Collect it at the reception.", '/office/visitors?view=parcels', mail: true));
        }

        $late = Assessment::with('assessor', 'department.lead')->waiting()->whereDate('due_on', '<=', today())->get()->groupBy(fn ($a) => $a->responsible()?->id ?? 0)->forget(0);

        foreach ($late as $id => $assessments) {
            User::active()->find($id)?->notify(new OfficeNotification('Candidates to assess', "Due by today: {$assessments->count()}.", '/office/assessments', mail: true));
        }

        foreach (JobOffer::with('user', 'application:id,name')->where('status', 'sent')->whereDate('valid_until', today()->addDays(2))->get() as $offer) {
            $offer->user->notify(new OfficeNotification('A job offer ends in 2 days', "{$offer->number}, {$offer->application->name}", "/office/offers/{$offer->id}", mail: true));
        }

        app(ContractService::class)->daily();
        $this->newJobs();

        $planned = AssetMaintenance::with('asset:id,tag,name')->where('status', 'planned')->whereDate('planned_on', today())->get();

        foreach ($planned as $job) {
            Notification::send(User::active()->permission('assets.manage')->get(), new OfficeNotification('Maintenance is planned for today', "{$job->asset->tag} {$job->asset->name}: {$job->description}", '/office/asset-maintenance'));
        }
    }

    /** Each advert is sent once, to applicants who asked for it. Adverts wait while email is not set up. */
    private function newJobs(): void
    {
        if (! Setting::canSendMail()) {
            return;
        }

        foreach (Vacancy::open()->whereNull('alerted_at')->get() as $job) {
            $job->update(['alerted_at' => now()]);
            $people = Applicant::where('job_alerts', true)->whereNotNull('email_verified_at')->whereNull('blocked_at')->whereDoesntHave('applications', fn ($q) => $q->where('vacancy_id', $job->id));

            foreach ($people->lazyById(200) as $person) {
                $facts = implode("\n", array_filter([$job->title, $job->location, $job->summary, $job->closes_on ? "Apply by {$job->closes_on->format('j F Y')}." : null]));
                $stop = URL::signedRoute('applicant.stop', ['applicant' => $person->id]);
                $person->mail("New job: {$job->title}", "Dear {$person->name},\n\nWe are looking for somebody new:\n\n{$facts}\n\nYou get this because you asked for news about jobs. To stop it, open {$stop}", 'See the job', url("/careers/{$job->slug}"));
            }
        }
    }
}
