<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('fee_collections', function (Blueprint $table) {
            $table->index(['status', 'payment_date'], 'fee_collections_status_payment_date_idx');
            $table->index(['academic_year_id', 'status'], 'fee_collections_year_status_idx');
            $table->index(['student_id', 'fee_type_id', 'month', 'year', 'status'], 'fee_collections_period_lookup_idx');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->index(['status', 'academic_year_id', 'class_id'], 'students_status_year_class_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fee_collections', function (Blueprint $table) {
            $table->dropIndex('fee_collections_status_payment_date_idx');
            $table->dropIndex('fee_collections_year_status_idx');
            $table->dropIndex('fee_collections_period_lookup_idx');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_status_year_class_idx');
        });
    }
};
