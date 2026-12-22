<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\ApprovalService;
use App\Services\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
            'types' => LeaveType::orderBy('name')->get(),
            'requests' => LeaveRequest::with('user:id,name', 'type:id,name', 'approvals.decider:id,name')
                ->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(30),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $leave = $this->leave->request($request->user(), $data);
        $this->approvals->submitted($leave->load('user'));

        return $this->done('Leave request submitted.');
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
            'days_per_year' => ['required', 'integer', 'min:0', 'max:366'],
            'paid' => ['required', 'boolean'],
        ]);
    }
}
