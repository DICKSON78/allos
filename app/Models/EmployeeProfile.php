<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Personal details of an employee. Pay is in PayProfile. */
class EmployeeProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    /** Kept encrypted in "details". */
    public const DETAILS = ['address', 'emergency_name', 'emergency_relation', 'emergency_phone'];

    protected function casts(): array
    {
        return ['born_on' => 'date:Y-m-d', 'details' => 'encrypted:array'];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
