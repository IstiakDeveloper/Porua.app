<?php

namespace App\Console\Commands;

use App\Services\ExamStatusService;
use Illuminate\Console\Command;

class SyncExamStatuses extends Command
{
    protected $signature = 'exams:sync-statuses';

    protected $description = 'Sync exam statuses (upcoming, ongoing, completed) based on start and end dates';

    public function handle(ExamStatusService $statuses): int
    {
        $updated = $statuses->syncDueStatuses();

        $this->info("Synced exam statuses. {$updated} record(s) updated.");

        return self::SUCCESS;
    }
}
