<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Room;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $first = CarbonImmutable::createFromFormat('!Y-m', $month);
        [$from, $to] = [$first->startOfWeek(), $first->endOfMonth()->endOfWeek()];

        return Inertia::render('office/calendar', [
            'month' => $month,
            'meetings' => Meeting::visibleTo($user)->with('room:id,name', 'organizer:id,name', 'attendees:id,name')
                ->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)->orderBy('starts_at')->get(),
            // Colleagues see who is away, not the kind of leave.
            'leave' => LeaveRequest::with('user:id,name')->where('status', 'approved')->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)
                ->get()->map(fn ($l) => ['id' => $l->id, 'user' => $l->user->name, 'starts_on' => $l->starts_on->toDateString(), 'ends_on' => $l->ends_on->toDateString()]),
            'tasks' => Task::where('assignee_id', $user->id)->where('status', '!=', 'done')->whereBetween('due_on', [$from->toDateString(), $to->toDateString()])->get(['id', 'title', 'due_on']),
            'rooms' => Room::orderBy('name')->get(['id', 'name', 'capacity', 'location']),
            'users' => User::options(),
        ]);
    }
}
