<?php

namespace App\Console\Commands;

use App\Services\InvoiceService;
use Illuminate\Console\Command;

class MakeRepeating extends Command
{
    protected $signature = 'office:repeat';

    protected $description = 'Make the invoices and bills that repeat and are due by today';

    public function handle(InvoiceService $service): int
    {
        $this->info("Invoices: {$service->makeDue()}. Bills: {$service->copyBills()}.");

        return self::SUCCESS;
    }
}
