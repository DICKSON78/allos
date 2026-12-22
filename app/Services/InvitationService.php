<?php

namespace App\Services;

use App\Models\Invitation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class InvitationService
{
    /**
     * @param  array{email: string, role: string, department_id?: ?int, job_title?: ?string, job_application_id?: ?int}  $data
     * @return array{url: string, email: string, sent: bool}
     */
    public function make(User $by, array $data): array
    {
        $token = Str::random(48);
        $email = Str::lower($data['email']);
        Invitation::updateOrCreate(['email' => $email], [
            'job_application_id' => null, ...$data, 'email' => $email, 'token' => hash('sha256', $token), 'invited_by' => $by->id, 'expires_at' => now()->addDays(7),
        ]);
        $url = url("/invitation/{$token}");
        $sent = Setting::canSendMail();

        try {
            Notification::route('mail', $email)->notify(new InvitationNotification($url, $by->name));
        } catch (TransportExceptionInterface $e) {
            report($e);
            $sent = false;
        }

        return ['url' => $url, 'email' => $email, 'sent' => $sent];
    }
}
