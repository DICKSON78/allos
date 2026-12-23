<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\SealedFile;
use AsyncAws\SimpleS3\SimpleS3Client;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Copies of the database and the uploaded files. Each copy is a folder on this computer, and the same again as one
 * file that only opens with the backup password, in a folder on another disk or in a storage service.
 */
class BackupService
{
    public const SETTINGS = ['backup_time', 'backup_keep_days', 'backup_keep_months', 'backup_folder', 'backup_s3_endpoint', 'backup_s3_region', 'backup_s3_bucket', 'backup_s3_key', 'backup_s3_secret', 'backup_password'];

    /** These change all the time and mean nothing after a restore, so they are not compared. */
    private const MOVING = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'backups', 'notifications', 'sign_ins', 'audits'];

    /** @return Collection<string, string|null> what was saved, on top of the usual values; secrets only as "is there one" */
    public static function settings(): Collection
    {
        $saved = Setting::whereIn('key', self::SETTINGS)->pluck('value', 'key');

        return collect(['backup_time' => config('office.backup.time'), 'backup_keep_days' => (string) config('office.backup.keep_days'), 'backup_keep_months' => (string) config('office.backup.keep_months')])
            ->merge($saved->except('backup_s3_secret', 'backup_password'))
            ->merge(['has_s3_secret' => (bool) $saved->get('backup_s3_secret'), 'has_password' => (bool) $saved->get('backup_password')]);
    }

    /** The last moment at which a copy should have been made. A computer that was off then makes it later. */
    public static function due(): bool
    {
        $time = Carbon::parse(self::settings()['backup_time']);
        $last = $time->isFuture() ? $time->subDay() : $time;

        return ! Backup::where('created_at', '>=', $last)->whereIn('status', ['running', 'done'])->exists();
    }

    public function run(?User $by = null): Backup
    {
        $lock = Cache::lock('office-backup', 7200);

        if (! $lock->get()) {
            throw new RuntimeException('Another backup is still running.');
        }

        try {
            // What a stopped computer left behind.
            Backup::where('status', 'running')->update(['status' => 'failed', 'error' => 'It was interrupted.']);
            $backup = Backup::create(['user_id' => $by?->id, 'name' => now()->format('Y-m-d_His'), 'status' => 'running']);

            try {
                $tables = $this->make($backup);
                $backup->update(['status' => 'done', 'tables' => count($tables), 'finished_at' => now(), 'size' => collect(File::files($backup->folder()))->sum(fn ($f) => $f->getSize())]);
            } catch (Throwable $e) {
                $this->failed($backup, $e);

                return $backup;
            }

            $this->sendAway($backup);
            $this->prune();

            return $backup;
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, array{int, int}> how many rows each table had just before and just after */
    private function make(Backup $backup): array
    {
        $folder = $backup->folder();
        File::ensureDirectoryExists(dirname($folder), 0700);
        File::makeDirectory($folder, 0700);
        $before = $this->rows();
        $this->dump("{$folder}/database.sql.gz");
        $after = $this->rows();
        $tables = collect($after)->map(fn ($n, $table) => [min($n, $before[$table] ?? $n), max($n, $before[$table] ?? $n)])->all();
        $this->program(['tar', '-czf', "{$folder}/files.tar.gz", '-C', storage_path('app'), '.'], [0, 1]);
        File::put("{$folder}/manifest.json", json_encode([
            'made_at' => now()->toIso8601String(), 'database' => DB::getDatabaseName(), 'tables' => $tables,
            'files' => ['database.sql.gz' => hash_file('sha256', "{$folder}/database.sql.gz"), 'files.tar.gz' => hash_file('sha256', "{$folder}/files.tar.gz")],
        ], JSON_PRETTY_PRINT));

        return $tables;
    }

    private function dump(string $to): void
    {
        $this->withLogin(function (string $login) use ($to) {
            $program = $this->find('mysqldump', 'mariadb-dump');
            // The program of MySQL 8 asks a MariaDB server for things that it does not have, or that need more rights.
            $version = new Process([$program, '--version']);
            $version->run();
            $mysql = str_contains($version->getOutput(), 'MariaDB') ? [] : ['--column-statistics=0', '--no-tablespaces', '--set-gtid-purged=OFF'];
            $process = new Process([$program, "--defaults-file={$login}", ...$mysql, '--single-transaction', '--quick', '--default-character-set=utf8mb4', DB::getDatabaseName()], timeout: null);
            $process->start();
            $out = gzopen($to, 'wb6') ?: throw new RuntimeException("Cannot write {$to}.");

            foreach ($process->getIterator(Process::ITER_SKIP_ERR) as $part) {
                if (gzwrite($out, $part) !== strlen($part)) {
                    $process->stop();

                    throw new RuntimeException('The disk is full.');
                }
            }

            gzclose($out);

            if (! $process->isSuccessful()) {
                throw new RuntimeException('The database could not be copied: '.Str::limit(trim($process->getErrorOutput()), 400));
            }
        });
    }

    /** Puts the encrypted copy in every place that is set up. */
    public function sendAway(Backup $backup): void
    {
        $settings = self::settings();
        $password = Setting::secret('backup_password');

        if (! $settings->get('backup_folder') && ! $settings->get('backup_s3_bucket')) {
            return;
        }

        $copies = [];
        $errors = [];
        $sealed = null;

        try {
            $sealed = $this->sealed($backup, $password);
            $name = basename($sealed);
            $sum = hash_file('sha256', $sealed);

            foreach (array_filter(['folder' => $settings->get('backup_folder'), 'storage' => $settings->get('backup_s3_bucket')]) as $kind => $where) {
                try {
                    $kind === 'folder' ? $this->toFolder($sealed, $where) : $this->storage()->upload($where, $name, fopen($sealed, 'rb'));
                    $copies[] = ['kind' => $kind, 'place' => $where, 'name' => $name, 'sha256' => $sum];
                } catch (Throwable $e) {
                    $errors[] = "{$where}: ".Str::limit($e->getMessage(), 300);
                }
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        } finally {
            $sealed && File::delete($sealed);
        }

        $backup->update(['copies' => $copies, 'copy_error' => $errors ? Str::limit(implode(' ', $errors), 950) : null]);

        if ($errors) {
            $this->warn('The backup did not reach its second place', $backup->copy_error);
        }
    }

    /** One file with everything a new computer needs, the settings file with the keys included. */
    public function sealed(Backup $backup, #[\SensitiveParameter] ?string $password): string
    {
        if (! $password) {
            throw new RuntimeException('Set a backup password first. Copies that leave this computer are always encrypted.');
        }

        $folder = $backup->folder();
        abort_unless(File::isDirectory($folder), 404, 'This copy is no longer on this computer.');
        $plain = "{$folder}/all.tar";
        $to = config('office.backup.path')."/allos-{$backup->name}.allosbackup";

        try {
            $env = app()->environmentFilePath();
            $this->program(['tar', '-cf', $plain, '-C', $folder, 'manifest.json', 'database.sql.gz', 'files.tar.gz', ...(is_file($env) ? ['-C', dirname($env), basename($env)] : [])]);
            SealedFile::seal($plain, $to, $password);
        } finally {
            File::delete($plain);
        }

        return $to;
    }

    private function toFolder(string $file, string $folder): void
    {
        // Without the disk plugged in, the folder is missing. Making it would only write to the same disk again.
        if (! is_dir($folder) || ! is_writable($folder)) {
            throw new RuntimeException('The folder is missing or cannot be written to. Is the disk connected?');
        }

        $to = rtrim($folder, '/').'/'.basename($file);

        if (! @copy($file, "{$to}.part") || ! rename("{$to}.part", $to)) {
            File::delete("{$to}.part");

            throw new RuntimeException('Writing failed. Is the disk full?');
        }
    }

    private function storage(): SimpleS3Client
    {
        $s = self::settings();

        return new SimpleS3Client(array_filter([
            'endpoint' => $s->get('backup_s3_endpoint'), 'pathStyleEndpoint' => $s->get('backup_s3_endpoint') ? 'true' : null, 'region' => $s->get('backup_s3_region') ?: 'us-east-1',
            'accessKeyId' => $s->get('backup_s3_key'), 'accessKeySecret' => Setting::secret('backup_s3_secret'),
        ]));
    }

    /** Fills an empty database with the copy and counts. A backup that nobody restored is only a hope. */
    public function check(Backup $backup): bool
    {
        // On a shared server the program may not make databases, so an empty one stands ready.
        $given = config('office.backup.check_database');
        $scratch = $given ?: DB::getDatabaseName().'_restore_check';
        abort_if($scratch === DB::getDatabaseName(), 500, 'BACKUP_CHECK_DATABASE must be another database.');
        $clear = function () use ($given, $scratch) {
            if (! $given) {
                return $this->db()->statement("DROP DATABASE IF EXISTS `{$scratch}`");
            }

            $this->db()->statement('SET FOREIGN_KEY_CHECKS=0');

            foreach (array_keys($this->rows($scratch)) as $table) {
                $this->db()->statement("DROP TABLE `{$scratch}`.`{$table}`");
            }

            return $this->db()->statement('SET FOREIGN_KEY_CHECKS=1');
        };

        try {
            $folder = $backup->folder();
            $manifest = json_decode((string) @file_get_contents("{$folder}/manifest.json"), true) ?: throw new RuntimeException('The copy is no longer on this computer.');

            foreach ($manifest['files'] as $file => $sum) {
                if (! is_file("{$folder}/{$file}") || hash_file('sha256', "{$folder}/{$file}") !== $sum) {
                    throw new RuntimeException("The file {$file} is damaged.");
                }
            }

            $this->program(['tar', '-tzf', "{$folder}/files.tar.gz"]);
            $clear();
            $given || $this->db()->statement("CREATE DATABASE `{$scratch}`");
            $this->load("{$folder}/database.sql.gz", $scratch);
            $rows = $this->rows($scratch);
            $wrong = collect($manifest['tables'])->except(self::MOVING)->filter(fn ($range, $table) => ! isset($rows[$table]) || $rows[$table] < $range[0] || $rows[$table] > $range[1]);

            if (count($rows) !== count($manifest['tables']) || $wrong->isNotEmpty()) {
                throw new RuntimeException('Some records are missing after restoring: '.$wrong->keys()->take(5)->implode(', '));
            }

            $away = $this->checkCopies($backup);
            $backup->update(['checked_at' => now(), 'check_passed' => true, 'check_note' => number_format(array_sum($rows)).' records in '.count($rows).' tables'.$away]);
        } catch (Throwable $e) {
            $backup->update(['checked_at' => now(), 'check_passed' => false, 'check_note' => Str::limit($e->getMessage(), 950)]);
            $this->warn('A backup cannot be restored', "{$backup->name}: {$backup->check_note}");
        } finally {
            rescue($clear, report: false);
        }

        return (bool) $backup->check_passed;
    }

    private function checkCopies(Backup $backup): string
    {
        foreach ($backup->copies ?? [] as $copy) {
            if ($copy['kind'] === 'folder') {
                $file = rtrim($copy['place'], '/').'/'.$copy['name'];

                if (! is_file($file) || hash_file('sha256', $file) !== $copy['sha256']) {
                    throw new RuntimeException("The copy in {$copy['place']} is missing or damaged.");
                }

                $open = config('office.backup.path').'/check.tar';

                try {
                    SealedFile::open($file, $open, (string) Setting::secret('backup_password'));
                } finally {
                    File::delete($open);
                }
            } elseif ((int) $this->storage()->headObject(['Bucket' => $copy['place'], 'Key' => $copy['name']])->getContentLength() === 0) {
                throw new RuntimeException("The copy in {$copy['place']} is missing.");
            }
        }

        return $backup->copies ? ', and the second copy is there' : '';
    }

    /** Replaces everything with the copy. $from is a folder of a backup, or an encrypted file. */
    public function restore(string $from, #[\SensitiveParameter] ?string $password = null): void
    {
        $work = null;

        try {
            if (is_file($from)) {
                $work = config('office.backup.path').'/restore-'.Str::random(8);
                File::makeDirectory($work, 0700, true);
                SealedFile::open($from, "{$work}/all.tar", (string) $password);
                $this->program(['tar', '-xf', "{$work}/all.tar", '-C', $work]);
                $from = $work;
            }

            $manifest = json_decode((string) @file_get_contents("{$from}/manifest.json"), true) ?: throw new RuntimeException('There is no backup in this place.');

            foreach ($manifest['files'] as $file => $sum) {
                if (hash_file('sha256', "{$from}/{$file}") !== $sum) {
                    throw new RuntimeException("The file {$file} is damaged. Nothing was changed.");
                }
            }

            Schema::dropAllTables();
            $this->load("{$from}/database.sql.gz", DB::getDatabaseName());
            $this->program(['tar', '-xzf', "{$from}/files.tar.gz", '-C', storage_path('app')]);

            if ($work && is_file("{$work}/.env")) {
                File::move("{$work}/.env", config('office.backup.path').'/restored.env');
            }
        } finally {
            $work && File::deleteDirectory($work);
        }
    }

    private function load(string $from, string $database): void
    {
        $this->withLogin(function (string $login) use ($from, $database) {
            $input = new InputStream;
            $process = new Process([$this->find('mysql', 'mariadb'), "--defaults-file={$login}", '--default-character-set=utf8mb4', $database], timeout: null);
            $process->setInput($input);
            $in = gzopen($from, 'rb') ?: throw new RuntimeException("Cannot read {$from}.");
            $input->onEmpty(fn () => gzeof($in) ? $input->close() : gzread($in, 1 << 20));
            $input->write((string) gzread($in, 1 << 20));
            $process->run();
            gzclose($in);

            if (! $process->isSuccessful()) {
                throw new RuntimeException('The database could not be filled: '.Str::limit(trim($process->getErrorOutput()), 400));
            }
        });
    }

    /** Keeps every copy of the last days, and one of each month before that. */
    public function prune(): void
    {
        $s = self::settings();
        $days = now()->subDays(max(1, (int) $s['backup_keep_days']));
        $months = now()->subMonths((int) $s['backup_keep_months'])->startOfMonth();
        $kept = [];

        // The newest good copy always stays, whatever the settings say.
        foreach (Backup::whereNot('status', 'running')->latest('id')->get() as $i => $backup) {
            $good = $backup->status === 'done';
            $month = $backup->created_at->format('Y-m');
            $keep = $good ? ! $kept || $backup->created_at->gte($days) || ($backup->created_at->gte($months) && $this->lastOfMonth($backup)) : $backup->created_at->gte($days);

            if ($keep) {
                $good && $kept[$month] = true;
            } else {
                rescue(fn () => $this->delete($backup));
            }
        }
    }

    private function lastOfMonth(Backup $backup): bool
    {
        return ! Backup::where('status', 'done')->where('id', '>', $backup->id)->whereBetween('created_at', [$backup->created_at, $backup->created_at->endOfMonth()])->exists();
    }

    public function delete(Backup $backup): void
    {
        foreach ($backup->copies ?? [] as $copy) {
            $copy['kind'] === 'folder' ? File::delete(rtrim($copy['place'], '/').'/'.$copy['name']) : rescue(fn () => $this->storage()->deleteObject(['Bucket' => $copy['place'], 'Key' => $copy['name']])->resolve());
        }

        File::deleteDirectory($backup->folder());
        $backup->delete();
    }

    /** A connection of its own, so that it sees only what is really saved. */
    private function db(): Connection
    {
        config(['database.connections.backup' => DB::connection()->getConfig()]);

        return DB::connection('backup');
    }

    /** @return array<string, int> */
    private function rows(?string $database = null): array
    {
        $database ??= DB::getDatabaseName();
        $tables = array_map(fn ($r) => $r->name, $this->db()->select("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' ORDER BY table_name", [$database]));
        $rows = [];

        foreach (array_chunk($tables, 40) as $some) {
            foreach ($this->db()->select(implode(' UNION ALL ', array_map(fn ($t) => "SELECT '{$t}' AS name, COUNT(*) AS n FROM `{$database}`.`{$t}`", $some))) as $row) {
                $rows[$row->name] = (int) $row->n;
            }
        }

        return $rows;
    }

    /** The password of the database goes through a file that only this user can read, not through the list of programs. */
    private function withLogin(callable $work): void
    {
        $c = DB::connection()->getConfig();
        $file = tempnam(sys_get_temp_dir(), 'allos');
        $quote = fn ($v) => '"'.addcslashes((string) $v, '"\\').'"';
        $socket = $c['unix_socket'] ?? null;
        File::put($file, "[client]\nuser={$quote($c['username'])}\npassword={$quote($c['password'])}\n".($socket ? "socket={$quote($socket)}\n" : "host={$quote($c['host'])}\nport={$c['port']}\nprotocol=tcp\n"));

        try {
            $work($file);
        } finally {
            File::delete($file);
        }
    }

    private function find(string ...$names): string
    {
        foreach ($names as $name) {
            // The chosen folder comes first, because the program has to fit the server.
            $chosen = rtrim((string) config('office.backup.programs'), '/').'/'.$name;

            if ($path = is_executable($chosen) ? $chosen : (new ExecutableFinder)->find($name)) {
                return $path;
            }
        }

        throw new RuntimeException("The program {$names[0]} was not found. Set DB_PROGRAMS in the file .env to its folder.");
    }

    /**
     * @param  list<string>  $command
     * @param  list<int>  $good
     */
    private function program(array $command, array $good = [0]): void
    {
        $process = new Process($command, timeout: null);
        $process->run();

        if (! in_array($process->getExitCode(), $good, true)) {
            throw new RuntimeException("{$command[0]} failed: ".Str::limit(trim($process->getErrorOutput()), 400));
        }
    }

    private function failed(Backup $backup, Throwable $e): void
    {
        File::deleteDirectory($backup->folder());
        $backup->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 950), 'finished_at' => now()]);
        $this->warn('The backup failed', $backup->error);
    }

    private function warn(string $title, string $text): void
    {
        Notification::send(User::active()->permission('settings.manage')->get(), new OfficeNotification($title, Str::limit($text, 200), '/office/system/backups', mail: true));
    }
}
