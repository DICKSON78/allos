<?php

namespace App\Support;

use App\Models;
use App\Models\Audit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Writes every change to a record into the audit log, in the same transaction as the change itself. */
class AuditLog
{
    /** Talk, clocks and logs. What people write to each other does not belong in an audit. */
    private const SKIP = [
        Audit::class, Models\Activity::class, Models\SignIn::class, Models\ErrorReport::class, Models\Message::class, Models\Reaction::class, Models\Draft::class,
        Models\SavedMessage::class, Models\ScheduledMessage::class, Models\TaskTimer::class, Models\PushSubscription::class, Models\Call::class, Models\Backup::class, Models\LoginBlock::class,
        Models\ApplicationMessage::class, Models\TicketMessage::class, Models\DealMove::class,
        Models\CrmEmail::class, Models\CampaignRecipient::class, Models\SequenceRun::class,
    ];

    private const SKIP_FIELDS = ['updated_at', 'created_at', 'remember_token', 'status_emoji', 'status_text', 'status_until', 'dnd_until', 'quiet_from', 'quiet_to', 'viewed_at', 'reminded_at'];

    private const SECRET = '/password|secret|token|recovery|strokes|seal|_key$/i';

    /** What applicants tell about themselves is for those who recruit. The log only says that it changed. */
    private const PERSONAL = [
        'Applicant' => ['email', ...Models\Applicant::PROFILE], 'JobApplication' => ['profile', 'answers'], 'Ticket' => ['email', 'phone', 'rating_note'],
    ];

    /** Only people who see salaries anyway may read what is in these. */
    public const PAY = ['PayProfile', 'SalaryRevision', 'EmployeeComponent', 'PayrollRun', 'Payslip', 'PayrollAdjustment', 'Loan', 'LoanRepayment', 'JobOffer', 'PayGrade'];

    public static function record(string $event, Model $model): void
    {
        if (in_array($model::class, self::SKIP, true) || ! str_starts_with($model::class, 'App\\Models\\')) {
            return;
        }

        $changes = match ($event) {
            'updated' => collect($model->getChanges())->map(fn ($new, $key) => [$model->getRawOriginal($key), $new]),
            'created' => collect($model->getAttributes())->map(fn ($new) => [null, $new]),
            default => collect($model->getRawOriginal())->map(fn ($old) => [$old, null]),
        };
        $changes = $changes->except([...self::SKIP_FIELDS, $model->getKeyName()])->reject(fn ($c) => $c[0] === $c[1])
            ->map(fn ($c, $key) => self::hidden($model, $key) ? ['•••', '•••'] : array_map(self::short(...), $c));

        if ($event !== 'updated' || $changes->isNotEmpty()) {
            self::write($event, class_basename($model), $model->getKey(), self::label($model), $changes->all());
        }
    }

    /** Something that is no change to a record, such as taking a list out of the system. */
    public static function write(string $event, string $type, mixed $id = null, ?string $label = null, array $changes = []): void
    {
        $user = auth('web')->user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        Audit::create([
            'user_id' => $user?->id, 'actor' => $user?->name, 'event' => $event, 'subject_type' => $type, 'subject_id' => $id === null ? null : (string) $id, 'label' => $label === null ? null : Str::limit($label, 200),
            'changes' => $changes ?: null, 'ip' => $request?->ip(), 'path' => $request ? Str::limit($request->method().' /'.ltrim($request->path(), '/'), 200) : null, 'created_at' => now(),
        ]);
    }

    /** Words for a person: "PurchaseOrder" becomes "Purchase order". */
    public static function name(string $type): string
    {
        return Str::ucfirst(Str::lower(Str::headline($type)));
    }

    private static function label(Model $model): ?string
    {
        foreach (['number', 'title', 'name', 'key', 'description', 'email'] as $field) {
            $value = $model->getAttributes()[$field] ?? null;

            if (is_scalar($value) && $value !== '') {
                return $model instanceof User ? $model->name : (string) $value;
            }
        }

        return null;
    }

    private static function hidden(Model $model, string $key): bool
    {
        return preg_match(self::SECRET, $key) === 1 || in_array($key, $model->getHidden(), true) || in_array($key, self::PERSONAL[class_basename($model)] ?? [], true)
            || ($model instanceof Models\Setting && $key === 'value' && preg_match(self::SECRET, (string) $model->getKey()) === 1);
    }

    private static function short(mixed $value): mixed
    {
        return is_string($value) ? Str::limit(mb_scrub($value), 300, '…') : (is_scalar($value) || $value === null ? $value : (string) $value);
    }
}
