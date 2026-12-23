<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/** Notifications on a phone or computer while the office is closed. */
class PushService
{
    /**
     * The keys that prove a notification comes from us. Made once, on first use.
     *
     * @return array{publicKey: string, privateKey: string}
     */
    public function keys(): array
    {
        return $this->saved() ?? Cache::lock('push-keys', 10)->block(5, function () {
            if ($keys = $this->saved()) {
                return $keys;
            }

            $keys = VAPID::createVapidKeys();
            Setting::put(['push_public' => $keys['publicKey'], 'push_private' => Crypt::encryptString($keys['privateKey'])]);
            // Devices that agreed to older keys have to be asked again.
            PushSubscription::query()->delete();

            return $keys;
        });
    }

    private function saved(): ?array
    {
        $found = Setting::whereIn('key', ['push_public', 'push_private'])->pluck('value', 'key');

        try {
            return $found->count() === 2 ? ['publicKey' => $found['push_public'], 'privateKey' => Crypt::decryptString($found['push_private'])] : null;
        } catch (DecryptException) {
            return null; // APP_KEY changed.
        }
    }

    /** @param array<string, mixed> $data */
    public function send(User $user, array $data): void
    {
        $devices = PushSubscription::where('user_id', $user->id)->get();

        if ($devices->isEmpty()) {
            return;
        }

        // Without GMP the package raises a notice about speed, which Laravel would turn into an error.
        $push = @new WebPush(['VAPID' => ['subject' => 'mailto:'.Setting::company()['email'], ...$this->keys()]], ['TTL' => 86400]);

        foreach ($devices as $device) {
            $push->queueNotification(new Subscription($device->endpoint, $device->public_key, $device->auth_token, ContentEncoding::aes128gcm), json_encode($data));
        }

        foreach ($push->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                PushSubscription::where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
            }
        }
    }
}
