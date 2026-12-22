<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Overtime;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OvertimeController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = $user->can('leave.approve') || $user->can('payroll.view');

        return Inertia::render('office/overtime', [
            'entries' => Overtime::with('user:id,name', 'approvals.decider:id,name', 'payslip.run:id,month,status')->when(! $all, fn ($q) => $q->where('user_id', $user->id))
                ->orderByRaw("status = 'pending' desc")->latest('worked_on')->latest('id')->paginate(30)
                ->through(fn (Overtime $o) => [...$o->withoutRelations()->toArray(), 'user' => $o->user, 'approvals' => $o->approvals, 'paid_in' => $o->payslip?->run->status === 'paid' ? $o->payslip->run->month->toDateString() : null]),
            'kinds' => Overtime::KINDS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $entry = Overtime::create([...$this->validated($request), 'user_id' => $request->user()->id, 'status' => 'pending']);
        $this->approvals->submitted($entry->load('user'));

        return $this->done('Overtime sent for approval.');
    }

    public function update(Request $request, Overtime $overtime): RedirectResponse
    {
        abort_unless($overtime->user_id === $request->user()->id, 403);
        abort_unless($overtime->status === 'pending', 422, 'Only waiting requests can be changed.');
        $overtime->update($this->validated($request, $overtime));

        return $this->done('Overtime updated.');
    }

    public function decide(Request $request, Overtime $overtime): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->approvals->decide($overtime->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

        return $this->done('Decision saved.');
    }

    public function cancel(Request $request, Overtime $overtime): RedirectResponse
    {
        $this->approvals->cancel($overtime, $request->user());

        return $this->done('Request cancelled.');
    }

    private function validated(Request $request, ?Overtime $current = null): array
    {
        $data = $request->validate([
            'worked_on' => ['required', 'date', 'before_or_equal:today'], 'hours' => ['required', 'numeric', 'min:0.25', 'max:24'],
            'kind' => ['required', Rule::in(Overtime::KINDS)], 'reason' => ['required', 'string', 'max:255'],
        ]);
        $data['minutes'] = (int) round($data['hours'] * 60);
        unset($data['hours']);
        $already = Overtime::where('user_id', $request->user()->id)->whereDate('worked_on', $data['worked_on'])->whereIn('status', ['pending', 'approved'])
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))->sum('minutes');

        if ($already + $data['minutes'] > 1440) {
            throw ValidationException::withMessages(['hours' => 'That is more than 24 hours in one day.']);
        }

        return $data;
    }
}
