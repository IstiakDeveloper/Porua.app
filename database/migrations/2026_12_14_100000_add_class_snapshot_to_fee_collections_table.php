<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_collections', function (Blueprint $table) {
            if (! Schema::hasColumn('fee_collections', 'class_id')) {
                $table->foreignId('class_id')
                    ->nullable()
                    ->after('academic_year_id')
                    ->constrained('classes')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('fee_collections', 'section_id')) {
                $table->foreignId('section_id')
                    ->nullable()
                    ->after('class_id')
                    ->constrained('sections')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('fee_collections', 'roll_number')) {
                $table->string('roll_number')
                    ->nullable()
                    ->after('section_id');
            }
        });

        // Add index if not already present
        try {
            Schema::table('fee_collections', function (Blueprint $table) {
                $table->index(['class_id', 'section_id'], 'fee_collections_class_section_idx');
            });
        } catch (\Throwable) {
            // Index may already exist
        }

        $this->backfillSnapshots();
    }

    public function down(): void
    {
        try {
            Schema::table('fee_collections', function (Blueprint $table) {
                $table->dropIndex('fee_collections_class_section_idx');
            });
        } catch (\Throwable) {
            // Ignore if missing
        }

        Schema::table('fee_collections', function (Blueprint $table) {
            if (Schema::hasColumn('fee_collections', 'roll_number')) {
                $table->dropColumn('roll_number');
            }
            if (Schema::hasColumn('fee_collections', 'section_id')) {
                $table->dropConstrainedForeignId('section_id');
            }
            if (Schema::hasColumn('fee_collections', 'class_id')) {
                $table->dropConstrainedForeignId('class_id');
            }
        });
    }

    private function backfillSnapshots(): void
    {
        // Load lookup maps into memory to backfill safely across both MySQL and SQLite without data loss.
        $sessions = [];
        if (Schema::hasTable('student_sessions')) {
            foreach (DB::table('student_sessions')->get(['student_id', 'academic_year_id', 'class_id', 'section_id', 'roll_number']) as $s) {
                $sessions[$s->student_id.'-'.$s->academic_year_id] = $s;
            }
        }

        $promotionsById = [];
        $promotionsByFromYear = [];
        if (Schema::hasTable('student_promotions')) {
            foreach (DB::table('student_promotions')->get([
                'id',
                'student_id',
                'from_academic_year_id',
                'from_class_id',
                'from_section_id',
                'from_roll',
                'to_class_id',
                'to_section_id',
                'to_roll',
            ]) as $p) {
                $promotionsById[$p->id] = $p;
                $promotionsByFromYear[$p->student_id.'-'.$p->from_academic_year_id] = $p;
            }
        }

        $students = [];
        foreach (DB::table('students')->get(['id', 'academic_year_id', 'class_id', 'section_id', 'roll_number']) as $st) {
            $students[$st->id] = $st;
        }

        DB::table('fee_collections')
            ->whereNull('class_id')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($sessions, $promotionsById, $promotionsByFromYear, $students) {
                foreach ($rows as $row) {
                    $classId = null;
                    $sectionId = null;
                    $rollNumber = null;

                    $sessionKey = $row->student_id.'-'.$row->academic_year_id;

                    // 1. Prefer exact student_sessions match for (student_id, academic_year_id)
                    if ($row->academic_year_id && isset($sessions[$sessionKey])) {
                        $session = $sessions[$sessionKey];
                        $classId = $session->class_id;
                        $sectionId = $session->section_id;
                        $rollNumber = $session->roll_number;
                    }

                    // 2. If this is a promotion admission fee, use the promotion's target class
                    if ($classId === null && $row->student_promotion_id && isset($promotionsById[$row->student_promotion_id])) {
                        $promo = $promotionsById[$row->student_promotion_id];
                        if ($promo->to_class_id) {
                            $classId = $promo->to_class_id;
                            $sectionId = $promo->to_section_id;
                            $rollNumber = $promo->to_roll;
                        }
                    }

                    // 3. Fallback to promotion's from_class if academic_year matches from_academic_year_id
                    if ($classId === null && $row->academic_year_id && isset($promotionsByFromYear[$sessionKey])) {
                        $promo = $promotionsByFromYear[$sessionKey];
                        $classId = $promo->from_class_id;
                        $sectionId = $promo->from_section_id;
                        $rollNumber = $promo->from_roll;
                    }

                    // 4. Fallback to student's current placement only if academic_year matches (or fee has no academic_year_id)
                    if ($classId === null && isset($students[$row->student_id])) {
                        $student = $students[$row->student_id];
                        if ($row->academic_year_id === null || (int) $student->academic_year_id === (int) $row->academic_year_id) {
                            $classId = $student->class_id;
                            $sectionId = $student->section_id;
                            $rollNumber = $student->roll_number;
                        }
                    }

                    if ($classId !== null) {
                        DB::table('fee_collections')
                            ->where('id', $row->id)
                            ->whereNull('class_id')
                            ->update([
                                'class_id' => $classId,
                                'section_id' => $sectionId,
                                'roll_number' => $rollNumber,
                            ]);
                    }
                }
            });
    }
};
