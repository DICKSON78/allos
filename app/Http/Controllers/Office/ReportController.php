<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\TimeLog;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /** report => permission needed on top of reports.view */
    private const REPORTS = ['attendance' => 'leave.approve', 'leave' => 'leave.approve', 'time' => 'projects.view-all', 'expenses' => 'spending.approve', 'invoices' => 'finance.manage'];

    public function index(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $user = $request->user();
        $finance = $user->can('spending.approve');

        return Inertia::render('office/reports', [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'reports' => array_keys(array_filter(self::REPORTS, fn ($p) => $user->can($p))),
            'projects' => $user->can('projects.view-all') ? Project::whereNot('status', 'archived')->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])->orderBy('name')->get(['id', 'name']) : [],
            'expenses' => $finance ? Expense::whereIn('status', ['approved', 'paid'])->whereBetween('spent_on', [$from, $to])->selectRaw('category, currency, sum(amount) as total')->groupBy('category', 'currency')->orderByDesc('total')->get() : [],
            'invoiced' => $user->can('finance.manage') ? Invoice::with('payments')->where('status', 'sent')->whereBetween('issued_on', [$from, $to])->get()->groupBy('currency')
                ->map(fn ($g, $c) => ['currency' => $c, 'total' => $g->sum('total'), 'paid' => $g->sum(fn ($i) => $i->paid())])->values() : [],
        ]);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        abort_unless(isset(self::REPORTS[$report]), 404);
        abort_unless($request->user()->can(self::REPORTS[$report]), 403);
        [$from, $to] = $this->range($request);
        [$head, $rows] = $this->{$report}($from, $to);

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $head, escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }

            fclose($out);
        }, "{$report}-{$from->toDateString()}-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stops spreadsheets from running user text as a formula. */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && ! is_numeric($value) && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }

    private function attendance($from, $to): array
    {
        return [['Date', 'Employee', 'In', 'Out', 'Hours'], Attendance::with('user:id,name')->whereBetween('date', [$from, $to])->orderBy('date')->lazy()->map(fn ($a) => [
            $a->date->toDateString(), $a->user->name, $a->checked_in_at->format('H:i'), $a->checked_out_at?->format('H:i'), $a->checked_out_at ? round($a->checked_in_at->diffInMinutes($a->checked_out_at) / 60, 2) : null])];
    }

    private function leave($from, $to): array
    {
        return [['Employee', 'Type', 'From', 'To', 'Days', 'Status'], LeaveRequest::with('user:id,name', 'type:id,name')->whereBetween('starts_on', [$from, $to])->orderBy('starts_on')->lazy()->map(fn ($l) => [
            $l->user->name, $l->type->name, $l->starts_on->toDateString(), $l->ends_on->toDateString(), $l->days, $l->status])];
    }

    private function time($from, $to): array
    {
        return [['Date', 'Employee', 'Project', 'Task', 'Hours', 'Note'], TimeLog::with('user:id,name', 'task.project:id,name')->whereBetween('worked_on', [$from, $to])->orderBy('worked_on')->lazy()->map(fn ($t) => [
            $t->worked_on->toDateString(), $t->user->name, $t->task->project->name, $t->task->title, round($t->minutes / 60, 2), $t->note])];
    }

    private function expenses($from, $to): array
    {
        return [['Date', 'Employee', 'Category', 'Description', 'Currency', 'Amount', 'Status'], Expense::with('user:id,name')->whereBetween('spent_on', [$from, $to])->orderBy('spent_on')->lazy()->map(fn ($e) => [
            $e->spent_on->toDateString(), $e->user->name, $e->category, $e->description, $e->currency, $this->plain($e->amount, $e->currency), $e->status])];
    }

    private function invoices($from, $to): array
    {
        return [['Number', 'Client', 'Issued', 'Due', 'Currency', 'Total', 'Paid', 'Balance', 'Status'], Invoice::with('client:id,name', 'payments')->whereBetween('issued_on', [$from, $to])->orderBy('issued_on')->lazy()->map(fn ($i) => [
            $i->number, $i->client->name, $i->issued_on->toDateString(), $i->due_on->toDateString(), $i->currency, $this->plain($i->total, $i->currency), $this->plain($i->paid(), $i->currency), $this->plain($i->balance(), $i->currency), $i->displayStatus()])];
    }

    private function plain(int $amount, string $currency): string
    {
        $d = Money::decimals($currency);

        return number_format($amount / 10 ** $d, $d, '.', '');
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [CarbonImmutable::parse($data['from'] ?? now()->startOfMonth())->startOfDay(), CarbonImmutable::parse($data['to'] ?? now())->startOfDay()];
    }
}
