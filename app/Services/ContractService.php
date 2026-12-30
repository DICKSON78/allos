<?php

namespace App\Services;

use App\Mail\CandidateMail;
use App\Models\Contract;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** The life of a contract: approval, the signature of the client, renewal and the end. */
class ContractService
{
    public function __construct(private ApprovalService $approvals) {}

    public function submit(Contract $contract, User $by): void
    {
        $this->change($contract, ['draft', 'rejected'], function (Contract $c) use ($by) {
            if ($c->on_paper && $c->attachments()->doesntExist()) {
                throw ValidationException::withMessages(['status' => 'Add the scan of the signed contract first.']);
            }

            $text = $c->text();

            if (! $c->on_paper && (trim($text) === '' || preg_match('/\[[^\]\n]{3,}\]/', $text, $open))) {
                throw ValidationException::withMessages(['status' => isset($open[0]) ? "Fill in this part of the text first: {$open[0]}" : 'Write the text of the contract first.']);
            }

            // From here on the text stays as it is. Whoever asks is the one who may not approve it.
            $c->update(['status' => 'pending', 'user_id' => $by->id, 'final_body' => $c->on_paper ? null : $text]);
            $c->record('asked for approval');
        });
        $this->approvals->submitted($contract->fresh('user'));
    }

    /** Opens the contract for the client. */
    public function release(Contract $contract): void
    {
        $this->change($contract, ['approved'], function (Contract $c) {
            $c->update(['status' => 'sent', 'sent_at' => now(), 'answer_by' => today()->addDays(14)]);
            $c->record('sent it to the client');
        });
        $contract->refresh();
    }

    public function email(Contract $contract, string $to, string $message): void
    {
        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['message' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        if ($contract->status === 'approved') {
            $this->release($contract);
        }

        try {
            Mail::to($to)->send(new CandidateMail("Contract {$contract->number}: {$contract->title}", $message, 'Read and sign', $contract->publicUrl(), self::pdf($contract->fresh())->output(), "{$contract->number}.pdf"));
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw ValidationException::withMessages(['message' => 'The email could not be sent. The contract is open now, so you can copy its link, or check the mail settings and try again.']);
        }

        $contract->record("emailed it to {$to}");
    }

    /**
     * The client signs or refuses, online or on paper in the office.
     *
     * @param  array<string, mixed>  $data
     */
    public function answer(Contract $contract, bool $accept, array $data): void
    {
        DB::transaction(function () use ($contract, $accept, $data) {
            $locked = Contract::lockForUpdate()->findOrFail($contract->id);

            // Staff may record a late yes. The client cannot give one online.
            if ($locked->status !== 'sent' || (! auth('web')->check() && $locked->displayStatus() === 'late')) {
                throw ValidationException::withMessages(['decision' => 'This contract can no longer be answered.']);
            }

            $locked->update([...$data, 'status' => $accept ? 'active' : 'declined', 'decided_at' => now()]);
            $locked->record(($accept ? 'signed' : 'declined')." by {$data['decided_name']}");
            $accept && $locked->client()->first()?->becomeActive();
        });

        Notification::send($this->team($contract)->where('id', '!=', auth('web')->id()), new OfficeNotification(
            $accept ? 'Contract signed by the client' : 'Contract declined by the client', "{$contract->number}, {$data['decided_name']}. {$contract->title}", $contract->approvalUrl(), mail: true));
    }

    /** Back to a draft. It has to be approved and signed again, and the old link stops working. */
    public function reopen(Contract $contract): void
    {
        $this->change($contract, ['pending', 'approved', 'sent', 'declined'], function (Contract $c) {
            $c->approvalSteps()->delete();
            $c->update(['status' => 'draft', 'final_body' => null, 'token' => Str::random(48), 'sent_at' => null, 'viewed_at' => null, 'answer_by' => null, 'decided_at' => null, 'decided_name' => null, 'decided_position' => null, 'decided_ip' => null, 'decision_note' => null, 'strokes' => null]);
            $c->record('opened it again for changes');
        });
    }

    public function terminate(Contract $contract, string $day, string $reason, bool $stopInvoices): void
    {
        $this->change($contract, ['active'], function (Contract $c) use ($day, $reason, $stopInvoices) {
            if (! $c->isRunning() || $day < $c->starts_on->toDateString() || ($c->ends_on && $day > $c->ends_on->toDateString())) {
                throw ValidationException::withMessages(['ends_on' => 'Choose a day while the contract runs.']);
            }

            $c->update(['ends_on' => $day, 'terminated_at' => now(), 'end_reason' => $reason]);
            $c->record('ended it on '.CarbonImmutable::parse($day)->format('j M Y'));

            if ($stopInvoices) {
                $this->stopPlan($c, $day);
            }
        });
    }

    /** The next contract with the same client, as a draft that starts when this one ends. */
    public function renew(Contract $contract, User $by): Contract
    {
        return DB::transaction(function () use ($contract, $by) {
            $old = Contract::lockForUpdate()->findOrFail($contract->id);

            if ($old->status !== 'active' || ! $old->ends_on) {
                throw ValidationException::withMessages(['status' => 'Only a signed contract with a last day can be renewed.']);
            }

            if ($this->renewal($old)) {
                throw ValidationException::withMessages(['status' => 'There is a renewal for this contract already.']);
            }

            $starts = CarbonImmutable::instance($old->ends_on)->addDay();
            $starts = $starts->isPast() ? CarbonImmutable::today() : $starts;
            $new = Contract::create([
                ...$old->only('client_id', 'project_id', 'owner_id', 'type', 'title', 'body', 'currency', 'value', 'notice_days', 'renewal', 'renewal_months', 'included_minutes', 'carry_over', 'extra_rate', 'sla_policy_id'),
                'number' => Contract::nextNumber(), 'token' => Str::random(48), 'status' => 'draft', 'user_id' => $by->id, 'renewed_from_id' => $old->id,
                'starts_on' => $starts, 'ends_on' => $this->later($starts->subDay(), $old->renewal_months ?: $this->months($old)),
            ]);
            $new->record("made it from {$old->number}");
            $old->record("prepared the renewal {$new->number}");

            return $new;
        }, 3);
    }

    /** The contract that follows this one, as long as nobody gave it up. */
    public function renewal(Contract $contract): ?Contract
    {
        return $contract->renewals()->whereNotIn('status', ['declined', 'withdrawn'])->latest('id')->first();
    }

    /** Once a day: longer contracts that renew by themselves, and reminders before the last day of notice. */
    public function daily(): void
    {
        foreach (Contract::running()->whereNotNull('ends_on')->whereNull('terminated_at')->pluck('id') as $id) {
            $contract = DB::transaction(fn () => $this->extendIfDue(Contract::lockForUpdate()->findOrFail($id)));
            $this->remind($contract);
        }
    }

    private function extendIfDue(Contract $contract): Contract
    {
        $before = $contract->ends_on;

        // Nobody gave notice in time, so it goes on. The loop is for days on which the server was off.
        while ($contract->renewal === 'automatic' && $contract->renewal_months && $contract->noticeDay()->lt(today())) {
            $contract->ends_on = $this->later(CarbonImmutable::instance($contract->ends_on), $contract->renewal_months);
        }

        if (! $contract->ends_on->equalTo($before)) {
            $contract->reminded = null;
            $contract->save();
            $contract->record("renewed by itself until {$contract->ends_on->format('j M Y')}");
            Notification::send($this->team($contract), new OfficeNotification('A contract was renewed by itself', "{$contract->number}, {$contract->client->name}. It now runs until {$contract->ends_on->format('j M Y')}.", $contract->approvalUrl(), mail: true));
        }

        return $contract;
    }

    private function remind(Contract $contract): void
    {
        $left = (int) today()->diffInDays($contract->noticeDay(), false);
        $step = collect(Contract::REMIND)->filter(fn ($d) => $left <= $d)->min();

        // The column remembers the last step, so a weekend or a day without the server skips nothing.
        if ($step === null || ($contract->reminded !== null && $contract->reminded <= $step) || $this->renewal($contract)) {
            return;
        }

        $contract->update(['reminded' => $step]);
        $end = $contract->ends_on->format('j M Y');
        $day = $contract->noticeDay()->format('j M Y');
        $text = $contract->renewal === 'automatic' ? "It renews by itself. The last day to stop it is {$day}." : ($left < 0 ? "It ends on {$end}." : "It ends on {$end}. The last day of notice is {$day}.");
        Notification::send($this->team($contract), new OfficeNotification($contract->renewal === 'automatic' ? 'A contract is about to renew' : 'A contract is about to end', "{$contract->number}, {$contract->client->name}. {$text}", $contract->approvalUrl(), mail: true));
    }

    public function stopPlan(Contract $contract, string $day): void
    {
        $plan = $contract->plan;

        if ($plan?->active) {
            $plan->update(['ends_on' => $day, 'active' => $plan->next_on->toDateString() <= $day]);
        }
    }

    /** @return Collection<int, User> whoever answers for the contract, or everybody in sales */
    public function team(Contract $contract): Collection
    {
        $people = User::active()->whereKey(array_filter([$contract->owner_id ?? $contract->user_id]))->get();

        return $people->isEmpty() ? User::active()->permission('crm.manage')->get() : $people;
    }

    public static function pdf(Contract $contract): \Barryvdh\DomPDF\PDF
    {
        $contract->load('client', 'approvals.decider:id,name,job_title', 'approvals.signatures');
        $signed = in_array($contract->status, ['approved', 'sent', 'active', 'declined'], true) ? $contract->approvals->where('decision', 'approved')->last() : null;

        return Pdf::loadView('pdf.contract', ['contract' => $contract, 'company' => Setting::company(), 'client' => $contract->client, 'approval' => $signed]);
    }

    /** The same day some months later. A contract that ends on the last day of a month goes on doing so. */
    private function later(CarbonImmutable $end, int $months): CarbonImmutable
    {
        return $end->addDay()->addMonthsNoOverflow($months)->subDay();
    }

    private function months(Contract $contract): int
    {
        return max(1, (int) round($contract->starts_on->diffInMonths($contract->ends_on->copy()->addDay())));
    }

    /** Runs the change only while the contract is still in one of these states. */
    private function change(Contract $contract, array $from, callable $change): void
    {
        DB::transaction(function () use ($contract, $from, $change) {
            $locked = Contract::with('client')->lockForUpdate()->findOrFail($contract->id);
            abort_unless(in_array($locked->status, $from, true), 422, 'This contract has changed in the meantime.');
            $change($locked);
        });
    }
}
