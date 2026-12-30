<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalLevel;
use App\Models\ApprovalStep;
use App\Models\AssetRequest;
use App\Models\AttendanceCorrection;
use App\Models\Bill;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\JobOffer;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\Overtime;
use App\Models\PayrollRun;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * One approval flow for everything that needs a decision. A request passes its levels one after the other,
 * and the last one decides. Without rules there is one level: whoever has the permission.
 */
class ApprovalService
{
    public const TYPES = [
        'leave' => LeaveRequest::class, 'overtime' => Overtime::class, 'correction' => AttendanceCorrection::class, 'expense' => Expense::class, 'purchase' => PurchaseRequest::class, 'order' => PurchaseOrder::class,
        'bill' => Bill::class, 'loan' => Loan::class, 'payroll' => PayrollRun::class, 'offer' => JobOffer::class, 'equipment' => AssetRequest::class, 'contract' => Contract::class,
    ];

    public static function type(Model $item): string
    {
        return array_search($item::class, self::TYPES, true);
    }

    /** A request was sent, or sent again. It starts at the first level. */
    public function submitted(Model $item): void
    {
        $step = DB::transaction(fn () => $this->build($item));
        $this->ask($item, $step);
    }

    /** A waiting request was changed. Whoever approved the old one has to look again. */
    public function changed(Model $item): void
    {
        $item->refresh();

        if ($item->status !== $item::awaitingStatus()) {
            return;
        }

        $again = $item->approvalSteps()->whereNotNull('decided_by')->exists();
        $step = DB::transaction(fn () => $this->build($item));

        if ($again) {
            $this->ask($item, $step);
        }
    }

    /** Reads the decision from the request: approve, comment, and the signature when the level asks for one. */
    public function decide(Model $item, Request $request): void
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000'], 'seen' => ['nullable', 'string', 'max:64'], 'signature' => ['nullable', new SignatureRule]]);
        [$by, $approve, $comment] = [$request->user(), (bool) $data['approve'], $data['comment'] ?? null];
        $permitted = $by->can($item->approverPermission());

        if ($item->{$item::requesterColumn()} === $by->id) {
            abort_unless($permitted, 403);
            throw ValidationException::withMessages(['decision' => 'You cannot decide your own request.']);
        }

        $next = DB::transaction(function () use ($item, $request, $data, $by, $approve, $comment, $permitted) {
            $item->newQuery()->lockForUpdate()->findOrFail($item->getKey());
            $item->refresh();

            if ($item->status !== $item::awaitingStatus()) {
                abort_unless($permitted || $item->approvalSteps()->where('decided_by', $by->id)->exists(), 403);
                throw ValidationException::withMessages(['decision' => 'This request has already been decided.']);
            }

            $step = $item->approvalSteps()->where('status', 'current')->first() ?? $this->build($item);
            $approvers = $this->approvers($step);

            if (! $approvers->has($by->id)) {
                abort_unless($permitted || $item->approvalSteps()->where('decided_by', $by->id)->exists(), 403);
                throw ValidationException::withMessages(['decision' => "This request waits for somebody else now: {$step->name}."]);
            }

            if (isset($data['seen']) && ! hash_equals(self::fingerprint($item), $data['seen'])) {
                throw ValidationException::withMessages(['decision' => 'The request was changed after you opened it. Read it again before you decide.']);
            }

            if ($approve && $step->signature && ! $request->filled('signature')) {
                throw ValidationException::withMessages(['signature' => 'This level needs your signature.']);
            }

            $approval = $item->approvals()->create(['decision' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'comment' => $comment, 'level' => $step->name, 'on_behalf_of' => $approvers[$by->id]->for]);

            if ($request->filled('signature')) {
                $approval->setRelation('approvable', $item)->sign($request, $approval->decision, $item->approvalContent());
            }

            $step->update(['status' => $approval->decision, 'decided_by' => $by->id, 'approval_id' => $approval->id]);

            if ($approve && $next = $item->approvalSteps()->where('status', 'waiting')->first()) {
                $next->update(['status' => 'current']);

                return $next;
            }

            $item->applyDecision($by, $approve, $comment);

            return null;
        });

        $requester = User::find($item->{$item::requesterColumn()});

        if ($next) {
            $this->ask($item, $next);
            $requester?->notify(new OfficeNotification($item->approvalLabel().' moved on', "{$by->name} approved it. Next: {$next->name}.", $item->approvalUrl()));

            return;
        }

        $word = $approve ? 'approved' : 'rejected';
        $requester?->notify(new OfficeNotification($item->approvalLabel().' '.$word, trim("{$by->name} {$word} your request. {$comment}"), $item->approvalUrl(), mail: true));
    }

    public function cancel(Model $item, User $by): void
    {
        abort_unless($item->user_id === $by->id, 403);

        $updated = $item->newQuery()->whereKey($item->getKey())->where('status', 'pending')->update(['status' => 'cancelled']);

        if (! $updated) {
            throw ValidationException::withMessages(['decision' => 'Only pending requests can be cancelled.']);
        }
    }

    /**
     * What waits for this person now.
     *
     * @return Collection<int, ApprovalStep> each with its request
     */
    public function inbox(User $user): Collection
    {
        $steps = ApprovalStep::where('status', 'current')->where(fn ($q) => $q->whereNull('requester_id')->orWhere('requester_id', '!=', $user->id))->orderBy('id')->get();
        $earlier = $steps->where('position', '>', 1)->isEmpty() ? collect() : ApprovalStep::whereNotNull('decided_by')->whereIn('approvable_id', $steps->pluck('approvable_id'))->get()->groupBy(fn ($s) => "{$s->approvable_type}:{$s->approvable_id}");
        $memo = [];
        $steps = $steps->filter(fn ($s) => $this->approvers($s, $memo, ($earlier["{$s->approvable_type}:{$s->approvable_id}"] ?? collect())->pluck('decided_by')->all())->has($user->id));

        // Something may have ended in another way, such as an offer that was withdrawn.
        $items = $steps->groupBy('approvable_type')->map(fn ($s, $class) => $class::whereKey($s->pluck('approvable_id'))->where('status', $class::awaitingStatus())->get()->keyBy('id'));

        return $steps->each(fn ($s) => $s->setRelation('approvable', $items[$s->approvable_type][$s->approvable_id] ?? null))->filter->approvable->values();
    }

    /** Requester, approvers of now and before, and whoever has the permission. */
    public function mayRead(Model $item, User $user): bool
    {
        return $item->{$item::requesterColumn()} === $user->id || $user->can($item->approverPermission())
            || $item->approvalSteps()->where('decided_by', $user->id)->exists()
            || ($item->status === $item::awaitingStatus() && ($step = $item->approvalSteps()->where('status', 'current')->first()) && $this->approvers($step)->has($user->id));
    }

    public static function fingerprint(Model $item): string
    {
        return hash('sha256', $item->approvalContent());
    }

    /**
     * Who may decide a level now: the people it names, or else those with the permission, or else the administrators.
     * Nobody decides about themselves, and nobody decides on two levels while there is somebody else.
     *
     * @param  array<string, Collection<int, User>>  $memo  spares queries when there are many
     * @param  list<int>|null  $earlier  who decided on the levels before
     * @return Collection<int, User> by id. "for" is the absent colleague they stand in for.
     */
    public function approvers(ApprovalStep $step, array &$memo = [], ?array $earlier = null): Collection
    {
        $permission = (new $step->approvable_type)->approverPermission();
        $earlier ??= $step->position === 1 ? [] : ApprovalStep::where('approvable_type', $step->approvable_type)->where('approvable_id', $step->approvable_id)->whereNotNull('decided_by')->pluck('decided_by')->all();
        $allowed = $memo["p:{$permission}"] ??= User::active()->permission($permission)->get();
        $named = match ($step->kind) {
            'role' => $memo["r:{$step->role}"] ??= User::active()->where(fn ($q) => $q->where('custom_role', $step->role)->orWhereHas('roles', fn ($r) => $r->where('name', $step->role)))->get(),
            'user', 'manager' => $memo["u:{$step->user_id}"] ??= User::active()->whereKey($step->user_id)->get(),
            default => $allowed,
        };
        $admins = fn () => $memo['admins'] ??= User::active()->role('Admin')->get();
        $others = fn (Collection $people) => $people->where('id', '!=', $step->requester_id);
        $fresh = fn (Collection $people) => $others($people)->whereNotIn('id', $earlier);

        $chosen = $fresh($named);
        $chosen = $chosen->isEmpty() ? $fresh($allowed) : $chosen;
        $chosen = $chosen->isEmpty() ? $fresh($admins()) : $chosen;
        // A small office may have nobody left. Then the same person decides again.
        $chosen = $chosen->isEmpty() ? $others($named->isEmpty() ? $allowed : $named) : $chosen;

        $away = $memo['away'] ??= ApprovalDelegation::today()->with('delegate')->get();
        $result = $chosen->mapWithKeys(fn ($u) => [$u->id => tap(clone $u, fn ($c) => $c->for = null)]);

        foreach ($away->whereIn('user_id', $chosen->pluck('id')) as $d) {
            if (! $d->delegate->deactivated_at && $d->delegate_id !== $step->requester_id && ! in_array($d->delegate_id, $earlier, true) && ! $result->has($d->delegate_id)) {
                $result[$d->delegate_id] = tap(clone $d->delegate, fn ($c) => $c->for = $d->user_id);
            }
        }

        return $result;
    }

    /** Copies the rules that fit into the request, and returns its first level. */
    private function build(Model $item): ApprovalStep
    {
        $item->approvalSteps()->delete();
        $size = $item->approvalSize();
        $levels = ApprovalLevel::where('type', self::type($item))->orderBy('position')->get()->filter(fn ($l) => ! $l->min_size || $size === null || $size >= $l->min_size)->values();
        $requester = User::with('employeeProfile', 'department')->find($item->{$item::requesterColumn()});
        $boss = $requester?->employeeProfile?->manager_id ?? $requester?->department?->lead_id;
        $boss = $boss && $boss !== $requester->id && User::active()->whereKey($boss)->exists() ? $boss : null;

        if ($levels->isEmpty()) {
            $levels->push(new ApprovalLevel(['name' => 'Approval', 'kind' => 'permission', 'signature' => $item::approvalNeedsSignature()]));
        }

        foreach ($levels as $i => $l) {
            $steps[] = $item->approvalSteps()->create([
                'requester_id' => $requester?->id, 'position' => $i + 1, 'name' => $l->name, 'role' => $l->role, 'signature' => $l->signature, 'status' => $i ? 'waiting' : 'current',
                // Without a manager, whoever has the permission decides.
                'kind' => $l->kind === 'manager' && ! $boss ? 'permission' : $l->kind, 'user_id' => $l->kind === 'manager' ? $boss : $l->user_id,
            ]);
        }

        return $steps[0];
    }

    private function ask(Model $item, ApprovalStep $step): void
    {
        $name = User::whereKey($step->requester_id)->value('name') ?? 'Somebody';
        Notification::send(User::whereKey($this->approvers($step)->keys())->get(), new OfficeNotification(
            $item->approvalLabel().' needs approval', "{$name} submitted a request.", '/office/approvals/'.self::type($item)."/{$item->getKey()}", mail: true));
    }
}
