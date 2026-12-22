<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Status: available, assigned, repair, lost, disposed. */
class Asset extends Model
{
    use HasAttachments, RecordsActivity;

    public const CONDITIONS = ['new', 'good', 'fair', 'poor', 'broken'];

    public const DISPOSALS = ['sold', 'donated', 'scrapped', 'stolen'];

    protected function casts(): array
    {
        return ['purchased_on' => 'date:Y-m-d', 'warranty_until' => 'date:Y-m-d', 'disposed_on' => 'date:Y-m-d'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class)->whereNull('returned_at')->latestOfMany();
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(AssetMaintenance::class);
    }

    public function scopeKept(Builder $query): void
    {
        $query->where('status', '!=', 'disposed');
    }

    /** Straight line: the same part of the price is lost every month until only the residual value is left. */
    public function bookValue(): int
    {
        if ($this->status === 'disposed') {
            return 0;
        }

        $life = $this->category?->life_months;

        if (! $life || ! $this->purchased_on) {
            return $this->cost;
        }

        $age = min($life, max(0, (int) $this->purchased_on->diffInMonths(today())));

        return $this->cost - intdiv(max(0, $this->cost - $this->residual_value) * $age, $life);
    }

    /** Works out where the asset is after a repair, a return or a find. */
    public function refreshStatus(): void
    {
        if (in_array($this->status, ['lost', 'disposed'], true)) {
            return;
        }

        $this->update(['status' => match (true) {
            $this->maintenances()->where('status', 'in_progress')->exists() => 'repair',
            $this->assignments()->whereNull('returned_at')->exists() => 'assigned',
            default => 'available',
        }]);
    }
}
