<?php

namespace Tests\Feature;

use App\Models\FeeCollection;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class RepeatAdmissionFeeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        foreach ([
            '001_create_users_table', '005_create_academic_years_table', '006_create_classes_table',
            '007_create_sections_table', '010_create_students_table', '013_create_student_promotions_table',
            '014_create_student_attendance_table', '021_create_exams_table', '025_create_results_table',
            '026_create_fee_types_table', '027_create_fee_structures_table', '027a_create_accounts_table',
            '027d_create_transactions_table', '028_create_fee_collections_table', '037_create_activity_logs_table',
            '2026_11_10_235500_add_username_to_users_table', '2026_11_11_100000_create_student_sessions_and_promotion_rules',
            '2026_12_03_100000_add_parent_request_to_promotion_statuses',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        // The production fee-link migration also alters a MySQL generated column.
        Schema::table('fee_collections', fn (Blueprint $table) => $table->foreignId('student_promotion_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('exams', fn (Blueprint $table) => $table->string('exam_kind')->default('annual'));

        foreach ([1 => 2026, 2 => 2027] as $id => $year) {
            DB::table('academic_years')->insert(['id' => $id, 'name' => "$year", 'start_date' => "$year-01-01", 'end_date' => "$year-12-31"]);
            DB::table('classes')->insert(['id' => $id, 'name' => "Class $id", 'numeric_value' => $id]);
            DB::table('sections')->insert(['id' => $id, 'class_id' => $id, 'name' => 'A']);
        }
        DB::table('fee_types')->insert(['id' => 1, 'name' => 'Admission Fee', 'code' => 'ADM', 'frequency' => 'yearly']);
        $user = User::factory()->create();
        $user->setRelation('roles', collect([new Role(['name' => 'Super Admin'])]));
        $this->actingAs($user);
    }

    private function student(): Student
    {
        $user = User::factory()->create();

        return Student::create([
            'user_id' => $user->id, 'academic_year_id' => 1, 'class_id' => 1, 'section_id' => 1,
            'admission_number' => "ADM-{$user->id}", 'first_name' => 'Test', 'last_name' => 'Student',
            'gender' => 'female', 'date_of_birth' => '2018-01-01', 'admission_date' => '2026-01-01', 'present_address' => 'Dhaka',
        ]);
    }

    private function configureFee(int $classId, int $amount): void
    {
        DB::table('fee_structures')->insert(['academic_year_id' => 2, 'class_id' => $classId, 'fee_type_id' => 1, 'amount' => $amount]);
    }

    private function recordDecisions(array $decisions): void
    {
        $this->post(route('student-promotions.store'), [
            'from_academic_year_id' => 1, 'to_academic_year_id' => 2,
            'promotion_date' => '2026-12-03', 'decisions' => $decisions,
        ])->assertSessionHasNoErrors()->assertRedirect(route('student-promotions.index'));
    }

    public function test_all_decisions_use_the_enrolled_class_and_parent_request_preserves_the_pass_result(): void
    {
        $repeat = $this->student();
        $detained = $this->student();
        $promoted = $this->student();
        $leaving = $this->student();
        $exam = DB::table('exams')->insertGetId(['academic_year_id' => 1, 'name' => 'Annual', 'start_date' => '2026-11-01', 'end_date' => '2026-11-15']);
        DB::table('results')->insert(['exam_id' => $exam, 'student_id' => $repeat->id, 'class_id' => 1, 'total_marks' => 100,
            'obtained_marks' => 80, 'percentage' => 80, 'result_status' => 'pass', 'is_published' => true]);
        $this->configureFee(1, 500);
        $this->configureFee(2, 700);
        $this->recordDecisions([
            ['student_id' => $repeat->id, 'status' => 'repeat_parent_request', 'to_section_id' => 1],
            ['student_id' => $detained->id, 'status' => 'detained', 'to_section_id' => 1],
            ['student_id' => $promoted->id, 'status' => 'promoted', 'to_class_id' => 2, 'to_section_id' => 2],
            ['student_id' => $leaving->id, 'status' => 'passed_out'],
        ]);
        $this->assertDatabaseHas('results', ['student_id' => $repeat->id, 'result_status' => 'pass']);
        $this->assertDatabaseHas('student_sessions', ['student_id' => $repeat->id, 'academic_year_id' => 1, 'status' => 'repeat_parent_request']);
        $this->assertDatabaseHas('student_sessions', ['student_id' => $repeat->id, 'academic_year_id' => 2, 'class_id' => 1, 'section_id' => 1, 'status' => 'enrolled']);
        foreach ([[$repeat, 500], [$detained, 500], [$promoted, 700]] as [$student, $amount]) {
            $this->assertDatabaseHas('fee_collections', ['student_id' => $student->id, 'academic_year_id' => 2,
                'student_promotion_id' => $student->promotions()->sole()->id, 'status' => 'pending', 'amount' => $amount]);
        }
        $this->assertDatabaseMissing('fee_collections', ['student_id' => $leaving->id]);
        $this->delete(route('student-promotions.destroy', $repeat->promotions()->sole()))->assertSessionHas('success');
        $this->assertDatabaseHas('fee_collections', ['student_id' => $repeat->id, 'status' => 'cancelled']);
        $this->assertDatabaseMissing('student_sessions', ['student_id' => $repeat->id, 'academic_year_id' => 2]);
    }

    public function test_missing_fee_recovery_is_scoped_to_the_selected_session_and_safe_to_retry(): void
    {
        $students = collect(['detained', 'repeat_parent_request'])->map(fn ($status) => [
            'student_id' => $this->student()->id, 'status' => $status, 'to_section_id' => 1,
        ]);
        $this->recordDecisions($students->all());
        $url = route('student-promotions.repeat-admission-fees');
        $this->post($url, ['academic_year_id' => 2])->assertSessionHas('success', fn ($message) => str_contains($message, 'No admission fee configured for Class 1'));
        $this->configureFee(1, 500);
        $this->post($url, ['academic_year_id' => 1])->assertSessionHas('success');
        $this->assertDatabaseEmpty('fee_collections');
        $paidFee = ['receipt_number' => 'MANUAL', 'student_id' => $students[0]['student_id'], 'fee_type_id' => 1,
            'academic_year_id' => 2, 'amount' => 500, 'total_amount' => 500, 'paid_amount' => 500,
            'payment_date' => '2027-01-01', 'status' => 'paid', 'collected_by' => auth()->id()];
        FeeCollection::create($paidFee);
        FeeCollection::create(array_merge($paidFee, ['receipt_number' => 'PREVIOUS', 'student_id' => $students[1]['student_id'], 'academic_year_id' => 1]));
        $this->post($url, ['academic_year_id' => 2])->assertSessionHas('success', fn ($message) => str_contains($message, '2027: 1.'));
        $this->post($url, ['academic_year_id' => 2])->assertSessionHas('success', fn ($message) => str_contains($message, '2027: 0.'));
        $this->assertDatabaseCount('fee_collections', 3);
        $this->assertDatabaseHas('fee_collections', ['student_id' => $students[1]['student_id'], 'academic_year_id' => 2, 'status' => 'pending']);
    }
}
