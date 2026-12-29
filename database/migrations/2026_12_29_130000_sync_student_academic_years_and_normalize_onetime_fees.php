<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Sync students.academic_year_id with their current academic year session
        if (Schema::hasTable('students') && Schema::hasTable('student_sessions') && Schema::hasTable('academic_years')) {
            $currentAcademicYearId = DB::table('academic_years')
                ->where('is_current', true)
                ->value('id');

            if ($currentAcademicYearId) {
                $mismatchedStudentIds = DB::table('students as s')
                    ->join('student_sessions as ss', 's.id', '=', 'ss.student_id')
                    ->where('ss.academic_year_id', $currentAcademicYearId)
                    ->where(function ($q) use ($currentAcademicYearId) {
                        $q->whereNull('s.academic_year_id')
                            ->orWhere('s.academic_year_id', '!=', $currentAcademicYearId);
                    })
                    ->pluck('s.id')
                    ->all();

                if (! empty($mismatchedStudentIds)) {
                    DB::table('students')
                        ->whereIn('id', $mismatchedStudentIds)
                        ->update([
                            'academic_year_id' => $currentAcademicYearId,
                            'updated_at' => now(),
                        ]);
                }
            }
        }

        // 2. Normalize yearly / one_time fee_collections so month and year are NULL
        if (Schema::hasTable('fee_collections') && Schema::hasTable('fee_types')) {
            $nonMonthlyTypeIds = DB::table('fee_types')
                ->whereIn('frequency', ['yearly', 'one_time'])
                ->pluck('id')
                ->all();

            if (! empty($nonMonthlyTypeIds)) {
                DB::transaction(function () use ($nonMonthlyTypeIds) {
                    // First, cancel any zero-paid duplicate 'paid' rows where a real paid (> 0) row exists in the same session
                    $zeroPaidIds = DB::table('fee_collections as fc')
                        ->whereIn('fc.fee_type_id', $nonMonthlyTypeIds)
                        ->whereNull('fc.deleted_at')
                        ->where('fc.status', 'paid')
                        ->where('fc.paid_amount', '<=', 0)
                        ->whereExists(function ($sub) {
                            $sub->from('fee_collections as real_paid')
                                ->whereColumn('real_paid.student_id', 'fc.student_id')
                                ->whereColumn('real_paid.fee_type_id', 'fc.fee_type_id')
                                ->whereColumn('real_paid.academic_year_id', 'fc.academic_year_id')
                                ->whereColumn('real_paid.id', '!=', 'fc.id')
                                ->whereNull('real_paid.deleted_at')
                                ->where('real_paid.status', 'paid')
                                ->where('real_paid.paid_amount', '>', 0);
                        })
                        ->pluck('fc.id')
                        ->all();

                    if (! empty($zeroPaidIds)) {
                        DB::table('fee_collections')
                            ->whereIn('id', $zeroPaidIds)
                            ->update([
                                'status' => 'cancelled',
                                'updated_at' => now(),
                            ]);
                    }

                    // Next, normalize month/year to NULL on all non-cancelled yearly/one_time records
                    $rowsToNormalize = DB::table('fee_collections')
                        ->whereIn('fee_type_id', $nonMonthlyTypeIds)
                        ->whereNull('deleted_at')
                        ->where('status', '!=', 'cancelled')
                        ->where(function ($q) {
                            $q->whereNotNull('month')->orWhereNotNull('year');
                        })
                        ->orderBy('id')
                        ->get(['id', 'student_id', 'fee_type_id', 'academic_year_id', 'status']);

                    foreach ($rowsToNormalize as $row) {
                        $isUnpaid = in_array($row->status, ['pending', 'partial', 'overdue'], true);

                        if ($isUnpaid && $row->academic_year_id !== null) {
                            $unpaidSessionConflict = DB::table('fee_collections')
                                ->where('id', '!=', $row->id)
                                ->whereNull('deleted_at')
                                ->where('student_id', $row->student_id)
                                ->where('fee_type_id', $row->fee_type_id)
                                ->where('academic_year_id', $row->academic_year_id)
                                ->whereNull('month')
                                ->whereNull('year')
                                ->whereIn('status', ['pending', 'partial', 'overdue'])
                                ->exists();

                            if ($unpaidSessionConflict) {
                                DB::table('fee_collections')
                                    ->where('id', $row->id)
                                    ->update([
                                        'status' => 'cancelled',
                                        'updated_at' => now(),
                                    ]);

                                continue;
                            }
                        }

                        DB::table('fee_collections')
                            ->where('id', $row->id)
                            ->update([
                                'month' => null,
                                'year' => null,
                                'updated_at' => now(),
                            ]);
                    }
                });
            }
        }
    }

    public function down(): void
    {
        // Data normalization migration — intentionally irreversible.
    }
};
