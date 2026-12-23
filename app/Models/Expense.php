<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\MovesMoney;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use Approvable, HasAttachments, MovesMoney;

    protected function casts(): array
    {
        return ['spent_on' => 'date:Y-m-d', 'paid_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public const CATEGORIES = ['transport', 'meals', 'office', 'software', 'utilities', 'training', 'other'];

    public function approverPermission(): string
    {
        return 'spending.approve';
    }

    public function approvalLabel(): string
    {
        return 'Expense claim';
    }

    public function approvalUrl(): string
    {
        return '/office/expenses';
    }

    public function approvalFields(): array
    {
        return ['category', 'description', 'amount', 'currency', 'spent_on', 'project_id'];
    }

    public function approvalFacts(): array
    {
        return [
            'For' => $this->description, 'Category' => ucfirst($this->category), 'Amount' => Money::format($this->amount, $this->currency),
            'Spent on' => $this->spent_on->format('j M Y'), 'Project' => $this->project?->name,
        ];
    }

    public function approvalSize(): ?int
    {
        return $this->currency === 'TZS' ? $this->amount : null;
    }
}
