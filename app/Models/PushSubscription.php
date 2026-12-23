<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A browser or phone that shows notifications while the office is closed. */
class PushSubscription extends Model
{
    /** The only services browsers use. The server never sends to another address. */
    public const SERVICES = '~^https://(fcm\.googleapis\.com|[\w.-]+\.push\.services\.mozilla\.com|[\w.-]+\.push\.apple\.com|[\w.-]+\.notify\.windows\.com)/~i';
}
