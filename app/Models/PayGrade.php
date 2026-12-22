<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayGrade extends Model
{
    public function components(): BelongsToMany
    {
        return $this->belongsToMany(PayComponent::class)->withPivot('value');
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(PayProfile::class);
    }

    public function covers(int $salary): bool
    {
        return $salary >= $this->min_salary && $salary <= $this->max_salary;
    }
}
