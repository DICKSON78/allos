<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** pending, approved, then fulfilled once an asset is given. */
class AssetRequest extends Model
{
    use Approvable;

    protected function casts(): array
    {
        return ['needed_on' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function approverPermission(): string
    {
        return 'assets.manage';
    }

    public function approvalLabel(): string
    {
        return 'Equipment request';
    }

    public function approvalUrl(): string
    {
        return '/office/asset-requests';
    }

    public function approvalFields(): array
    {
        return ['asset_category_id', 'reason', 'needed_on'];
    }

    public function approvalFacts(): array
    {
        return [
            'Equipment' => $this->category?->name, 'Needed on' => $this->needed_on?->format('j M Y'), 'Reason' => $this->reason,
        ];
    }
}
