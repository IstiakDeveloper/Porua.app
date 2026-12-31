<?php

namespace App\Console\Commands;

use App\Services\Fee\MonthlyBilling;
use Illuminate\Console\Command;

class GenerateMonthlyFees extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fees:generate-monthly {--month=} {--year=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate monthly fee records for all active students';

    /**
     * Execute the console command.
     */
    public function handle(MonthlyBilling $billing): int
    {
        $year = (int) ($this->option('year') ?: now()->year);
        $month = (int) ($this->option('month') ?: now()->month);
        $result = $billing->generate($year, $month);

        $this->info("{$year}-{$month}: created {$result['created']}, already there {$result['skipped']}, errors {$result['errors']}");

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
