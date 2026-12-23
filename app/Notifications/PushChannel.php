<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\PushService;
use Throwable;

class PushChannel
{
    public function __construct(private PushService $push) {}

    public function send(User $user, OfficeNotification $notification): void
    {
        try {
            $this->push->send($user, $notification->toArray($user));
        } catch (Throwable $e) {
            // The bell and the email still work, so this must not repeat the whole notification.
            report($e);
        }
    }
}
