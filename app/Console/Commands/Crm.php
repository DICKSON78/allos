<?php

namespace App\Console\Commands;

use App\Services\AutomationService;
use App\Services\CampaignService;
use App\Services\SalesMailbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Crm extends Command
{
    protected $signature = 'office:crm {--mailbox : Read the emails instead} {--score : Count the points of all open leads again instead}';

    protected $description = 'Send what sequences and campaigns have to send now';

    public function handle(AutomationService $automation, CampaignService $campaigns, SalesMailbox $mailbox): int
    {
        if ($this->option('score')) {
            $automation->score();

            return self::SUCCESS;
        }

        if (! $this->option('mailbox')) {
            $this->info($automation->tick().' steps done, '.$campaigns->tick().' campaign emails sent.');

            return self::SUCCESS;
        }

        try {
            $count = $mailbox->read();
            Cache::forever('crm.mailbox', ['at' => now()->toIso8601String(), 'error' => null]);
            $this->info("{$count} emails taken.");
        } catch (Throwable $e) {
            // Reported once. A server that is away for an hour is no news every minute.
            Cache::get('crm.mailbox')['error'] ?? report($e);
            Cache::forever('crm.mailbox', ['at' => now()->toIso8601String(), 'error' => mb_strimwidth($e->getMessage(), 0, 300, '…')]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
