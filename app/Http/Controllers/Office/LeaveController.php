<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\ApprovalService;
use App\Services\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaveController extends Controller
{
    public function __construct(private ApprovalService $approvals, private LeaveService $leave) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = $user->can('leave.approve') || $user->can('people.manage');

        return Inertia::render('office/leave', [
            'balances' => $this->leave->balances($user, now()->year),
            'team' => $all ? $this->leave->team(now()->year) : [],
            'adjustments' => $user->can('people.manage') ? LeaveAdjustment::with('user:id,name', 'type:id,name', 'adder:id,name')->latest('id')->limit(100)->get() : [],
            'users' => $user->can('people.manage') ? User::options() : [],
            'types' => LeaveType::orderBy('name')->get(),
            'requests' => LeaveRequest::with('user:id,name', 'type:id,name', 'attachments', 'approvals.decider:id,name')
                ->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(30),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $leave = $this->leave->request($request->user(), $this->dates($request));
        $this->proof($request, $leave);
        $this->approvals->submitted($leave->load('user'));

        return $this->done('Leave request submitted.');
    }

    public function update(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->user_id === $request->user()->id, 403);
        $this->leave->request($request->user(), $this->dates($request), $leave);
        $this->proof($request, $leave);

        return $this->done('Leave request changed.');
    }

    /** Takes back leave that was approved, for example when plans change. The days return to the balance. */
    public function revoke(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($request->user()->can('leave.approve') && $leave->user_id !== $request->user()->id, 403);

        if ($leave->ends_on->isPast() && ! $leave->ends_on->isToday()) {
            throw ValidationException::withMessages(['decision' => 'This leave is already over.']);
        }

        abort_unless(LeaveRequest::whereKey($leave->id)->where('status', 'approved')->update(['status' => 'cancelled']), 422, 'Only approved leave can be taken back.');
        $leave->approvals()->create(['decision' => 'cancelled', 'decided_by' => $request->user()->id]);
        $leave->load('user')->user->notify(new OfficeNotification('Leave taken back', "{$request->user()->name} cancelled your leave from {$leave->starts_on->format('j M Y')}.", '/office/leave', mail: true));

        return $this->done('Leave taken back.');
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', $this->activeUser()], 'leave_type_id' => ['required', 'exists:leave_types,id'], 'year' => ['required', 'integer', 'between:2020,2100'], 'days' => ['required', 'integer', 'between:-366,366', 'not_in:0'], 'reason' => ['required', 'string', 'max:255']]);
        $this->notOwn($request, (int) $data['user_id']);
        LeaveAdjustment::create([...$data, 'added_by' => $request->user()->id]);

        return $this->done('Leave days changed.');
    }

    public function destroyAdjustment(Request $request, LeaveAdjustment $adjustment): RedirectResponse
    {
        $this->notOwn($request, $adjustment->user_id);
        $adjustment->delete();

        return $this->done('Change removed.');
    }

    public function destroyType(LeaveType $type): RedirectResponse
    {
        if ($type->requests()->exists()) {
            throw ValidationException::withMessages(['type' => 'People already used this leave type, so it has to stay.']);
        }

        $type->delete();

        return $this->done('Leave type removed.');
    }

    private function notOwn(Request $request, int $userId): void
    {
        if ($userId === $request->user()->id) {
            throw ValidationException::withMessages(['user_id' => 'Somebody else has to change your own leave days.']);
        }
    }

    private function proof(Request $request, LeaveRequest $leave): void
    {
        if ($request->hasFile('proof')) {
            $leave->attach($request->file('proof'), $request->user()->id);
        }
    }

    private function dates(Request $request): array
    {
        $data = $request->validate([
            'proof' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')],
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        unset($data['proof']);

        return $data;
    }

    public function decide(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->approvals->decide($leave->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

        return $this->done('Decision saved.');
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $this->approvals->cancel($leave, $request->user());

        return $this->done('Request cancelled.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        LeaveType::create($this->type($request));

        return $this->done('Leave type added.');
    }

    public function updateType(Request $request, LeaveType $type): RedirectResponse
    {
        $type->update($this->type($request, $type));

        return $this->done('Leave type updated.');
    }

    private function type(Request $request, ?LeaveType $type = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('leave_types')->ignore($type)],
            'days' => ['required', 'integer', 'min:0', 'max:366'],
            'pay_percent' => ['required', 'integer', 'between:0,100'],
            'cycle_years' => ['required', 'integer', 'between:1,5'],
            'calendar_days' => ['required', 'boolean'],
            'accrues' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
