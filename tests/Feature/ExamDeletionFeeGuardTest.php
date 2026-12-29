<?php

namespace Tests\Feature;

use App\Http\Controllers\Exam\ExamController;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\FeeCollection;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ExamDeletionFeeGuardTest extends TestCase
{
    private AcademicYear $year;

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
            '021_create_exams_table',
            '023_create_class_exam_table',
            '024_create_marks_table',
            '026_create_fee_types_table',
            '027_create_fee_structures_table',
            '027a_create_accounts_table',
            '027d_create_transactions_table',
            '028_create_fee_collections_table',
            '037_create_activity_logs_table',
            '2026_11_10_235500_add_username_to_users_table',
            '2026_11_11_100000_create_student_sessions_and_promotion_rules',
            '2026_11_14_130500_add_exam_plan_columns',
            '2026_12_14_100000_add_class_snapshot_to_fee_collections_table',
            '2026_12_29_100000_add_exam_id_to_fee_collections_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->year = AcademicYear::create([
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
            'name' => 'Exam Fee',
            'code' => 'EXM',
            'frequency' => 'quarterly',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('fee_structures')->insert([
            'fee_type_id' => $this->feeTypeId,
            'class_id' => $this->class1->id,
            'academic_year_id' => $this->year->id,
            'amount' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create();
        $admin->setRelation('roles', collect([new Role(['name' => 'Super Admin'])]));
        $this->actingAs($admin);
    }

    private function createStudent(string $name): Student
    {
        $user = User::factory()->create(['name' => $name]);

        return Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-'.$user->id,
            'first_name' => $name,
            'last_name' => 'Test',
            'date_of_birth' => '2015-01-01',
            'gender' => 'male',
            'present_address' => 'Dhaka',
            'permanent_address' => 'Dhaka',
            'academic_year_id' => $this->year->id,
            'class_id' => $this->class1->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => (string) $user->id,
            'admission_date' => $this->year->start_date,
            'status' => 'active',
        ]);
    }

    public function test_deleting_exam_deletes_unpaid_auto_generated_fees(): void
    {
        $s1 = $this->createStudent('Alice');
        $s2 = $this->createStudent('Bob');

        $request = Request::create('/exams', 'POST', [
            'academic_year_id' => $this->year->id,
            'name' => 'First Term 2027',
            'exam_type' => 'first_term',
            'exam_kind' => 'semester',
            'term_number' => 1,
            'start_date' => '2027-04-10',
            'end_date' => '2027-04-20',
            'classes' => [$this->class1->id],
        ]);
        $request->setUserResolver(fn () => auth()->user());

        app(ExamController::class)->store($request);

        $exam = Exam::where('name', 'First Term 2027')->firstOrFail();
        $this->assertSame(2, FeeCollection::where('exam_id', $exam->id)->count());

        $response = app(ExamController::class)->destroy($exam);

        $this->assertStringContainsString('deleted successfully', $response->getSession()->get('success'));
        $this->assertNull(Exam::find($exam->id));
        $this->assertSame(0, FeeCollection::withTrashed()->where('exam_id', $exam->id)->count());
        $this->assertSame(0, FeeCollection::withTrashed()->whereIn('student_id', [$s1->id, $s2->id])->count());
    }

    public function test_exam_cannot_be_deleted_until_collected_fees_are_deleted(): void
    {
        $s1 = $this->createStudent('Alice');
        $s2 = $this->createStudent('Bob');

        $exam = Exam::create([
            'academic_year_id' => $this->year->id,
            'name' => 'Annual 2027',
            'exam_type' => 'final',
            'start_date' => '2027-11-10',
            'end_date' => '2027-11-20',
            'status' => 'upcoming',
        ]);

        $paidFee = FeeCollection::create([
            'receipt_number' => 'FEE-TEST-1',
            'student_id' => $s1->id,
            'fee_type_id' => $this->feeTypeId,
            'academic_year_id' => $this->year->id,
            'exam_id' => $exam->id,
            'month' => 11,
            'year' => 2027,
            'amount' => 500,
            'total_amount' => 500,
            'paid_amount' => 500,
            'payment_date' => '2027-11-01',
            'status' => 'paid',
            'remarks' => 'Auto-generated for exam: Annual 2027',
            'collected_by' => auth()->id(),
        ]);

        // Also include a legacy unpaid fee without exam_id
        FeeCollection::create([
            'receipt_number' => 'FEE-TEST-2',
            'student_id' => $s2->id,
            'fee_type_id' => $this->feeTypeId,
            'academic_year_id' => $this->year->id,
            'exam_id' => null,
            'month' => 11,
            'year' => 2027,
            'amount' => 500,
            'total_amount' => 500,
            'paid_amount' => 0,
            'payment_date' => '2027-11-03',
            'status' => 'pending',
            'remarks' => 'Auto-generated for exam: Annual 2027',
            'collected_by' => auth()->id(),
        ]);

        $blockedResponse = app(ExamController::class)->destroy($exam);
        $this->assertNotNull($blockedResponse->getSession()->get('error'));
        $this->assertNotNull(Exam::find($exam->id));
        $this->assertSame(2, FeeCollection::count());

        // Delete the collected fee; now exam deletion should succeed and remove remaining unpaid fee
        $paidFee->delete();

        $successResponse = app(ExamController::class)->destroy($exam);
        $this->assertStringContainsString('deleted successfully', $successResponse->getSession()->get('success'));
        $this->assertNull(Exam::find($exam->id));
        $this->assertSame(0, FeeCollection::count());
    }
}
