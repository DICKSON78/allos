<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Timesheet;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use App\Services\AttendanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TimesheetController extends Controller
{
    /** The last week of a month is early enough for salaries that go out before it ends. */
    public static function ready(CarbonImmutable $month): bool
    {
        return today() > $month->endOfMonth()->subDays(7);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('office/attendance/timesheets', [
            'timesheets' => Timesheet::with('user:id,name')->when(! $user->can('leave.approve'), fn ($q) => $q->where('user_id', $user->id))
                ->orderByRaw("status = 'submitted' desc")->latest('month')->latest('id')->paginate(30)
                ->through(fn (Timesheet $s) => [...$s->only('id', 'user_id', 'user', 'status'), 'month' => $s->month->toDateString(), 'totals' => $s->content['totals']]),
        ]);
    }

    public function show(Request $request, Timesheet $timesheet): Response
    {
        $this->mayOpen($request, $timesheet);

        return Inertia::render('office/attendance/timesheet', ['timesheet' => [...$timesheet->load('user:id,name,job_title', 'signatures')->toArray(), 'intact' => $timesheet->intact()]]);
    }

    /** The employee signs their own month. The days are copied, so both people sign the same thing. */
    public function store(Request $request, AttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'signature' => ['required', 'string', new SignatureRule]]);
        $user = $request->user();
        $month = CarbonImmutable::createFromFormat('!Y-m', $data['month']);

        if (! self::ready($month)) {
            throw ValidationException::withMessages(['month' => 'You can sign in the last week of the month.']);
        }

        if ($attendance->open($user) && $month->isSameMonth(now())) {
            throw ValidationException::withMessages(['month' => 'Check out first.']);
        }

        $sheet = DB::transaction(function () use ($request, $user, $month, $attendance) {
            $sheet = Timesheet::where('user_id', $user->id)->whereDate('month', $month)->lockForUpdate()->first();

            if ($sheet && $sheet->status !== 'returned') {
                throw ValidationException::withMessages(['month' => 'This month is signed already.']);
            }

            $sheet ??= new Timesheet(['user_id' => $user->id, 'month' => $month]);
            $sheet->fill(['content' => $attendance->month(collect([$user]), $month)[$user->id], 'status' => 'submitted', 'comment' => null])->save();
            $sheet->signatures()->delete();
            $sheet->refresh()->sign($request, 'employee', $sheet->signedText());

            return $sheet;
        });
        Notification::send(User::active()->permission('leave.approve')->whereKeyNot($user->id)->get(), new OfficeNotification(
            'Timesheet to sign', "{$user->name} signed the timesheet for {$month->format('F Y')}.", "/office/timesheets/{$sheet->id}"));

        return $this->done('Timesheet signed.', "/office/timesheets/{$sheet->id}");
    }

    public function approve(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $request->validate(['signature' => ['required', 'string', new SignatureRule]]);
        $this->decide($request, $timesheet, 'approved', null);

        return $this->done('Timesheet approved.');
    }

    /** Opens the month again, also after approval, so mistakes can be corrected and signed again. */
    public function giveBack(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $this->decide($request, $timesheet, 'returned', $request->validate(['comment' => ['required', 'string', 'max:1000']])['comment']);

        return $this->done('Timesheet returned.');
    }

    public function pdf(Request $request, Timesheet $timesheet): \Illuminate\Http\Response
    {
        $this->mayOpen($request, $timesheet);

        return Pdf::loadView('pdf.timesheet', ['sheet' => $timesheet->load('user', 'signatures'), 'company' => Setting::company()])
            ->download("timesheet-{$timesheet->month->format('Y-m')}-{$timesheet->user_id}.pdf");
    }

    private function decide(Request $request, Timesheet $timesheet, string $status, ?string $comment): void
    {
        $by = $request->user();

        if ($timesheet->user_id === $by->id) {
            throw ValidationException::withMessages(['signature' => 'Somebody else must approve your timesheet.']);
        }

        DB::transaction(function () use ($request, $timesheet, $status, $comment) {
            $sheet = Timesheet::lockForUpdate()->findOrFail($timesheet->id);

            if (! in_array($sheet->status, $status === 'approved' ? ['submitted'] : ['submitted', 'approved'], true)) {
                throw ValidationException::withMessages(['signature' => 'This timesheet has already been decided.']);
            }

            $sheet->update(['status' => $status, 'comment' => $comment]);

            if ($status === 'approved') {
                $sheet->sign($request, 'manager', $sheet->signedText());
            }
        });
        $timesheet->user->notify(new OfficeNotification("Timesheet {$status}", trim("{$timesheet->month->format('F Y')}, {$by->name}. {$comment}"), "/office/timesheets/{$timesheet->id}", mail: $status === 'returned'));
    }

    private function mayOpen(Request $request, Timesheet $timesheet): void
    {
        abort_unless($timesheet->user_id === $request->user()->id || $request->user()->can('leave.approve'), 403);
    }
}
