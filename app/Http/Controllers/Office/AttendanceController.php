<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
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
}
