<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Audit;
use App\Models\SignIn;
use App\Models\User;
use App\Support\AuditLog;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditController extends Controller
{
    private const EVENTS = ['created', 'updated', 'deleted', 'exported'];

    public function index(Request $request): Response
    {
        $filter = $this->filter($request);
        $pay = $request->user()->can('payroll.view');

        return Inertia::render('office/audit/index', [
            'audits' => $this->found($filter)->latest('id')->paginate(50)->withQueryString()->through(fn (Audit $a) => $this->row($a, $pay)),
            'filter' => $filter, 'events' => self::EVENTS, 'users' => User::orderBy('name')->get(['id', 'name']),
            'types' => Audit::distinct()->orderBy('subject_type')->pluck('subject_type')->map(fn ($t) => ['id' => $t, 'name' => AuditLog::name($t)]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $pay = $request->user()->can('payroll.view');

        return Csv::download('audit-log-'.today()->toDateString(), ['Time', 'Person', 'What', 'Record', 'Number', 'Name', 'Changes', 'Address', 'Page'],
            $this->found($this->filter($request))->orderBy('id')->lazy()->map(function (Audit $a) use ($pay) {
                $r = $this->row($a, $pay);

                return [$a->created_at->toDateTimeString(), $a->actor, $a->event, $r['type'], $a->subject_id, $r['label'], collect($r['changes'])->map(fn ($c) => "{$c['field']}: {$c['old']} > {$c['new']}")->implode('; '), $a->ip, $a->path];
            }));
    }

    public function signIns(Request $request): Response
    {
        $filter = $request->validate(['result' => ['nullable', Rule::in(SignIn::RESULTS)], 'user' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);

        return Inertia::render('office/audit/sign-ins', [
            'rows' => SignIn::query()->when($filter['result'] ?? null, fn ($q, $v) => $q->where('result', $v))->when($filter['user'] ?? null, fn ($q, $v) => $q->where(['guard' => 'web', 'user_id' => $v]))
                ->when($filter['q'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereLike('email', "%{$v}%")->orWhere('ip', $v)))->latest('id')->paginate(50)->withQueryString(),
            'filter' => $filter, 'results' => SignIn::RESULTS, 'users' => User::orderBy('name')->get(['id', 'name']),
            'wrong' => SignIn::whereIn('result', ['wrong_password', 'wrong_code'])->where('created_at', '>', now()->subDay())->count(),
            'busiest' => SignIn::whereIn('result', ['wrong_password', 'wrong_code'])->where('created_at', '>', now()->subDays(7))->selectRaw('ip, COUNT(*) AS n')->groupBy('ip')->orderByDesc('n')->limit(5)->get(),
        ]);
    }

    /** @return array<string, mixed> */
    private function filter(Request $request): array
    {
        return $request->validate([
            'event' => ['nullable', Rule::in(self::EVENTS)], 'type' => ['nullable', 'string', 'max:60'], 'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function found(array $f): Builder
    {
        return Audit::query()->when($f['event'] ?? null, fn ($q, $v) => $q->where('event', $v))->when($f['type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', "{$v} 23:59:59"))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereLike('label', "%{$v}%")->orWhere('subject_id', $v)));
    }

    private function row(Audit $a, bool $pay): array
    {
        $closed = ! $pay && in_array($a->subject_type, AuditLog::PAY, true);

        return [
            ...$a->only('id', 'actor', 'event', 'subject_id', 'ip', 'path', 'created_at'), 'type' => AuditLog::name($a->subject_type), 'label' => $closed ? null : $a->label, 'closed' => $closed,
            'changes' => $closed ? [] : collect($a->changes ?? [])->map(fn ($c, $field) => ['field' => str_replace('_', ' ', (string) $field), 'old' => $this->text($c[0]), 'new' => $this->text($c[1])])->values(),
        ];
    }

    private function text(mixed $value): string
    {
        return $value === null || $value === '' ? '–' : (is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);
    }
}
