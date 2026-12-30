<?php

namespace App\Console\Commands;

use App\Services\SupportMailbox;
use App\Services\TicketService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Support extends Command
{
    protected $signature = 'office:support {--mailbox : Read the emails instead}';

    protected $description = 'Watch the promised times of tickets, or read the mailbox of support';

    public function handle(TicketService $tickets, SupportMailbox $mailbox): int
    {
        if (! $this->option('mailbox')) {
            $tickets->tick();

            return self::SUCCESS;
        }

        try {
            $count = $mailbox->read();
            Cache::forever('support.mailbox', ['at' => now()->toIso8601String(), 'error' => null]);
            $this->info("{$count} emails taken.");
        } catch (Throwable $e) {
            // Reported once. A server that is away for an hour is no news every minute.
            Cache::get('support.mailbox')['error'] ?? report($e);
            Cache::forever('support.mailbox', ['at' => now()->toIso8601String(), 'error' => mb_strimwidth($e->getMessage(), 0, 300, '…')]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
