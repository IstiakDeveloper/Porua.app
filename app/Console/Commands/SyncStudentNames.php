<?php

namespace App\Console\Commands;

use App\Models\FeeCollection;
use App\Models\Student;
use App\Models\Transaction;
use Illuminate\Console\Command;

class SyncStudentNames extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'students:sync-names';

    /**
     * The console command description.
     */
    protected $description = 'Resync users.name and fee transaction descriptions from students first_name and last_name';

    public function handle(): int
    {
        $syncedStudents = 0;
        $syncedTransactions = 0;

        Student::with('user:id,name')->chunkById(200, function ($students) use (&$syncedStudents, &$syncedTransactions) {
            foreach ($students as $student) {
                if (! $student->user) {
                    continue;
                }

                $expectedName = trim(($student->first_name ?? '').' '.($student->last_name ?? ''));
                if ($expectedName === '') {
                    continue;
                }

                $oldUserName = $student->user->name;
                if ($oldUserName !== $expectedName) {
                    $student->user->update(['name' => $expectedName]);
                    $syncedStudents++;

                    if ($oldUserName) {
                        $receiptNumbers = FeeCollection::where('student_id', $student->id)
                            ->whereNotNull('receipt_number')
                            ->distinct()
                            ->pluck('receipt_number');

                        if ($receiptNumbers->isNotEmpty()) {
                            $transactions = Transaction::whereIn('reference_number', $receiptNumbers)
                                ->where('description', 'like', "%from {$oldUserName}%")
                                ->get();

                            foreach ($transactions as $trx) {
                                $trx->update([
                                    'description' => str_replace("from {$oldUserName}", "from {$expectedName}", $trx->description),
                                ]);
                                $syncedTransactions++;
                            }
                        }
                    }
                }
            }
        });

        $this->info("Synced {$syncedStudents} student user name(s) and {$syncedTransactions} transaction description(s).");

        return self::SUCCESS;
    }
}
