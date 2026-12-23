<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\BackupService;
use Illuminate\Console\Command;

class MakeBackup extends Command
{
    protected $signature = 'office:backup {--due : only when the one of today is missing} {--check : restore the newest copy into an empty database to see that it works}';

    protected $description = 'Copy the database and the files';

    public function handle(BackupService $backups): int
    {
        if ($this->option('check')) {
            $backup = Backup::where('status', 'done')->latest('id')->first();

            if (! $backup) {
                $this->error('There is no backup yet.');

                return self::FAILURE;
            }

            $good = $backups->check($backup);
            $good ? $this->info("{$backup->name} can be restored: {$backup->check_note}") : $this->error("{$backup->name} cannot be restored: {$backup->check_note}");

            return $good ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('due') && ! BackupService::due()) {
            return self::SUCCESS;
        }

        $backup = $backups->run();

        if ($backup->status !== 'done') {
            $this->error($backup->error);

            return self::FAILURE;
        }

        $this->info('Saved in '.$backup->folder());
        $backup->copies && $this->info('Encrypted copy in '.implode(' and ', array_column($backup->copies, 'place')));
        $backup->copy_error && $this->warn($backup->copy_error);

        return self::SUCCESS;
    }
}
