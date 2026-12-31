<?php

use App\Services\Fee\MonthlyBilling;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Editing a receipt used to write a year on session fees, so they no longer counted as paid.
        DB::table('fee_collections')->where('status', 'paid')->whereNull('month')->whereNotNull('year')->whereNull('batch_id')
            ->whereIn('fee_type_id', DB::table('fee_types')->whereIn('frequency', ['yearly', 'one_time'])->select('id'))
            ->update(['year' => null]);

        // Bills made by the old generator before this release was installed.
        app(MonthlyBilling::class)->repairUnpaid();
    }

    public function down(): void
    {
        // A correction of wrong values; there is nothing to go back to.
    }
};
