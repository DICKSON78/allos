<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        $all = $request->user()->can('people.manage');

        return Inertia::render('office/attendance', [
            'month' => $month,
            'today' => Attendance::where('user_id', $request->user()->id)->whereDate('date', today())->first(),
            'users' => $all ? User::options() : [],
            'records' => Attendance::with('user:id,name')->when(! $all, fn ($q) => $q->where('user_id', $request->user()->id))
                ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->orderByDesc('date')->orderBy('checked_in_at')->get(),
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        Attendance::firstOrCreate(['user_id' => $request->user()->id, 'date' => today()->toDateString()], ['checked_in_at' => now()]);

        return $this->done('Checked in.');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $updated = Attendance::where('user_id', $request->user()->id)->whereDate('date', today())->whereNull('checked_out_at')->update(['checked_out_at' => now()]);
        abort_unless($updated, 422, 'You have not checked in today.');

        return $this->done('Checked out.');
    }

    /** Adds or corrects one day, for example when somebody forgot to check in or out. */
    public function correct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'in' => ['required', 'date_format:H:i'], 'out' => ['nullable', 'date_format:H:i', 'after:in'],
        ]);
        Attendance::updateOrCreate(['user_id' => $data['user_id'], 'date' => $data['date']], [
            'checked_in_at' => "{$data['date']} {$data['in']}:00", 'checked_out_at' => empty($data['out']) ? null : "{$data['date']} {$data['out']}:00",
        ]);

        return $this->done('Attendance saved.');
    }

    public function destroy(Attendance $attendance): RedirectResponse
    {
        $attendance->delete();

        return $this->done('Attendance removed.');
    }
}
