<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\ErrorReport;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Whether everything that has to run is running. */
class HealthService
{
    /** Called every minute by the scheduler. The answer of the queue shows that a worker is there. */
    public static function beat(): void
    {
        Cache::put('beat:schedule', now()->unix(), now()->addDays(7));

        if (Cache::add('beat:waiting', true, now()->addHour())) {
            dispatch(function () {
                Cache::put('beat:queue', now()->unix(), now()->addDays(7));
                Cache::forget('beat:waiting');
            });
        }
    }

    /** @return list<array{name: string, state: string, value: string, hint: string|null}> state is good, warning or failed */
    public static function checks(): array
    {
        $check = fn (string $name, string $state, string $value, ?string $hint = null) => ['name' => $name, 'state' => $state, 'value' => $value, 'hint' => $state === 'good' ? null : $hint];
        $beat = function (string $key, string $name, string $hint) use ($check) {
            $at = Cache::get("beat:{$key}");
            $age = $at ? now()->unix() - $at : null;

            return $check($name, $age !== null && $age < 660 ? 'good' : 'failed', $age === null ? 'Never seen' : ($age < 330 ? 'Running' : 'Last seen '.now()->subSeconds($age)->diffForHumans()), $hint);
        };
        $backup = Backup::where('status', 'done')->latest('id')->first();
        $old = ! $backup || $backup->created_at->lt(now()->subHours(36));
        $tested = Backup::where('check_passed', true)->latest('checked_at')->first();
        $free = disk_free_space(storage_path()) ?: 0;
        $total = disk_total_space(storage_path()) ?: 1;
        $size = (int) DB::scalar('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = ?', [DB::getDatabaseName()]);
        $failed = DB::table('failed_jobs')->count();
        $errors = ErrorReport::whereNull('resolved_at')->count();
        $production = app()->isProduction();

        return [
            $beat('schedule', 'Scheduler', 'Start "php artisan schedule:work", or cron. Reminders, repeating invoices and backups wait for it.'),
            $beat('queue', 'Background work', 'Start "php artisan queue:work". Emails and notifications wait for it.'),
            self::live($check),
            $check('Email', Setting::canSendMail() ? 'good' : 'warning', Setting::canSendMail() ? 'Set up' : 'Not set up', 'Enter the mail server under Settings. Until then nobody gets an email.'),
            ...self::mailbox($check),
            $check('Newest backup', $old ? 'failed' : 'good', $backup ? $backup->created_at->diffForHumans() : 'None', 'Make a backup now, and see that the scheduler is running.'),
            $check('Copy outside this computer', $backup && $backup->copies && ! $backup->copy_error ? 'good' : 'warning', $backup?->copies ? implode(', ', array_column($backup->copies, 'place')) : 'None', 'Choose a second place under Backups. A broken disk or a theft would take the data and the backups together.'),
            $check('Restore test', $tested && $tested->checked_at->gt(now()->subDays(15)) ? 'good' : 'warning', $tested ? 'Passed '.$tested->checked_at->diffForHumans() : 'Never done', 'Press "Test" next to a backup.'),
            $check('Errors', $errors ? 'warning' : 'good', $errors ? "{$errors} open" : 'None', 'Look under Errors.'),
            $check('Failed background work', $failed ? 'warning' : 'good', (string) $failed, 'Try it again below, or remove it.'),
            $check('Free disk space', $free / $total < 0.05 ? 'failed' : ($free / $total < 0.15 ? 'warning' : 'good'), self::size($free).' of '.self::size($total), 'Make room on the disk.'),
            $check('Database', 'good', self::size($size)),
            $check('Secure address', str_starts_with(config('app.url'), 'https://') ? 'good' : 'warning', config('app.url'), 'Calls, notifications on devices and safe passwords need an address with https.'),
            $check('Mode', $production && ! config('app.debug') ? 'good' : ($production ? 'failed' : 'warning'), app()->environment().(config('app.debug') ? ', shows error details' : ''), $production ? 'Set APP_DEBUG=false. Visitors can see the inside of the program.' : 'Set APP_ENV=production and APP_DEBUG=false on the real server.'),
        ];
    }

    private static function size(int|float $bytes): string
    {
        $step = $bytes > 0 ? min(4, (int) floor(log($bytes, 1024))) : 0;

        return round($bytes / 1024 ** $step, $step > 1 ? 1 : 0).' '.['B', 'KB', 'MB', 'GB', 'TB'][$step];
    }

    /** Nothing while no mailbox is set up. */
    private static function mailbox(callable $check): array
    {
        if (Setting::support()['mailbox_on'] !== '1') {
            return [];
        }

        $last = Cache::get('support.mailbox');
        $old = ! $last || now()->diffInMinutes($last['at'], true) > 10;

        return [$check('Mailbox of support', $old || $last['error'] ? 'failed' : 'good', ! $last ? 'Never read' : ($last['error'] ?? 'Read '.now()->parse($last['at'])->diffForHumans()), 'Look at Support, Settings and press Test.')];
    }

    private static function live(callable $check): array
    {
        if (config('broadcasting.default') === 'poll') {
            return $check('Live updates', 'good', 'Pages ask every few seconds');
        }

        $o = config('broadcasting.connections.reverb.options');
        $socket = $o ? @fsockopen($o['host'], (int) $o['port'], timeout: 1) : false;
        $socket && fclose($socket);

        return $check('Live updates', $socket ? 'good' : 'failed', $socket ? 'Running' : 'Not running', 'Start "php artisan reverb:start". Chat and calls need it.');
    }
}
