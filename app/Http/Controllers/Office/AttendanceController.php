<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Overtime;
use App\Models\Timesheet;
use App\Models\User;
use App\Rules\SignatureRule;
use App\Services\ApprovalService;
use App\Services\AttendanceService;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance, private ApprovalService $approvals) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $month = $this->monthOf($request);

        return Inertia::render('office/attendance/index', [
            'month' => $month->format('Y-m'),
            'today' => $this->attendance->current($user),
            'signature' => AttendanceService::signatureRequired(),
            'shift' => $this->attendance->shift($user),
            'overview' => $this->attendance->month(collect([$user]), $month)[$user->id],
            'timesheet' => Timesheet::where('user_id', $user->id)->whereDate('month', $month)->first(['id', 'status', 'comment']),
            'canSign' => TimesheetController::ready($month),
            'claimed' => Overtime::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])->whereBetween('worked_on', [$month, $month->endOfMonth()])->pluck('worked_on')->map->toDateString(),
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $data = $request->validate(['place' => ['nullable', Rule::in(Attendance::PLACES)], 'note' => ['nullable', 'string', 'max:255'], 'signature' => $this->signature()]);

        DB::transaction(function () use ($request, $data) {
            $record = $this->attendance->checkIn($request->user(), ['place' => $data['place'] ?? 'office', 'note' => $data['note'] ?? null]);

            if ($record->wasRecentlyCreated && $request->filled('signature')) {
                $record->sign($request, 'check_in');
            }
        });

        return $this->done('Checked in.');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $request->validate(['signature' => $this->signature()]);

        DB::transaction(function () use ($request) {
            $record = $this->attendance->open($request->user());
            abort_unless($record && Attendance::whereKey($record->id)->whereNull('checked_out_at')->update(['checked_out_at' => now()]), 422, 'You have not checked in today.');

            if ($request->filled('signature')) {
                $record->sign($request, 'check_out');
            }
        });

        return $this->done('Checked out.');
    }

    /** Who is in, late, away or missing on one day. */
    public function team(Request $request): Response
    {
        $day = CarbonImmutable::parse($request->validate(['date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']])['date'] ?? today());
        $people = $this->people();
        $month = $this->attendance->month($people, $day->startOfMonth());
        $records = Attendance::with('signatures', 'editor:id,name')->whereDate('date', $day)->get()->keyBy('user_id');

        return Inertia::render('office/attendance/team', [
            'date' => $day->toDateString(),
            'people' => $people->map(fn (User $u) => [
                ...$u->only('id', 'name', 'job_title'), 'department' => $u->department?->name, 'shift' => $this->attendance->shift($u)?->name, 'day' => $month[$u->id]['days'][$day->day - 1],
                'record_id' => $records->get($u->id)?->id, 'signatures' => $records->get($u->id)?->signatures ?? [], 'editor' => $records->get($u->id)?->editor?->name,
            ]),
        ]);
    }

    public function report(Request $request): Response
    {
        $month = $this->monthOf($request);
        $people = $this->people();
        $rows = $this->attendance->month($people, $month);
        $sheets = Timesheet::whereDate('month', $month)->get(['id', 'user_id', 'status'])->keyBy('user_id');

        return Inertia::render('office/attendance/report', [
            'month' => $month->format('Y-m'),
            'people' => $people->map(fn (User $u) => [...$u->only('id', 'name'), 'department' => $u->department?->name, 'totals' => $rows[$u->id]['totals'], 'days' => array_map(fn ($d) => ['date' => $d['date'], 'status' => $d['status']], $rows[$u->id]['days']), 'timesheet' => $sheets->get($u->id)]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->monthOf($request);
        $people = $this->people();
        $rows = $this->attendance->month($people, $month);
        $hours = fn (int $minutes) => round($minutes / 60, 2);

        return Csv::download("attendance-{$month->format('Y-m')}", ['Employee', 'Department', 'Days present', 'Days late', 'Days absent', 'Leave', 'Holidays', 'Hours worked', 'Hours late', 'Hours left early', 'Extra hours', 'Days without check-out'],
            $people->map(function (User $u) use ($rows, $hours) {
                $t = $rows[$u->id]['totals'];

                return [$u->name, $u->department?->name, $t['present'], $t['late_days'], $t['absent'], $t['leave'], $t['holidays'], $hours($t['worked']), $hours($t['late']), $hours($t['early']), $hours($t['extra']), $t['open']];
            }));
    }

    /** Adds or corrects one day, for example when somebody forgot to check in or out. */
    public function correct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'in' => ['required', 'date_format:H:i'], 'out' => ['nullable', 'date_format:H:i'], 'note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->attendance->set(User::findOrFail($data['user_id']), $data['date'], $data['in'], $data['out'] ?? null, $request->user()->id, $data['note'] ?? null);

        return $this->done('Attendance saved.');
    }

    public function destroy(Attendance $attendance): RedirectResponse
    {
        $this->attendance->mustBeOpen($attendance->user_id, $attendance->date->toDateString());
        $attendance->signatures()->delete();
        $attendance->delete();

        return $this->done('Attendance removed.');
    }

    public function corrections(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('office/attendance/corrections', [
            'corrections' => AttendanceCorrection::with('user:id,name', 'approvals.decider:id,name')->when(! $user->can('leave.approve'), fn ($q) => $q->where('user_id', $user->id))
                ->orderByRaw("status = 'pending' desc")->latest('id')->paginate(30),
        ]);
    }

    public function requestCorrection(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'in' => ['required', 'date_format:H:i'],
            'out' => ['nullable', 'date_format:H:i'], 'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->attendance->mustBeOpen($request->user()->id, $data['date']);
        $correction = AttendanceCorrection::create([...$data, 'user_id' => $request->user()->id, 'status' => 'pending']);
        $this->approvals->submitted($correction->load('user'));

        return $this->done('Correction sent for approval.');
    }

    public function decideCorrection(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);

        DB::transaction(function () use ($request, $correction, $data) {
            $this->approvals->decide($correction->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

            if ($data['approve']) {
                $this->attendance->set($correction->user, $correction->date->toDateString(), substr($correction->in, 0, 5), $correction->out ? substr($correction->out, 0, 5) : null, $request->user()->id, mb_substr($correction->reason, 0, 255));
            }
        });

        return $this->done('Decision saved.');
    }

    public function cancelCorrection(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $this->approvals->cancel($correction, $request->user());

        return $this->done('Request cancelled.');
    }

    private function monthOf(Request $request): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m'));
    }

    private function people()
    {
        return User::active()->with('department:id,name')->orderBy('name')->get();
    }

    private function signature(): array
    {
        return [AttendanceService::signatureRequired() ? 'required' : 'nullable', 'string', new SignatureRule];
    }
}
