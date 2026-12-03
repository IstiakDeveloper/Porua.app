<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeStatuses(['promoted', 'detained', 'passed_out', 'repeat_parent_request']);
    }

    public function down(): void
    {
        foreach (['student_promotions', 'student_sessions'] as $table) {
            if (DB::table($table)->where('status', 'repeat_parent_request')->exists()) {
                throw new RuntimeException('Parent-request repeat decisions are in use. Resolve them before rolling back.');
            }
        }

        $this->changeStatuses(['promoted', 'detained', 'passed_out']);
    }

    private function changeStatuses(array $statuses): void
    {
        Schema::table('student_promotions', function (Blueprint $table) use ($statuses) {
            $table->enum('status', $statuses)->default('promoted')->change();
        });
        Schema::table('student_sessions', function (Blueprint $table) use ($statuses) {
            $table->enum('status', ['enrolled', ...$statuses])->default('enrolled')->change();
        });
    }
};
