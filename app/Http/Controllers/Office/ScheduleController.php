<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Shifts, public holidays and the signing rule. */
class ScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']])['year'] ?? now()->year);

        return Inertia::render('office/attendance/schedule', [
            'year' => $year,
            'shifts' => Shift::orderByDesc('is_default')->orderBy('name')->get(),
            'holidays' => Holiday::whereYear('date', $year)->orderBy('date')->get(),
            'people' => User::active()->orderBy('name')->get(['id', 'name', 'shift_id']),
            'signature' => AttendanceService::signatureRequired(),
        ]);
    }

    public function storeShift(Request $request): RedirectResponse
    {
        $this->saveShift(new Shift, $request);

        return $this->done('Shift added.');
    }

    public function updateShift(Request $request, Shift $shift): RedirectResponse
    {
        $this->saveShift($shift, $request);

        return $this->done('Shift updated. Days already recorded keep the old times.');
    }

    public function destroyShift(Shift $shift): RedirectResponse
    {
        if ($shift->is_default) {
            throw ValidationException::withMessages(['shift' => 'Make another shift the usual one first.']);
        }

        $shift->delete();

        return $this->done('Shift removed. Its people follow the usual shift now.');
    }

    /** Puts exactly these people on a shift. The others go back to the usual one. */
    public function people(Request $request, Shift $shift): RedirectResponse
    {
        $ids = $request->validate(['user_ids' => ['present', 'array'], 'user_ids.*' => ['integer', $this->activeUser()]])['user_ids'];
        DB::transaction(function () use ($shift, $ids) {
            User::where('shift_id', $shift->id)->whereNotIn('id', $ids)->update(['shift_id' => null]);
            User::whereKey($ids)->update(['shift_id' => $shift->id]);
        });

        return $this->done('People saved.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        Holiday::create($this->holiday($request));

        return $this->done('Holiday added.');
    }

    public function updateHoliday(Request $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($this->holiday($request, $holiday));

        return $this->done('Holiday updated.');
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return $this->done('Holiday removed.');
    }

    public function usualHolidays(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']])['year'];

        foreach (AttendanceService::usualHolidays($year) as $date => $name) {
            Holiday::firstOrCreate(['date' => $date], ['name' => $name]);
        }

        return $this->done('Holidays added. Add Eid and Maulid yourself, their dates depend on the moon.');
    }

    public function signature(Request $request): RedirectResponse
    {
        Setting::put(['attendance_signature' => $request->validate(['required' => ['required', 'boolean']])['required'] ? '1' : '0']);

        return $this->done('Saved.');
    }

    private function saveShift(Shift $shift, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('shifts')->ignore($shift)], 'starts_at' => ['required', 'date_format:H:i'], 'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
            'break_minutes' => ['required', 'integer', 'between:0,240'], 'grace_minutes' => ['required', 'integer', 'between:0,120'],
            'days' => ['required', 'array', 'min:1'], 'days.*' => ['integer', 'between:1,7'], 'is_default' => ['required', 'boolean'],
        ]);
        $data['days'] = collect($data['days'])->map(intval(...))->unique()->sort()->values()->all();

        if ($shift->is_default && ! $data['is_default']) {
            throw ValidationException::withMessages(['is_default' => 'Make another shift the usual one instead.']);
        }

        DB::transaction(function () use ($shift, $data) {
            if ($data['is_default']) {
                Shift::where('is_default', true)->update(['is_default' => false]);
            }

            $shift->fill($data)->save();
        });
    }

    private function holiday(Request $request, ?Holiday $holiday = null): array
    {
        return $request->validate(['date' => ['required', 'date_format:Y-m-d', Rule::unique('holidays')->ignore($holiday)], 'name' => ['required', 'string', 'max:255']]);
    }
}
