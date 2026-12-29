<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fee_collections') || ! Schema::hasTable('academic_years')) {
            return;
        }

        $years = DB::table('academic_years')
            ->whereNotNull('start_date')
            ->get(['id', 'start_date'])
            ->keyBy('id');

        if ($years->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($years) {
            $fees = DB::table('fee_collections')
                ->whereNull('deleted_at')
                ->where('status', '!=', 'cancelled')
                ->where('remarks', 'Auto-generated on student admission')
                ->whereNotNull('academic_year_id')
                ->get(['id', 'student_id', 'fee_type_id', 'academic_year_id', 'month', 'year']);

            foreach ($fees as $fee) {
                $academicYear = $years->get($fee->academic_year_id);
                if (! $academicYear) {
                    continue;
                }

                $sessionStart = Carbon::parse($academicYear->start_date);
                $targetMonth = (int) $sessionStart->month;
                $targetYear = (int) $sessionStart->year;

                if ($fee->year === null || $fee->month === null) {
                    continue;
                }

                $currentYm = ((int) $fee->year * 100) + (int) $fee->month;
                $targetYm = ($targetYear * 100) + $targetMonth;

                if ($currentYm >= $targetYm) {
                    continue;
                }

                $conflictExists = DB::table('fee_collections')
                    ->where('id', '!=', $fee->id)
                    ->whereNull('deleted_at')
                    ->where('status', '!=', 'cancelled')
                    ->where('student_id', $fee->student_id)
                    ->where('fee_type_id', $fee->fee_type_id)
                    ->where('academic_year_id', $fee->academic_year_id)
                    ->where('month', $targetMonth)
                    ->where('year', $targetYear)
                    ->exists();

                if ($conflictExists) {
                    continue;
                }

                DB::table('fee_collections')
                    ->where('id', $fee->id)
                    ->update([
                        'month' => $targetMonth,
                        'year' => $targetYear,
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    public function down(): void
    {
        // Intentionally left as a no-op to avoid reverting paid/historical billing periods.
    }
};
