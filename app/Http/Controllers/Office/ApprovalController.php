<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalLevel;
use App\Models\ApprovalStep;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\ApprovalService;
use App\Support\Access;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Everything that waits for a decision in one place, and the rules about who decides. */
class ApprovalController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $steps = $this->approvals->inbox($user);
        $names = User::whereIn('id', $steps->pluck('requester_id'))->pluck('name', 'id');

        return Inertia::render('office/approvals/index', [
            'waiting' => $steps->map(fn (ApprovalStep $s) => [
                ...$this->row($s->approvable), 'level' => $s->name, 'position' => $s->position, 'signature' => $s->signature, 'requester' => $names[$s->requester_id] ?? '–', 'since' => $s->updated_at,
                'facts' => array_slice(array_filter($s->approvable->approvalFacts()), 0, 4),
            ]),
            'away' => ApprovalDelegation::with('delegate:id,name')->where('user_id', $user->id)->whereDate('ends_on', '>=', today())->orderBy('starts_on')->get(),
            'standing' => ApprovalDelegation::today()->with('user:id,name')->where('delegate_id', $user->id)->get(),
            'users' => User::options()->where('id', '!=', $user->id)->values(),
        ]);
    }

    /** What I asked for and nobody has finished deciding. */
    public function mine(Request $request): Response
    {
        $user = $request->user();
        $items = collect(ApprovalService::TYPES)->flatMap(fn ($class) => $class::with('approvalSteps')->where($class::requesterColumn(), $user->id)->where('status', $class::awaitingStatus())->get()->all());

        return Inertia::render('office/approvals/mine', [
            'items' => $items->sortByDesc('created_at')->values()->map(fn (Model $i) => [...$this->row($i), 'created_at' => $i->created_at, 'steps' => $i->approvalSteps->map(fn ($s) => [
                ...$s->only('id', 'name', 'status'), 'people' => $s->status === 'current' ? $this->approvers($s) : [],
            ])]),
        ]);
    }

    /** What I decided before. */
    public function decided(Request $request): Response
    {
        return Inertia::render('office/approvals/decided', [
            'approvals' => Approval::with('approvable', 'signatures:id,signable_type,signable_id,code', 'absent:id,name')->where('decided_by', $request->user()->id)->whereIn('approvable_type', ApprovalService::TYPES)->latest('id')->paginate(30)
                ->through(fn (Approval $a) => [...$a->only('id', 'decision', 'comment', 'level', 'created_at'), 'for' => $a->absent?->name, 'code' => $a->signatures->first()?->code, ...($a->approvable ? $this->row($a->approvable) : ['label' => '–', 'url' => null])]),
        ]);
    }

    public function show(Request $request, string $type, int $id): Response
    {
        $item = $this->find($request, $type, $id);
        $user = $request->user();
        $step = $item->status === $item::awaitingStatus() ? $item->approvalSteps->firstWhere('status', 'current') : null;

        return Inertia::render('office/approvals/show', [
            'item' => [
                ...$this->row($item), 'status' => $item->status, 'requester' => User::find($item->{$item::requesterColumn()})?->only('id', 'name', 'job_title'), 'created_at' => $item->created_at,
                'facts' => array_filter($item->approvalFacts()), 'lines' => $item->approvalLines(), 'files' => method_exists($item, 'attachments') ? $item->attachments()->with('user:id,name')->get() : [],
                'page' => $item->{$item::requesterColumn()} === $user->id || $user->can($item->approverPermission()) ? $item->approvalUrl() : null,
            ],
            'steps' => $this->trail($item)->map(fn ($s) => [...$s, 'signature' => $s['signature']?->only('id', 'name', 'purpose', 'strokes', 'created_at', 'code'), 'people' => $s['status'] === 'current' ? $this->approvers($s['step']) : [], 'step' => null]),
            'decide' => $step && $this->approvals->approvers($step)->has($user->id) ? ['signature' => $step->signature, 'seen' => ApprovalService::fingerprint($item)] : null,
        ]);
    }

    public function decide(Request $request, string $type, int $id): RedirectResponse
    {
        $this->approvals->decide($this->find($request, $type, $id), $request);

        return $this->done('Decision saved.', '/office/approvals');
    }

    /** The request with its decisions and signatures, for the file. */
    public function pdf(Request $request, string $type, int $id): \Illuminate\Http\Response
    {
        $item = $this->find($request, $type, $id);

        return Pdf::loadView('pdf.approval', ['item' => $item, 'requester' => User::find($item->{$item::requesterColumn()}), 'steps' => $this->trail($item), 'company' => Setting::company()])->download("approval-{$type}-{$id}.pdf");
    }

    public function levels(): Response
    {
        return Inertia::render('office/approvals/levels', [
            'types' => array_keys(ApprovalService::TYPES), 'units' => config('office.approval_units'), 'usual' => config('office.approval_levels'),
            'levels' => ApprovalLevel::orderBy('position')->get()->groupBy('type'), 'roles' => Access::roles(), 'users' => User::options(),
        ]);
    }

    /** Requests that are on their way keep the levels they started with. */
    public function saveLevels(Request $request, string $type): RedirectResponse
    {
        abort_unless(isset(ApprovalService::TYPES[$type]), 404);
        $data = $request->validate([
            'levels' => ['present', 'array', 'max:6'], 'levels.*.name' => ['required', 'string', 'max:80'], 'levels.*.kind' => ['required', Rule::in(ApprovalLevel::KINDS)],
            'levels.*.role' => ['nullable', 'required_if:levels.*.kind,role', Rule::in(Access::roles())], 'levels.*.user_id' => ['nullable', 'required_if:levels.*.kind,user', $this->activeUser()],
            'levels.*.min_size' => ['nullable', 'integer', 'min:0', 'max:999999999999'], 'levels.*.signature' => ['boolean'],
        ], ['levels.*.role.required_if' => 'Choose the role.', 'levels.*.user_id.required_if' => 'Choose the person.', 'levels.*.name.required' => 'Name every level.']);
        DB::transaction(function () use ($type, $data) {
            ApprovalLevel::where('type', $type)->delete();

            foreach (array_values($data['levels']) as $i => $l) {
                ApprovalLevel::create([
                    'type' => $type, 'position' => $i + 1, 'name' => $l['name'], 'kind' => $l['kind'], 'role' => $l['kind'] === 'role' ? $l['role'] : null, 'user_id' => $l['kind'] === 'user' ? $l['user_id'] : null,
                    'min_size' => config("office.approval_units.{$type}") ? ($l['min_size'] ?? null) : null, 'signature' => $l['signature'] ?? false,
                ]);
            }
        });

        return $this->done('Levels saved. They count for new requests.');
    }

    public function storeAway(Request $request): RedirectResponse
    {
        $data = $request->validate(['delegate_id' => ['required', $this->activeUser(), Rule::notIn([$request->user()->id])], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'after_or_equal:today']]);
        $away = ApprovalDelegation::create([...$data, 'user_id' => $request->user()->id]);
        $away->delegate->notify(new OfficeNotification('You decide for a colleague', "{$request->user()->name} is away from {$away->starts_on->format('j M Y')} to {$away->ends_on->format('j M Y')}. You approve in their place.", '/office/approvals', mail: true));

        return $this->done('Saved. Your colleague was told.');
    }

    public function destroyAway(Request $request, ApprovalDelegation $away): RedirectResponse
    {
        abort_unless($away->user_id === $request->user()->id, 403);
        $away->delete();

        return $this->done('Removed.');
    }

    private function find(Request $request, string $type, int $id): Model
    {
        $item = (ApprovalService::TYPES[$type] ?? abort(404))::findOrFail($id);
        abort_unless($this->approvals->mayRead($item, $request->user()), 403);

        return $item;
    }

    /** @return array{type: string, id: int, label: string, url: string} */
    private function row(Model $item): array
    {
        $type = ApprovalService::type($item);

        return ['type' => $type, 'id' => $item->getKey(), 'label' => $item->approvalLabel(), 'url' => "/office/approvals/{$type}/{$item->getKey()}"];
    }

    /** @return list<string> */
    private function approvers(ApprovalStep $step): array
    {
        return $this->approvals->approvers($step)->pluck('name')->values()->all();
    }

    /** The levels with who decided and signed. */
    private function trail(Model $item)
    {
        $steps = $item->approvalSteps()->with('approval.decider:id,name,job_title', 'approval.absent:id,name', 'approval.signatures')->get();

        // Requests from before the levels only have their decision.
        if ($steps->isEmpty()) {
            return $item->approvals()->with('decider:id,name,job_title', 'absent:id,name', 'signatures')->get()->map(fn ($a) => $this->level($a->level ?? 'Approval', $a->decision, $a, null))->values();
        }

        return $steps->map(fn ($s) => $this->level($s->name, $s->status, $s->approval, $s))->values();
    }

    /** @return array<string, mixed> */
    private function level(string $name, string $status, ?Approval $a, ?ApprovalStep $step): array
    {
        return ['name' => $name, 'status' => $status, 'by' => $a?->decider?->only('id', 'name', 'job_title'), 'for' => $a?->absent?->name, 'comment' => $a?->comment, 'at' => $a?->created_at, 'signature' => $a?->signatures->first(), 'step' => $step];
    }
}
