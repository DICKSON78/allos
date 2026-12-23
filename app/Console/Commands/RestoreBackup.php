<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class RestoreBackup extends Command
{
    protected $signature = 'office:restore {from : a folder in storage/backups, or an .allosbackup file}';

    protected $description = 'Replace all data and files with a backup';

    public function handle(BackupService $backups): int
    {
        $from = (string) realpath((string) $this->argument('from'));

        if ($from === '') {
            $this->error('There is no such file or folder.');

            return self::FAILURE;
        }

        $password = is_file($from) ? $this->secret('Backup password') : null;
        $this->warn("This replaces everything in the office with the copy in {$from}.");

        if ($this->ask('Type RESTORE to continue') !== 'RESTORE') {
            return self::FAILURE;
        }

        try {
            // Whatever is here now can be brought back too.
            if (Schema::hasTable('backups') && ($now = $backups->run())->status !== 'done') {
                $this->error("The present data could not be saved first, so nothing was changed: {$now->error}");

                return self::FAILURE;
            }

            $backups->restore($from, $password);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Restored.'.(isset($now) ? " The data from before is in {$now->folder()}." : ''));
        is_file(config('office.backup.path').'/restored.env') && $this->warn('The settings file of the old computer is in '.config('office.backup.path').'/restored.env. Copy APP_KEY from it into .env, or saved passwords and signatures cannot be read.');
        $this->call('migrate', ['--force' => true]);

        return self::SUCCESS;
    }
}
