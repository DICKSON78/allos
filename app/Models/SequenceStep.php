<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SequenceStep extends Model
{
    /** An email goes out by itself. The others are planned for the person who is responsible. */
    public const KINDS = ['email', 'call', 'whatsapp', 'task'];

    public $timestamps = false;
}
