<?php

namespace App\Console\Commands;

use App\Services\Fee\MonthlyBilling;
use Illuminate\Console\Command;

class UpdateOverdueFees extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fees:update-overdue';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update overdue fees status and calculate late fees';

    /**
     * Execute the console command.
     */
    public function handle(MonthlyBilling $billing): int
    {
        $this->info('Updated bills: '.$billing->updateOverdue());

        return self::SUCCESS;
    }
}
