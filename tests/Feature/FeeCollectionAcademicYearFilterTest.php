<?php

namespace Tests\Feature;

use App\Http\Controllers\Fee\FeeCollectionController;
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

final class FeeCollectionAcademicYearFilterTest extends TestCase
{
    private AcademicYear $year2026;

    private AcademicYear $year2027;

    private SchoolClass $class1;

    private Section $sectionA;

    private int $feeTypeId;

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

        $this->year2026 = AcademicYear::create([
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'active',
            'is_current' => false,
        ]);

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

        $this->feeTypeId = DB::table('fee_types')->insertGetId([
            'name' => 'Tuition Fee',
            'code' => 'TUI',
            'frequency' => 'monthly',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create();
        $admin->setRelation('roles', collect([new Role(['name' => 'Super Admin'])]));
        $this->actingAs($admin);
    }

    private function inertiaProps(InertiaResponse $response): array
    {
        $reflection = new \ReflectionProperty($response, 'props');
        $reflection->setAccessible(true);

        return $reflection->getValue($response);
    }

    public function test_fee_collection_index_defaults_to_current_year_and_supports_year_switch_and_all(): void
    {
        $user = User::factory()->create(['name' => 'Test Student']);
        $student = Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-777',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'date_of_birth' => '2016-01-01',
            'gender' => 'male',
            'present_address' => 'Dhaka',
            'permanent_address' => 'Dhaka',
            'academic_year_id' => $this->year2027->id,
            'class_id' => $this->class1->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => '1',
            'admission_date' => '2026-01-01',
            'status' => 'active',
        ]);

        FeeCollection::create([
            'receipt_number' => 'RCP-2026',
            'student_id' => $student->id,
            'fee_type_id' => $this->feeTypeId,
            'academic_year_id' => $this->year2026->id,
            'month' => 12,
            'year' => 2026,
            'amount' => 1000,
            'total_amount' => 1000,
            'paid_amount' => 1000,
            'payment_date' => '2026-12-10',
            'status' => 'paid',
            'collected_by' => auth()->id(),
        ]);

        FeeCollection::create([
            'receipt_number' => 'FEE-2027-DUE',
            'student_id' => $student->id,
            'fee_type_id' => $this->feeTypeId,
            'academic_year_id' => $this->year2027->id,
            'month' => 1,
            'year' => 2027,
            'amount' => 1200,
            'total_amount' => 1200,
            'paid_amount' => 0,
            'payment_date' => '2027-01-10',
            'status' => 'pending',
            'collected_by' => auth()->id(),
        ]);

        // Default -> current year (2027)
        $defaultReq = Request::create('/fee-collections', 'GET', ['tab' => 'dues']);
        $defaultReq->setUserResolver(fn () => auth()->user());
        $defaultProps = $this->inertiaProps(app(FeeCollectionController::class)->index($defaultReq));

        $this->assertSame((string) $this->year2027->id, $defaultProps['filters']['academic_year_id']);
        $this->assertSame(0.0, $defaultProps['stats']['total_collected']);
        $this->assertSame(1200.0, $defaultProps['stats']['pending_fees']);
        $this->assertSame(1, $defaultProps['collections']->total());

        // Switch to 2026
        $req2026 = Request::create('/fee-collections', 'GET', ['academic_year_id' => $this->year2026->id]);
        $req2026->setUserResolver(fn () => auth()->user());
        $props2026 = $this->inertiaProps(app(FeeCollectionController::class)->index($req2026));

        $this->assertSame(1000.0, $props2026['stats']['total_collected']);
        $this->assertSame(0.0, $props2026['stats']['pending_fees']);
        $this->assertSame(1, $props2026['collections']->total());

        // All sessions
        $reqAll = Request::create('/fee-collections', 'GET', ['academic_year_id' => 'all']);
        $reqAll->setUserResolver(fn () => auth()->user());
        $propsAll = $this->inertiaProps(app(FeeCollectionController::class)->index($reqAll));

        $this->assertSame('all', $propsAll['filters']['academic_year_id']);
        $this->assertSame(1000.0, $propsAll['stats']['total_collected']);
        $this->assertSame(1200.0, $propsAll['stats']['pending_fees']);
    }
}
