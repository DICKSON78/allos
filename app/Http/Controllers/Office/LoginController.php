<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\LoginBlock;
use App\Models\Setting;
use App\Models\SignIn;
use App\Models\User;
use App\Services\LoginGuard;
use App\Support\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Where people sign in, how many wrong tries they have, and who is blocked. */
class LoginController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->query('status') === 'past' ? 'past' : 'blocked';
        $blocks = LoginBlock::with('creator:id,name', 'lifter:id,name')
            ->when($status === 'blocked', fn ($q) => $q->inForce(), fn ($q) => $q->where(fn ($q) => $q->whereNotNull('lifted_at')->orWhere('until', '<=', now())))
            ->latest('id')->paginate(30)->withQueryString();
        $emails = User::whereIn('id', $blocks->pluck('user_id')->filter())->pluck('email', 'id');

        return Inertia::render('office/system/login', [
            'blocks' => $blocks->through(fn (LoginBlock $b) => [
                ...$b->only('id', 'kind', 'automatic', 'tries', 'refused', 'ip', 'reason', 'until', 'created_at', 'lifted_at'),
                // The secret number of a device stays on the server.
                'name' => $b->kind === 'device' ? $emails[$b->user_id] ?? '–' : $b->value, 'by' => $b->creator?->name, 'lifter' => $b->lifter?->name,
            ]),
            'status' => $status, 'limits' => LoginGuard::limits(), 'address' => route('login'), 'mine' => LoginGuard::address((string) $request->ip()),
            'counts' => [
                'blocked' => LoginBlock::inForce()->count(),
                'wrong' => SignIn::whereIn('result', ['wrong_password', 'wrong_code'])->where('created_at', '>', now()->subDay())->count(),
                'refused' => (int) LoginBlock::where('created_at', '>', now()->subWeek())->sum('refused'),
            ],
        ]);
    }

    public function limits(Request $request): RedirectResponse
    {
        Setting::put($request->validate([
            'login_account_tries' => ['required', 'integer', 'between:3,50'], 'login_address_tries' => ['required', 'integer', 'between:5,500'], 'login_minutes' => ['required', 'integer', 'between:5,1440'],
        ]));

        return $this->done('Settings saved.');
    }

    public function block(Request $request): RedirectResponse
    {
        $data = $request->validate(['ip' => ['required', 'ip'], 'reason' => ['required', 'string', 'max:200'], 'until' => ['nullable', 'date', 'after:now']]);
        $value = LoginGuard::address($data['ip']);

        if ($value === LoginGuard::address((string) $request->ip())) {
            throw ValidationException::withMessages(['ip' => 'This is the address that you use now. You would lock yourself out.']);
        }

        if (LoginBlock::inForce()->where(['kind' => 'address', 'value' => $value, 'automatic' => false])->exists()) {
            throw ValidationException::withMessages(['ip' => 'This address is blocked already.']);
        }

        $block = LoginBlock::create(['kind' => 'address', 'value' => $value, 'automatic' => false, 'ip' => $data['ip'], 'reason' => $data['reason'], 'until' => $data['until'] ?? null, 'created_by' => $request->user()->id, 'created_at' => now()]);
        AuditLog::write('created', 'LoginBlock', $block->id, $value, ['reason' => [null, $data['reason']]]);

        return $this->done('Address blocked.');
    }

    public function lift(Request $request, LoginBlock $block): RedirectResponse
    {
        abort_if($block->lifted_at || $block->until?->isPast(), 422, 'This block is over already.');
        LoginGuard::lift($block, $request->user());
        AuditLog::write('deleted', 'LoginBlock', $block->id, $block->kind === 'device' ? null : $block->value);

        return $this->done('Not blocked any more.');
    }
}
