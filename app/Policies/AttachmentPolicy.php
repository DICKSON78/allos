<?php

namespace App\Policies;

use App\Models\Applicant;
use App\Models\ApplicationMessage;
use App\Models\Assessment;
use App\Models\Asset;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Client;
use App\Models\Contract;
use App\Models\CrmEmail;
use App\Models\Deal;
use App\Models\Document;
use App\Models\EmployeeFile;
use App\Models\Expense;
use App\Models\Folder;
use App\Models\GoodsReceipt;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Message;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ScheduledMessage;
use App\Models\SupplierQuote;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\ApprovalService;

class AttachmentPolicy
{
    /** A file is visible to whoever may see the thing it is attached to. */
    public function view(User $user, Attachment $attachment): bool
    {
        $parent = $attachment->attachable;

        // Approvers read the papers of what they decide, also without the permission for all of them.
        if ($parent && in_array($parent::class, ApprovalService::TYPES, true) && app(ApprovalService::class)->mayRead($parent, $user)) {
            return true;
        }

        return match (true) {
            $parent instanceof Task => $user->can('view', $parent->project),
            $parent instanceof Project => $user->can('view', $parent),
            $parent instanceof Message => $user->can('view', $parent->channel),
            $parent instanceof ScheduledMessage => $parent->user_id === $user->id,
            $parent instanceof Document => Folder::visibleTo($user)->whereKey($parent->folder_id)->exists(),
            $parent instanceof Expense, $parent instanceof PurchaseRequest => $parent->user_id === $user->id
                || $user->can('spending.approve') || $user->can('finance.manage'),
            $parent instanceof Bill => $user->can('spending.approve') || $user->can('finance.manage'),
            $parent instanceof SupplierQuote => PurchaseRequest::visibleTo($user)->whereKey($parent->purchase_request_id)->exists() || app(ApprovalService::class)->mayRead($parent->request, $user),
            $parent instanceof PurchaseOrder => PurchaseOrder::visibleTo($user)->whereKey($parent->id)->exists(),
            $parent instanceof GoodsReceipt => PurchaseOrder::visibleTo($user)->whereKey($parent->purchase_order_id)->exists(),
            $parent instanceof LeaveRequest => $parent->user_id === $user->id || $user->can('leave.approve') || $user->can('people.manage'),
            $parent instanceof Contract => $user->can('contracts.view'),
            $parent instanceof Lead, $parent instanceof Client, $parent instanceof Deal, $parent instanceof CrmEmail => $user->can('crm.manage'),
            // Interviewers and assessors may read the CV, not the other papers of a candidate.
            $parent instanceof JobApplication => $user->can('careers.manage')
                || ($parent->cv_id === $attachment->id && (Interview::visibleTo($user)->where('job_application_id', $parent->id)->exists()
                    || Assessment::visibleTo($user)->where('job_application_id', $parent->id)->exists())),
            $parent instanceof Applicant, $parent instanceof ApplicationMessage => $user->can('careers.manage'),
            $parent instanceof Assessment => Assessment::visibleTo($user)->whereKey($parent->id)->exists(),
            $parent instanceof EmployeeFile => $parent->user_id === $user->id ? $parent->visible : $user->can('people.manage'),
            $parent instanceof Meeting => Meeting::visibleTo($user)->whereKey($parent->id)->exists(),
            $parent instanceof TicketMessage => Ticket::visibleTo($user)->whereKey($parent->ticket_id)->exists(),
            $parent instanceof Asset => $user->can('assets.manage'),
            default => false,
        };
    }
}
