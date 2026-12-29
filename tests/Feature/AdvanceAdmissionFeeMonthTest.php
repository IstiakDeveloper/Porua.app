<?php

namespace Tests\Feature;

use App\Http\Controllers\Accounting\Reports\DueReportController;
use App\Http\Controllers\Student\StudentController;
use App\Models\AcademicYear;
use App\Models\FeeCollection;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response as InertiaResponse;
use Tests\TestCase;

final class AdvanceAdmissionFeeMonthTest extends TestCase
{
    private AcademicYear $year2027;

    private SchoolClass $class1;

    private Section $sectionA;

    private int $admissionFeeTypeId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        foreach ([
            '001_create_users_table',
            '005_create_academic_years_table',
            '006_create_classes_table',
            '007_create_sections_table',
            '010_create_students_table',
            '013_create_student_promotions_table',
            '026_create_fee_types_table',
            '027_create_fee_structures_table',
            '027a_create_accounts_table',
            '027d_create_transactions_table',
            '028_create_fee_collections_table',
            '036_create_settings_table',
            '037_create_activity_logs_table',
            '2026_11_10_235500_add_username_to_users_table',
            '2026_11_11_100000_create_student_sessions_and_promotion_rules',
            '2026_12_14_100000_add_class_snapshot_to_fee_collections_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->year2027 = AcademicYear::create([
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'status' => 'active',
            'is_current' => true,
        ]);

        $this->class1 = SchoolClass::create([
            'name' => 'Class 1',
            'numeric_value' => 1,
            'order' => 1,
            'status' => 'active',
        ]);

        $this->sectionA = Section::create([
            'class_id' => $this->class1->id,
            'name' => 'A',
            'status' => 'active',
        ]);

        $this->admissionFeeTypeId = DB::table('fee_types')->insertGetId([
            'name' => 'Admission Fee',
            'code' => 'ADM',
            'frequency' => 'yearly',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('fee_structures')->insert([
            'fee_type_id' => $this->admissionFeeTypeId,
            'class_id' => $this->class1->id,
            'academic_year_id' => $this->year2027->id,
            'amount' => 1500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create();
        $admin->setRelation('roles', collect([new Role(['name' => 'Super Admin'])]));
        $this->actingAs($admin);
    }

    public function test_advance_admission_in_dec_2026_bills_under_jan_2027_and_appears_in_january_due_report(): void
    {
        $user = User::factory()->create(['name' => 'Advance Student']);
        $student = Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-901',
            'first_name' => 'Advance',
            'last_name' => 'Student',
            'date_of_birth' => '2018-05-01',
            'gender' => 'male',
            'present_address' => 'Dhaka',
            'permanent_address' => 'Dhaka',
            'academic_year_id' => $this->year2027->id,
            'class_id' => $this->class1->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => '1',
            'admission_date' => '2026-12-29',
            'status' => 'active',
        ]);

        $method = new \ReflectionMethod(StudentController::class, 'autoGenerateStudentFees');
        $method->setAccessible(true);
        $method->invoke(app(StudentController::class), $student);

        $fee = FeeCollection::where('student_id', $student->id)->firstOrFail();
        $this->assertNull($fee->month);
        $this->assertNull($fee->year);

        $dueRequest = Request::create('/accounting/reports/due', 'GET', [
            'academic_year_id' => $this->year2027->id,
        ]);
        $dueRequest->setUserResolver(fn () => auth()->user());

        /** @var InertiaResponse $response */
        $response = app(DueReportController::class)->index($dueRequest);
        $reflection = new \ReflectionProperty($response, 'props');
        $reflection->setAccessible(true);
        $props = $reflection->getValue($response);

        $this->assertSame(1500, (int) $props['summary']['totalRemaining']);
        $this->assertSame(1500, (int) $props['reportData']['nonMonthly']['total_amount']);
        $this->assertSame(0, (int) $props['reportData']['monthly'][0]['total_amount']);
    }

    public function test_migration_aligns_existing_dec_2026_advance_admission_fees_without_data_loss(): void
    {
        $user = User::factory()->create(['name' => 'Existing Student']);
        $student = Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-902',
            'first_name' => 'Existing',
            'last_name' => 'Student',
            'date_of_birth' => '2018-05-01',
            'gender' => 'female',
            'present_address' => 'Dhaka',
            'permanent_address' => 'Dhaka',
            'academic_year_id' => $this->year2027->id,
            'class_id' => $this->class1->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => '2',
            'admission_date' => '2026-12-20',
            'status' => 'active',
        ]);

        $paidFee = FeeCollection::create([
            'receipt_number' => 'FEE-DEC-PAID',
            'student_id' => $student->id,
            'fee_type_id' => $this->admissionFeeTypeId,
            'academic_year_id' => $this->year2027->id,
            'month' => 12,
            'year' => 2026,
            'amount' => 1500,
            'total_amount' => 1500,
            'paid_amount' => 1500,
            'payment_date' => '2026-12-20',
            'status' => 'paid',
            'remarks' => 'Auto-generated on student admission',
            'collected_by' => auth()->id(),
        ]);

        (require database_path('migrations/2026_12_29_110000_align_advance_admission_fee_months.php'))->up();

        $paidFee->refresh();
        $this->assertSame(1, $paidFee->month);
        $this->assertSame(2027, $paidFee->year);
        $this->assertSame('1500.00', (string) $paidFee->paid_amount);
        $this->assertSame('2026-12-20', $paidFee->payment_date->format('Y-m-d'));
        $this->assertSame('paid', $paidFee->status);
    }
}
