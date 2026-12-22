<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountEntry;
use App\Models\Setting;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** The only place that moves money in the company's accounts. Call it inside a transaction. */
class LedgerService
{
    /** Extra fields of every form that records a payment. */
    public static function rules(): array
    {
        return ['account_id' => ['nullable', Rule::exists('accounts', 'id')->where('active', true)], 'account_amount' => ['nullable']];
    }

    public static function closedUntil(): ?string
    {
        return Setting::whereKey('books_closed_until')->value('value');
    }

    /** Nothing may change in a period that was closed. */
    public function assertOpen(DateTimeInterface|string $date, string $field): void
    {
        $closed = self::closedUntil();

        if ($closed && CarbonImmutable::parse($date)->toDateString() <= $closed) {
            throw ValidationException::withMessages([$field => 'The books are closed until '.CarbonImmutable::parse($closed)->format('j M Y').'. Use a later date.']);
        }
    }

    /**
     * Records the money side of a payment. $amount is in the currency of the document, below zero for money going out.
     *
     * @param  array<string, mixed>  $data  the validated form with account_id, account_amount and the date
     */
    public function pay(Model $source, int $amount, string $currency, array $data, string $dateField, string $category, string $description, ?string $reference = null): ?AccountEntry
    {
        $this->assertOpen($data[$dateField], $dateField);

        if ($amount === 0) {
            return null;
        }

        if (empty($data['account_id'])) {
            if (Account::where('active', true)->where('currency', $currency)->exists()) {
                throw ValidationException::withMessages(['account_id' => 'Choose the account the money moved in.']);
            }

            return null; // Nothing to post to until the accounts are set up.
        }

        $account = Account::findOrFail($data['account_id']);

        if ($account->currency !== $currency) {
            $amount = ($amount < 0 ? -1 : 1) * $this->parse($data['account_amount'] ?? '', $account->currency, 'account_amount', "This account is in {$account->currency}. Write the amount that moved in it.");
        }

        return $this->move($account, $amount, $data[$dateField], $category, $description, $reference, source: $source, dateField: $dateField);
    }

    public function move(Account $account, int $amount, DateTimeInterface|string $date, string $category, string $description, ?string $reference = null, ?Model $source = null, ?string $transfer = null, string $dateField = 'happened_on'): AccountEntry
    {
        $this->assertOpen($date, $dateField);
        $account = Account::lockForUpdate()->findOrFail($account->id);

        if (CarbonImmutable::parse($date)->lt($account->opened_on)) {
            throw ValidationException::withMessages([$dateField => "{$account->name} starts on {$account->opened_on->format('j M Y')}."]);
        }

        $this->assertCovers($account, $amount);

        return $account->entries()->create([
            'happened_on' => $date, 'amount' => $amount, 'category' => $category, 'description' => Str::limit($description, 250), 'reference' => $reference,
            'source_type' => $source?->getMorphClass(), 'source_id' => $source?->getKey(), 'transfer' => $transfer, 'created_by' => auth()->id(),
        ]);
    }

    /** A bank may allow an overdraft. A cash box cannot give what it does not have. */
    public function assertCovers(Account $account, int $change): void
    {
        if ($change < 0 && $account->kind !== 'bank' && ($balance = $account->balance()) + $change < 0) {
            throw ValidationException::withMessages(['account_id' => "{$account->name} has only ".Money::format($balance, $account->currency).'.']);
        }
    }

    /** Takes the money side of a payment back. */
    public function undo(Model $source, DateTimeInterface|string $date): void
    {
        $this->assertOpen($date, 'payment');
        $this->remove($source->entry()->first());
    }

    public function remove(?AccountEntry $entry): void
    {
        if ($entry?->checked_at) {
            throw ValidationException::withMessages(['payment' => 'This was checked against the bank statement. Take the check off first.']);
        }

        $entry?->delete();
    }

    public function parse(mixed $value, string $currency, string $field, string $message = 'Write an amount above zero.'): int
    {
        try {
            $amount = Money::parse((string) $value, $currency);
        } catch (InvalidArgumentException) {
            $amount = 0;
        }

        return $amount ?: throw ValidationException::withMessages([$field => $message]);
    }
}
