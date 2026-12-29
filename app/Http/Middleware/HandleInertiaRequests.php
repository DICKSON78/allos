<?php

namespace App\Http\Middleware;

use App\Models\Applicant;
use App\Models\ApplicationMessage;
use App\Models\Assessment;
use App\Models\SavedSignature;
use App\Models\Setting;
use App\Models\TaskTimer;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user()?->only('id', 'name', 'email', 'job_title', 'phone', 'two_factor_enabled', 'created_at'),
                'can' => fn () => $request->user()?->getAllPermissions()->pluck('name') ?? [],
                'roles' => fn () => array_filter([$request->user()?->roleName()]),
                // What waits for a decision of this person, so that every page shows the buttons on the right rows.
                'approvals' => fn () => ($u = $request->user()) && $request->is('office', 'office/*') ? (object) app(ApprovalService::class)->inbox($u)
                    ->mapWithKeys(fn ($s) => [ApprovalService::type($s->approvable).":{$s->approvable_id}" => ['level' => $s->name, 'signature' => $s->signature]])->all() : null,
                'signature' => fn () => $request->user() && SavedSignature::whereKey($request->user()->id)->exists(),
                // Heads of department and others who judge candidates find them in the menu.
                'assesses' => fn () => $request->user() && Assessment::givenTo($request->user())->exists(),
                'status' => fn () => ($u = $request->user()) ? [
                    'emoji' => $u->status_until?->isPast() ? null : $u->status_emoji,
                    'text' => $u->status_until?->isPast() ? null : $u->status_text,
                    'until' => $u->status_until,
                    'quiet' => $u->isQuiet(),
                    'dnd_until' => $u->dnd_until?->isFuture() ? $u->dnd_until : null,
                    ...$u->only('quiet_from', 'quiet_to'),
                ] : null,
                'unread' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            ],
            'timer' => fn () => $request->user() ? TaskTimer::with('task:id,project_id,number,title', 'task.project:id,key')->find($request->user()->id) : null,
            // Somebody who looks for a job. This is never a user of the office.
            'applicant' => fn () => ($a = $request->user('applicant')) instanceof Applicant ? [
                ...$a->only('name', 'email'), 'verify' => $a->mustVerify(),
                'unread' => ApplicationMessage::where('from_office', true)->whereNull('read_at')->whereHas('application', fn ($q) => $q->where('applicant_id', $a->id))->count(),
            ] : null,
            'company' => fn () => Setting::publicCompany(),
            'locale' => app()->getLocale(),
        ];
    }
}
