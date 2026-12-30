<?php

namespace App\Models\Concerns;

use App\Models\Approval;
use App\Models\ApprovalStep;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** For models that need a decision from other people, on one level or on several. */
trait Approvable
{
    abstract public function approverPermission(): string;

    abstract public function approvalLabel(): string;

    abstract public function approvalUrl(): string;

    /** @return list<string> the columns that an approval is about */
    abstract public function approvalFields(): array;

    /** @return array<string, string|null> what approvers read */
    abstract public function approvalFacts(): array;

    public static function bootApprovable(): void
    {
        static::deleting(function ($item) {
            Signature::where('signable_type', Approval::class)->whereIn('signable_id', $item->approvals()->select('id'))->delete();
            $item->approvalSteps()->delete();
            $item->approvals()->delete();
        });
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    public function approvalSteps(): MorphMany
    {
        return $this->morphMany(ApprovalStep::class, 'approvable')->orderBy('position');
    }

    /** The status that means: somebody has to decide. */
    public static function awaitingStatus(): string
    {
        return 'pending';
    }

    /** Whether the only level needs a signature, as long as nobody made rules for this kind. */
    public static function approvalNeedsSignature(): bool
    {
        return false;
    }

    public static function requesterColumn(): string
    {
        return 'user_id';
    }

    /** What the rules compare with their "from". Null when the amount cannot be compared, so every level applies. */
    public function approvalSize(): ?int
    {
        return null;
    }

    /** @return list<array{text: string, quantity: string, amount: string}> */
    public function approvalLines(): array
    {
        return [];
    }

    /** Exactly what is approved. A signature is tied to it, so a later change shows. */
    public function approvalContent(): string
    {
        $row = $this->getRawOriginal();

        return json_encode([static::class, $this->getKey(), ...array_map(fn ($f) => $row[$f] ?? null, [static::requesterColumn(), ...$this->approvalFields()]), $this->approvalLines()]);
    }

    /** The last level has decided. */
    public function applyDecision(User $by, bool $approve, ?string $comment): void
    {
        $this->update(['status' => $approve ? 'approved' : 'rejected']);
    }
}
