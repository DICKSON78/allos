<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** One approval flow shared by leave, expenses and purchase requests. */
class ApprovalService
{
    public function submitted(Model $item): void
    {
        $approvers = User::active()->permission($item->approverPermission())->whereKeyNot($item->user_id)->get();

        Notification::send($approvers, new OfficeNotification(
            $item->approvalLabel().' needs approval',
            $item->user->name.' submitted a request.',
            $item->approvalUrl(),
            mail: true,
        ));
    }

    public function decide(Model $item, User $by, bool $approve, ?string $comment = null): void
    {
        abort_unless($by->can($item->approverPermission()), 403);

        if ($item->user_id === $by->id) {
            throw ValidationException::withMessages(['decision' => 'You cannot decide your own request.']);
        }

        DB::transaction(function () use ($item, $by, $approve, $comment) {
            $locked = $item->newQuery()->lockForUpdate()->findOrFail($item->getKey());

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This request has already been decided.']);
            }

            $status = $approve ? 'approved' : 'rejected';
            $item->update(['status' => $status]);
            $item->approvals()->create(['decision' => $status, 'decided_by' => $by->id, 'comment' => $comment]);
        });

        $item->user->notify(new OfficeNotification(
            $item->approvalLabel().' '.$item->status,
            trim($by->name.' '.$item->status.' your request. '.$comment),
            $item->approvalUrl(),
            mail: true,
        ));
    }

    public function cancel(Model $item, User $by): void
    {
        abort_unless($item->user_id === $by->id, 403);

        $updated = $item->newQuery()->whereKey($item->getKey())->where('status', 'pending')->update(['status' => 'cancelled']);

        if (! $updated) {
            throw ValidationException::withMessages(['decision' => 'Only pending requests can be cancelled.']);
        }
    }
}
