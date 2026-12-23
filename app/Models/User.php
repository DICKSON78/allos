<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, RecordsActivity, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'started_on' => 'date:Y-m-d',
            'deactivated_at' => 'datetime',
            'status_until' => 'datetime',
            'dnd_until' => 'datetime',
            'must_change_password' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    public function meetings(): BelongsToMany
    {
        return $this->belongsToMany(Meeting::class)->withPivot('answer', 'note', 'attended');
    }

    public function employeeProfile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function payProfile(): HasOne
    {
        return $this->hasOne(PayProfile::class);
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(SalaryRevision::class);
    }

    public function payComponents(): HasMany
    {
        return $this->hasMany(EmployeeComponent::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** Do not disturb: switched on by hand for a while, or every day between two times. */
    public function isQuiet(): bool
    {
        if ($this->dnd_until?->isFuture()) {
            return true;
        }

        if (! $this->quiet_from || ! $this->quiet_to) {
            return false;
        }

        $now = now()->format('H:i');

        return $this->quiet_from <= $this->quiet_to
            ? $now >= $this->quiet_from && $now < $this->quiet_to
            : $now >= $this->quiet_from || $now < $this->quiet_to;
    }

    /** The role, also of somebody whose access was changed by hand. */
    public function roleName(): ?string
    {
        return $this->custom_role ?? $this->roles->first()?->name;
    }

    /** Signs this person out on every device, also where "remember me" was chosen. */
    public function endSessions(?string $except = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)->when($except, fn ($q) => $q->where('id', '!=', $except))->delete();
        $this->forceFill(['remember_token' => Str::random(60)])->save();
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /** @return Collection<int, array{id: int, name: string}> */
    public static function options(): Collection
    {
        return static::active()->orderBy('name')->get(['id', 'name'])->map->only('id', 'name')->values();
    }
}
