<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Jobs\RunBackup;
use App\Models\Backup;
use App\Models\ErrorReport;
use App\Models\Setting;
use App\Models\SignIn;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\BackupService;
use App\Services\HealthService;
use App\Support\Access;
use App\Support\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Is everything running, are there copies, what went wrong, and who can sign in how. */
class SystemController extends Controller
{
    public function health(): Response
    {
        return Inertia::render('office/system/health', [
            'checks' => HealthService::checks(),
            'failed' => DB::table('failed_jobs')->latest('id')->limit(50)->get()->map(fn ($j) => [
                'id' => $j->id, 'name' => class_basename(json_decode($j->payload, true)['displayName'] ?? '?'), 'error' => Str::limit(strtok($j->exception, "\n"), 250), 'failed_at' => $j->failed_at,
            ]),
        ]);
    }

    public function retry(int $job): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => [DB::table('failed_jobs')->where('id', $job)->value('uuid') ?? abort(404)]]);

        return $this->done('It will be tried again.');
    }

    public function forget(int $job): RedirectResponse
    {
        DB::table('failed_jobs')->where('id', $job)->delete();

        return $this->done('Removed.');
    }

    public function errors(Request $request): Response
    {
        $status = $request->query('status') === 'solved' ? 'solved' : 'open';

        return Inertia::render('office/system/errors', [
            'errors' => ErrorReport::with('user:id,name')->when($status === 'open', fn ($q) => $q->whereNull('resolved_at'), fn ($q) => $q->whereNotNull('resolved_at'))->latest('last_at')->paginate(30)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function resolve(ErrorReport $error): RedirectResponse
    {
        $error->update(['resolved_at' => $error->resolved_at ? null : now()]);

        return $this->done($error->resolved_at ? 'Marked as solved. It opens again if it comes back.' : 'Opened again.');
    }

    /** What went wrong in the browser of somebody. */
    public function report(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000'], 'stack' => ['nullable', 'string', 'max:20000'], 'url' => ['nullable', 'string', 'max:500']]);
        $place = preg_match('~/([^/\s]+\.(?:js|tsx?))[^\s:]*:(\d+)~', $data['stack'] ?? '', $m) ? "{$m[1]}:{$m[2]}" : null;
        ErrorReport::add('browser', 'Error in the browser', $data['message'], $place, $data['stack'] ?? null, $data['url'] ?? null);

        return response()->json([]);
    }

    public function backups(): Response
    {
        return Inertia::render('office/system/backups', [
            'backups' => Backup::with('user:id,name')->latest('id')->paginate(30)->through(fn ($b) => [...$b->toArray(), 'copies' => array_column($b->copies ?? [], 'place')]),
            'settings' => BackupService::settings(), 'path' => config('office.backup.path'),
        ]);
    }

    public function backup(Request $request): RedirectResponse
    {
        RunBackup::dispatch($request->user()->id);

        return $this->done('The backup has started. It appears here when it is finished.');
    }

    public function checkBackup(Backup $backup): RedirectResponse
    {
        abort_unless($backup->status === 'done', 422, 'Only a finished backup can be tested.');
        RunBackup::dispatch(null, $backup->id);

        return $this->done('The test has started. It fills an empty database with this copy and counts the records.');
    }

    /** The encrypted file, for a copy on a stick. */
    public function downloadBackup(Backup $backup, BackupService $backups): BinaryFileResponse
    {
        if (! $password = Setting::secret('backup_password')) {
            throw ValidationException::withMessages(['backup' => 'Set a backup password first.']);
        }

        $file = $backups->sealed($backup, $password);
        AuditLog::write('exported', 'Backup', $backup->id, $backup->name);

        return response()->download($file)->deleteFileAfterSend();
    }

    public function destroyBackup(Backup $backup, BackupService $backups): RedirectResponse
    {
        abort_if($backup->status === 'running', 422, 'This backup is still running.');
        abort_if($backup->status === 'done' && Backup::where('status', 'done')->count() === 1, 422, 'This is the only good backup. Make another one first.');
        $backups->delete($backup);
        AuditLog::write('deleted', 'Backup', $backup->id, $backup->name);

        return $this->done('Backup deleted.');
    }

    public function backupSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'backup_time' => ['required', 'date_format:H:i'], 'backup_keep_days' => ['required', 'integer', 'between:1,365'], 'backup_keep_months' => ['required', 'integer', 'between:0,60'],
            'backup_folder' => ['nullable', 'string', 'max:300', 'starts_with:/', function ($key, $value, $fail) {
                if (! @is_dir($value) || ! @is_writable($value)) {
                    $fail('This folder does not exist, or the program may not write to it.');
                } elseif (str_starts_with(realpath($value).'/', base_path().'/')) {
                    $fail('Choose a folder outside the program, best on another disk.');
                }
            }],
            'backup_s3_bucket' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9.-]+$/'], 'backup_s3_endpoint' => ['nullable', 'url:https', 'max:255'], 'backup_s3_region' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'backup_s3_key' => ['nullable', 'required_with:backup_s3_bucket', 'string', 'max:255'], 'backup_s3_secret' => ['nullable', 'string', 'max:255'],
            'backup_password' => ['nullable', 'string', 'min:12', 'max:200'],
        ], ['backup_password.min' => 'Use at least 12 characters. This file holds everything the company knows.']);

        if (($data['backup_folder'] ?? null) || ($data['backup_s3_bucket'] ?? null)) {
            if (blank($data['backup_password'] ?? null) && ! Setting::secret('backup_password')) {
                throw ValidationException::withMessages(['backup_password' => 'Copies that leave this computer are encrypted, so they need a password.']);
            }
        }

        // An empty secret means "keep the one that is saved".
        foreach (['backup_s3_secret', 'backup_password'] as $secret) {
            if (filled($data[$secret] ?? null)) {
                $data[$secret] = Crypt::encryptString($data[$secret]);
            } else {
                unset($data[$secret]);
            }
        }

        Setting::put($data);

        return $this->done('Settings saved.');
    }

    public function security(): Response
    {
        $last = SignIn::where(['guard' => 'web', 'result' => 'signed_in'])->selectRaw('user_id, MAX(created_at) AS at')->groupBy('user_id')->pluck('at', 'user_id');
        $sessions = DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>', now()->subMinutes(config('session.lifetime'))->unix())->selectRaw('user_id, COUNT(*) AS n')->groupBy('user_id')->pluck('n', 'user_id');

        return Inertia::render('office/system/security', [
            'rule' => Setting::twoFactor(),
            'people' => User::active()->with('roles.permissions', 'permissions')->orderBy('name')->get()->map(fn (User $u) => [
                ...$u->only('id', 'name', 'email'), 'role' => $u->roleName(), 'has' => $u->hasEnabledTwoFactorAuthentication(), 'needs' => Access::needsTwoFactor($u),
                'last' => $last[$u->id] ?? null, 'sessions' => (int) ($sessions[$u->id] ?? 0),
            ]),
        ]);
    }

    public function rule(Request $request): RedirectResponse
    {
        $data = $request->validate(['two_factor' => ['required', Rule::in(['nobody', 'sensitive', 'everybody'])]]);
        Setting::put($data);

        return $this->done('Settings saved.');
    }

    /** For somebody whose phone is lost. They set up a new one at the next sign-in. */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, 'Change your own phone under My account, Security.');
        Access::mayTouch($request->user(), $user);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $user->endSessions();
        $user->record("removed the phone code of {$user->name}");
        $user->notify(new OfficeNotification('Your sign-in code was removed', "{$request->user()->name} removed it. Set up your phone again at the next sign-in.", '/settings/security', mail: true));

        return $this->done('Removed. They set up a new phone at the next sign-in.');
    }

    public function endSessions(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, 'End your own sessions under My account, Security.');
        Access::mayTouch($request->user(), $user);
        $user->endSessions();
        $user->record("signed {$user->name} out everywhere");

        return $this->done('Signed out everywhere.');
    }
}
