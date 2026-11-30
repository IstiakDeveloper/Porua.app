<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('teachers') && ! Schema::hasColumn('teachers', 'leaving_reason')) {
            Schema::table('teachers', function (Blueprint $table) {
                $table->text('leaving_reason')->nullable()->after('leaving_date');
            });
        }

        if (! Schema::hasTable('status_histories')) {
            Schema::create('status_histories', function (Blueprint $table) {
                $table->id();
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->string('previous_status')->nullable();
                $table->string('new_status');
                $table->date('effective_date');
                $table->text('reason')->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['model_type', 'model_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('status_histories');

        if (Schema::hasTable('teachers') && Schema::hasColumn('teachers', 'leaving_reason')) {
            Schema::table('teachers', function (Blueprint $table) {
                $table->dropColumn('leaving_reason');
            });
        }
    }
};
