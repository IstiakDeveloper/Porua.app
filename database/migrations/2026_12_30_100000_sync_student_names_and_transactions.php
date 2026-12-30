<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Artisan::call('students:sync-names');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data sync migration — nothing to reverse.
    }
};
