<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Invitation;
use App\Models\User;
use App\Services\RecruitmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function show(string $token): Response
    {
        return Inertia::render('auth/invitation', [
            'token' => $token, 'email' => $this->find($token)->email,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'confirmed', Password::defaults()]]);

        $user = DB::transaction(function () use ($token, $data) {
            $invitation = $this->find($token, lock: true);
            abort_if(User::where('email', $invitation->email)->exists(), 409, 'This account already exists.');
            $user = User::create([
                'name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password'], 'email_verified_at' => now(),
                'department_id' => $invitation->department_id, 'job_title' => $invitation->job_title, 'started_on' => today(),
            ]);
            $user->assignRole($invitation->role);
            Channel::where('name', 'general')->where('type', 'public')->first()?->members()->attach($user);
            $invitation->delete();

            if ($invitation->application) {
                app(RecruitmentService::class)->join($invitation->application, $user);
            }

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/office');
    }

    private function find(string $token, bool $lock = false): Invitation
    {
        return Invitation::where('token', hash('sha256', $token))->where('expires_at', '>', now())
            ->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }
}
