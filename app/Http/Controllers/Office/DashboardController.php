<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\Attendance;
use App\Models\Bill;
use App\Models\Expense;
use App\Models\Interview;
use App\Models\Invoice;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\Parcel;
use App\Models\PhoneMessage;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\Task;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $spending = $user->can('spending.approve');
        $projects = $user->can('open.projects');
        $meets = $user->can('open.meetings');

        return Inertia::render('office/dashboard', [
            'attendance' => app(AttendanceService::class)->current($user),
            'signature' => AttendanceService::signatureRequired(),
            // Closed modules leave no trace here either.
            'open' => ['projects' => $projects, 'meetings' => $meets, 'attendance' => $user->can('open.attendance')],
            'tasks' => ! $projects ? [] : Task::with('project:id,name,key')->where('assignee_id', $user->id)->where('status', '!=', 'done')
                ->orderByRaw('due_on IS NULL')->orderBy('due_on')->limit(6)->get(),
            'meetings' => ! $meets ? [] : Meeting::with('room:id,name')->visibleTo($user)->where('ends_at', '>=', now())->where('starts_at', '<', now()->addWeek())->orderBy('starts_at')->limit(5)->get(),
            'announcements' => Announcement::with('user:id,name')->orderByDesc('pinned')->latest('id')->limit(3)->get(),
            'taskStatus' => ! $projects ? [] : Task::whereIn('project_id', Project::visibleTo($user)->where('status', '!=', 'archived')->where('is_template', false)->select('id'))
                ->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status'),
            'team' => $user->can('people.manage') ? $this->teamToday() : null,
            'stats' => array_filter([
                'Active projects' => ! $projects ? null : Project::visibleTo($user)->where('status', 'active')->where('is_template', false)->count(),
                'Open tasks' => ! $projects ? null : Task::where('assignee_id', $user->id)->where('status', '!=', 'done')->count(),
                'Overdue tasks' => ! $projects ? null : Task::where('assignee_id', $user->id)->where('status', '!=', 'done')->whereDate('due_on', '<', today())->count(),
                'Leave to approve' => $user->can('leave.approve') ? LeaveRequest::where('status', 'pending')->where('user_id', '!=', $user->id)->count() : null,
                'Spending to approve' => $spending ? Expense::where('status', 'pending')->where('user_id', '!=', $user->id)->count() + PurchaseRequest::where('status', 'pending')->where('user_id', '!=', $user->id)->count() : null,
                'New leads' => $user->can('crm.manage') ? Lead::where('status', 'new')->count() : null,
                'Overdue invoices' => $user->can('finance.manage') ? Invoice::where('status', 'sent')->whereDate('due_on', '<', today())->get()->filter(fn ($i) => $i->balance() > 0)->count() : null,
                'Bills to approve' => $spending ? Bill::where('status', 'pending')->where('user_id', '!=', $user->id)->count() : null,
                'New applications' => $user->can('careers.manage') ? JobApplication::where('status', 'received')->count() : null,
                'Offers to approve' => $user->can('payroll.approve') ? JobOffer::where('status', 'pending')->where('user_id', '!=', $user->id)->count() : null,
                'Candidates to assess' => Assessment::givenTo($user)->waiting()->count() ?: null,
                'Scorecards to fill in' => Interview::waitingFor($user)->count() ?: null,
                'Meetings to answer' => $meets ? ($user->meetings()->where('starts_at', '>', now())->wherePivotNull('answer')->count() ?: null) : null,
                'Action points' => $meets ? (MeetingAction::open()->where('user_id', $user->id)->count() ?: null) : null,
                'My visitors here' => Visitor::inside()->where('host_id', $user->id)->count() ?: null,
                'Messages for me' => PhoneMessage::where('user_id', $user->id)->whereNull('done_at')->count() ?: null,
                'Parcels to collect' => Parcel::where('user_id', $user->id)->where('direction', 'in')->whereNull('done_at')->count() ?: null,
                'Visitors in office' => $user->can('reception.manage') ? Visitor::inside()->count() : null,
            ], fn ($v) => $v !== null),
        ]);
    }

    /** @return array{present: int, leave: int, absent: int} */
    private function teamToday(): array
    {
        $staff = User::active()->pluck('id');
        $present = Attendance::whereDate('date', today())->whereIn('user_id', $staff)->pluck('user_id');
        $leave = LeaveRequest::where('status', 'approved')->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())
            ->whereIn('user_id', $staff->diff($present))->distinct()->count('user_id');

        return ['present' => $present->count(), 'leave' => $leave, 'absent' => $staff->count() - $present->count() - $leave];
    }
}
