<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE fee_collections
                ADD student_promotion_id BIGINT UNSIGNED NULL,
                ADD CONSTRAINT fee_collections_student_promotion_id_foreign
                    FOREIGN KEY (student_promotion_id) REFERENCES student_promotions(id) ON DELETE SET NULL,
                MODIFY active_period_key VARCHAR(80) GENERATED ALWAYS AS (
                    CASE WHEN deleted_at IS NULL AND status IN ('pending', 'partial', 'overdue')
                    THEN CONCAT(student_id, '-', fee_type_id, '-', IF(month IS NULL AND year IS NULL,
                        CONCAT('session-', academic_year_id), CONCAT(IFNULL(month, 0), '-', IFNULL(year, 0))))
                    ELSE NULL END
                ) VIRTUAL
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE fee_collections
                DROP FOREIGN KEY fee_collections_student_promotion_id_foreign,
                DROP COLUMN student_promotion_id,
                MODIFY active_period_key VARCHAR(80) GENERATED ALWAYS AS (
                    CASE WHEN deleted_at IS NULL AND status IN ('pending', 'partial', 'overdue')
                    THEN CONCAT(student_id, '-', fee_type_id, '-', IFNULL(month, 0), '-', IFNULL(year, 0))
                    ELSE NULL END
                ) VIRTUAL
        ");
    }
};
