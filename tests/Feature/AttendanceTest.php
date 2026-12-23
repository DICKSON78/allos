<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function sign(array $data = []): array
    {
        return ['signature' => self::SIGNATURE, ...$data];
    }

    private function month(User $user, string $month): array
    {
        return app(AttendanceService::class)->month(collect([$user]), CarbonImmutable::parse("{$month}-01"))[$user->id];
    }

    public static function badSignatures(): array
    {
        return [[''], ['[]'], ['[[1,2]]'], ['[[1,2,3]]'], ['[[1,2,900,4,5,6,7,8,9,10,11,12,13,14,15,16]]'], ['[["<script>",2,3,4,5,6,7,8,9,10,11,12,13,14,15,16]]'], ['{"typed":"Somebody Else"}'], ['not json']];
    }

    #[DataProvider('badSignatures')]
    public function test_check_in_needs_a_real_signature(string $signature): void
    {
        $this->actingAs($this->person())->post('/office/attendance/in', ['signature' => $signature])->assertSessionHasErrors('signature');
        $this->assertSame(0, Attendance::count());
    }

    public function test_a_late_day_with_signatures_and_extra_time(): void
    {
        $user = $this->person('Staff', ['name' => 'Asha Juma', 'started_on' => '2026-11-01']);
        $this->travelTo('2026-11-10 08:25');
        $this->actingAs($user)->post('/office/attendance/in', $this->sign(['place' => 'field', 'note' => 'Client visit']))->assertSessionHasNoErrors();
        $this->post('/office/attendance/in', $this->sign())->assertSessionHasNoErrors();
        $this->travelTo('2026-11-10 18:30');
        $this->post('/office/attendance/out', ['signature' => '{"typed":"asha juma"}'])->assertSessionHasNoErrors();
        $this->post('/office/attendance/out', $this->sign())->assertStatus(422);

        $record = Attendance::sole();
        $this->assertSame([25, 90, 545, 'field'], [$record->late(), $record->extra(), $record->worked(), $record->place]);
        $this->assertSame(['check_in', 'check_out'], $record->signatures->pluck('purpose')->all());
        $this->assertNull($record->signatures[1]->strokes);
        $this->actingAs($this->person('HR', ['name' => 'ZZ last in the list']))->get('/office/attendance/team?date=2026-11-10')->assertInertia(fn ($p) => $p->has('people.0.signatures', 2)->missing('people.0.signatures.0.ip'));
    }

    public function test_night_shift_belongs_to_the_day_it_started(): void
    {
        [$hr, $user] = [$this->person('HR'), $this->person('Staff', ['started_on' => '2026-11-01'])];
        $shift = ['name' => 'Night', 'starts_at' => '22:00', 'ends_at' => '06:00', 'break_minutes' => 30, 'grace_minutes' => 5, 'days' => [1, 2, 3, 4, 5], 'is_default' => false];
        $this->actingAs($hr)->post('/office/schedule/shifts', $shift)->assertSessionHasNoErrors();
        $night = Shift::firstWhere('name', 'Night');
        $this->put("/office/schedule/shifts/{$night->id}/people", ['user_ids' => [$user->id]])->assertSessionHasNoErrors();

        $this->travelTo('2026-11-11 00:10');
        $this->actingAs($user->refresh())->post('/office/attendance/in', $this->sign())->assertSessionHasNoErrors();
        $this->travelTo('2026-11-11 06:00');
        $this->get('/office/attendance')->assertInertia(fn ($p) => $p->where('today.checked_out_at', null));
        $this->post('/office/attendance/out', $this->sign())->assertSessionHasNoErrors();
        $record = Attendance::sole();
        $this->assertSame(['2026-11-10', 130, 0, 320], [$record->date->toDateString(), $record->late(), $record->extra(), $record->worked()]);

        // A new timetable does not rewrite the past.
        $this->actingAs($hr)->put("/office/schedule/shifts/{$night->id}", [...$shift, 'starts_at' => '23:00'])->assertSessionHasNoErrors();
        $this->assertSame(130, $record->refresh()->late());
        $default = Shift::firstWhere('is_default', true);
        $this->delete("/office/schedule/shifts/{$default->id}")->assertSessionHasErrors('shift');
        $this->put("/office/schedule/shifts/{$night->id}", [...$shift, 'is_default' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, Shift::where('is_default', true)->count());
    }

    public function test_absence_leave_and_holidays_are_told_apart(): void
    {
        $user = $this->person('Staff', ['started_on' => '2025-01-01', 'created_at' => '2026-12-07 09:00']);
        $this->travelTo('2026-12-15 12:00');
        $this->actingAs($this->person('HR'))->post('/office/schedule/holidays/usual', ['year' => 2026])->assertSessionHasNoErrors();
        $this->assertSame(['2026-04-03', '2026-04-05'], [Holiday::firstWhere('name', 'Good Friday')->date->toDateString(), Holiday::firstWhere('name', 'Easter Sunday')->date->toDateString()]);
        $type = LeaveType::first();
        LeaveRequest::create(['user_id' => $user->id, 'leave_type_id' => $type->id, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-11', 'days' => 2, 'status' => 'approved']);
        $days = collect($this->month($user, '2026-12')['days'])->pluck('status', 'date');
        $this->assertSame(['none', 'absent', 'absent', 'holiday', 'leave', 'day_off', 'absent', 'expected'], $days->only(['2026-12-04', '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-12', '2026-12-14', '2026-12-15'])->values()->all());

        // Christmas is a Friday in 2026, so this week uses four days of leave.
        $type->update(['calendar_days' => false]);
        $this->actingAs($user)->post('/office/leave', ['leave_type_id' => $type->id, 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-27'])->assertSessionHasNoErrors();
        $this->assertSame(4, LeaveRequest::latest('id')->value('days'));
    }

    public function test_a_check_in_after_the_shift_is_not_overtime_before_it(): void
    {
        $this->travelTo('2026-11-10 22:00');
        $this->actingAs($this->person())->post('/office/attendance/in', $this->sign())->assertSessionHasNoErrors();
        $this->travelTo('2026-11-10 22:30');
        $this->post('/office/attendance/out', $this->sign())->assertSessionHasNoErrors();
        $this->assertSame([30, 30, 0], [Attendance::sole()->worked(), Attendance::sole()->extra(), Attendance::sole()->early()]);
    }

    public function test_correction_request_changes_the_day_after_approval(): void
    {
        [$user, $manager] = [$this->person(), $this->person('Manager')];
        $this->travelTo('2026-11-12 12:00');
        $this->actingAs($user)->post('/office/attendance/corrections', ['date' => '2026-11-10', 'in' => '08:00', 'out' => '17:00', 'reason' => 'Forgot'])->assertSessionHasNoErrors();
        $correction = AttendanceCorrection::sole();
        $this->post("/office/attendance/corrections/{$correction->id}/decide", ['approve' => true])->assertForbidden();
        $this->assertSame(0, Attendance::count());
        $this->actingAs($manager)->post("/office/attendance/corrections/{$correction->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame([480, $manager->id, 'Forgot'], [Attendance::sole()->worked(), Attendance::sole()->edited_by, Attendance::sole()->note]);
    }

    public function test_timesheet_is_signed_by_two_people_and_closes_the_month(): void
    {
        [$user, $manager, $hr, $other] = [$this->person('Staff', ['started_on' => '2026-11-01']), $this->person('Manager'), $this->person('HR'), $this->person()];
        $this->travelTo('2026-11-10 12:00');
        $this->actingAs($user)->post('/office/timesheets', $this->sign(['month' => '2026-11']))->assertSessionHasErrors('month');
        $this->travelTo('2026-11-30 18:00');
        $day = ['user_id' => $user->id, 'date' => '2026-11-10', 'in' => '08:00', 'out' => '17:00'];
        $this->actingAs($hr)->post('/office/attendance', $day)->assertSessionHasNoErrors();

        $this->actingAs($user)->post('/office/timesheets', $this->sign(['month' => '2026-11']))->assertSessionHasNoErrors();
        $this->post('/office/timesheets', $this->sign(['month' => '2026-11']))->assertSessionHasErrors('month');
        $sheet = Timesheet::sole();
        $url = "/office/timesheets/{$sheet->id}";
        $this->assertSame([1, 480], [$sheet->content['totals']['present'], $sheet->content['totals']['worked']]);
        $this->post("{$url}/approve", $this->sign())->assertForbidden();
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->get("{$url}/pdf")->assertForbidden();

        // Closed for everyone until it is returned.
        $this->actingAs($hr)->post('/office/attendance', [...$day, 'out' => '19:00'])->assertSessionHasErrors('date');
        $this->delete('/office/attendance/'.Attendance::sole()->id)->assertSessionHasErrors('date');
        $this->actingAs($manager)->post("{$url}/return", ['comment' => 'Out time is wrong'])->assertSessionHasNoErrors();
        $this->actingAs($hr)->post('/office/attendance', [...$day, 'out' => '19:00'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/office/timesheets', $this->sign(['month' => '2026-11']))->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("{$url}/approve", ['signature' => ''])->assertSessionHasErrors('signature');
        $this->post("{$url}/approve", $this->sign())->assertSessionHasNoErrors();
        $sheet = $sheet->fresh('signatures');
        $this->assertSame(['approved', 600, true], [$sheet->status, $sheet->content['totals']['worked'], $sheet->intact()]);
        $this->assertSame(['employee', 'manager'], $sheet->signatures->pluck('purpose')->all());
        $this->get($url)->assertInertia(fn ($p) => $p->where('timesheet.intact', true)->missing('timesheet.signatures.0.ip'));
        $this->get("{$url}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        $sheet->update(['content' => [...$sheet->content, 'totals' => [...$sheet->content['totals'], 'worked' => 9999]]]);
        $this->assertFalse($sheet->fresh('signatures')->intact());
    }

    public function test_signing_at_the_door_can_be_switched_off(): void
    {
        $this->actingAs($this->person('Manager'))->put('/office/schedule/signature', ['required' => false])->assertForbidden();
        $this->actingAs($this->person('HR'))->put('/office/schedule/signature', ['required' => false])->assertSessionHasNoErrors();
        $this->actingAs($this->person())->post('/office/attendance/in')->assertSessionHasNoErrors();
        $this->assertSame(1, Attendance::count());
    }
}
