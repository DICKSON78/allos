<?php

namespace App\Jobs;

use App\Models\Backup;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A backup, or a test of one, that somebody asked for on the page. */
class RunBackup implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 7200;

    public function __construct(public ?int $userId, public ?int $checkId = null) {}

    public function handle(BackupService $backups): void
    {
        $this->checkId === null ? $backups->run(User::find($this->userId)) : ($b = Backup::find($this->checkId)) && $backups->check($b);
    }
}
