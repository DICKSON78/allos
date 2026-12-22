<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SettingController extends Controller
{
    public function index(): Response
    {
        $mail = Setting::whereIn('key', Setting::MAIL)->pluck('value', 'key');

        return Inertia::render('office/settings', [
            'settings' => Setting::company(),
            // The password never leaves the server.
            'mail' => [...$mail->except('mail_password'), 'has_password' => (bool) $mail->get('mail_password')],
            'canSendMail' => Setting::canSendMail(),
        ]);
    }

    public function company(Request $request): RedirectResponse
    {
        $url = ['nullable', 'url:https,http', 'max:255'];
        $rules = [
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['required', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:500'], 'leads_email' => ['required', 'email', 'max:255'],
            'tin' => ['nullable', 'string', 'max:60'], 'vrn' => ['nullable', 'string', 'max:60'], 'bank_details' => ['nullable', 'string', 'max:1000'],
            'linkedin' => $url, 'instagram' => $url, 'facebook' => $url, 'youtube' => $url,
        ];
        // The page has one form per topic, so only the fields that were sent are checked and saved.
        Setting::put($request->validate(array_intersect_key($rules, $request->all())));

        return $this->done('Settings saved.');
    }

    public function mail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+$/i'], 'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_username' => ['nullable', 'string', 'max:255'], 'mail_password' => ['nullable', 'string', 'max:255'], 'mail_from' => ['required', 'email', 'max:255'],
        ]);

        // An empty password field means "keep the one that is saved".
        if (filled($data['mail_password'] ?? null)) {
            $data['mail_password'] = Crypt::encryptString($data['mail_password']);
        } else {
            unset($data['mail_password']);
        }

        Setting::put($data);
        Artisan::call('queue:restart'); // Workers read the mail settings when they start.

        return $this->done('Settings saved.');
    }

    public function testMail(Request $request): RedirectResponse
    {
        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['mail' => 'Save a mail server first.']);
        }

        try {
            Mail::raw('Email from Allos Office works.', fn ($m) => $m->to($request->user()->email)->subject('Allos Office test'));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['mail' => 'The email could not be sent: '.mb_strimwidth($e->getMessage(), 0, 300, '…')]);
        }

        return $this->done("Test email sent to {$request->user()->email}.");
    }
}
