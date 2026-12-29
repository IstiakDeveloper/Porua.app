<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('fee_collections', 'exam_id')) {
            Schema::table('fee_collections', function (Blueprint $table) {
                $table->foreignId('exam_id')
                    ->nullable()
                    ->after('student_promotion_id')
                    ->constrained('exams')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('fee_collections', 'exam_id')) {
            Schema::table('fee_collections', function (Blueprint $table) {
                $table->dropConstrainedForeignId('exam_id');
            });
        }
    }
};
