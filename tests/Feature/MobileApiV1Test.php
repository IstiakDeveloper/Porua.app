<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\FeeCollection;
use App\Models\Mark;
use App\Models\Notice;
use App\Models\Result;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentParent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MobileApiV1Test extends TestCase
{
    private Role $studentRole;
    private Role $parentRole;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        foreach ([
            '001_create_users_table',
            '002_create_roles_table',
            '003_create_permissions_table',
            '004_create_role_permission_pivot_tables',
            '005_create_academic_years_table',
            '006_create_classes_table',
            '007_create_sections_table',
            '008_create_subjects_table',
            '010_create_students_table',
            '011_create_student_parents_table',
            '014_create_student_attendance_table',
            '021_create_exams_table',
            '022_create_exam_schedules_table',
            '024_create_marks_table',
            '025_create_results_table',
            '026_create_fee_types_table',
            '027_create_fee_structures_table',
            '027a_create_accounts_table',
            '027d_create_transactions_table',
            '028_create_fee_collections_table',
            '032_create_notices_table',
            '034_create_notifications_table',
            '036_create_settings_table',
            '037_create_activity_logs_table',
            '2025_12_15_073508_create_student_parent_pivot_table',
            '2025_12_20_055228_create_holidays_table',
            '2026_11_10_235500_add_username_to_users_table',
            '2026_12_09_000001_create_personal_access_tokens_table',
            '2026_12_09_000002_create_mobile_activation_tokens_table',
            '2026_12_09_000003_create_mobile_device_tokens_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        \Illuminate\Support\Facades\Schema::table('exams', function (\Illuminate\Database\Schema\Blueprint $table) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('exams', 'exam_kind')) {
                $table->string('exam_kind')->default('annual');
            }
        });

        $this->studentRole = Role::create(['name' => 'Student', 'slug' => 'student']);
        $this->parentRole = Role::create(['name' => 'Parent', 'slug' => 'parent']);

        DB::table('academic_years')->insert([
            'id' => 1,
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ]);
        DB::table('classes')->insert([
            'id' => 1,
            'name' => 'Class 6',
            'numeric_value' => 6,
        ]);
        DB::table('sections')->insert([
            'id' => 1,
            'class_id' => 1,
            'name' => 'A',
        ]);
        DB::table('subjects')->insert([
            'id' => 1,
            'name' => 'Mathematics',
            'code' => 'MATH',
        ]);
        DB::table('fee_types')->insert([
            'id' => 1,
            'name' => 'Tuition Fee',
            'code' => 'TUI',
            'frequency' => 'monthly',
        ]);
    }

    public function test_institute_endpoint_returns_public_metadata(): void
    {
        DB::table('settings')->insert([
            ['key' => 'school_name', 'value' => 'Porua Pilot School', 'type' => 'string'],
            ['key' => 'school_code', 'value' => 'PPS01', 'type' => 'string'],
            ['key' => 'school_phone', 'value' => '01700000000', 'type' => 'string'],
            ['key' => 'institute_type', 'value' => 'school', 'type' => 'string'],
        ]);

        $response = $this->getJson('/api/v1/institute');

        $response->assertOk()
            ->assertJsonPath('data.code', 'PPS01')
            ->assertJsonPath('data.name', 'Porua Pilot School')
            ->assertJsonPath('data.timezone', 'Asia/Dhaka')
            ->assertJsonPath('data.institute_mode', 'school')
            ->assertJsonPath('data.enabled_modules.attendance', true);
    }

    public function test_first_contract_guardian_two_children_and_unlink_revocation(): void
    {
        $parentUser = User::factory()->create([
            'username' => 'guardian1',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);
        $parentUser->roles()->attach($this->parentRole->id);

        $studentUser1 = User::factory()->create(['status' => 'active']);
        $studentUser2 = User::factory()->create(['status' => 'active']);

        $parentRecord = StudentParent::create([
            'user_id' => $parentUser->id,
            'father_name' => 'Guardian One',
            'phone' => '01711111111',
            'status' => 'active',
        ]);

        $child1 = Student::create([
            'user_id' => $studentUser1->id,
            'parent_id' => $parentRecord->id,
            'academic_year_id' => 1,
            'class_id' => 1,
            'section_id' => 1,
            'admission_number' => 'ADM-101',
            'first_name' => 'Ayaan',
            'last_name' => 'Rahman',
            'gender' => 'male',
            'date_of_birth' => '2014-05-01',
            'admission_date' => '2026-01-01',
            'present_address' => 'Dhaka',
            'status' => 'active',
        ]);

        $child2 = Student::create([
            'user_id' => $studentUser2->id,
            'academic_year_id' => 1,
            'class_id' => 1,
            'section_id' => 1,
            'admission_number' => 'ADM-102',
            'first_name' => 'Zara',
            'last_name' => 'Rahman',
            'gender' => 'female',
            'date_of_birth' => '2016-06-01',
            'admission_date' => '2026-01-01',
            'present_address' => 'Dhaka',
            'status' => 'active',
        ]);

        // Link child 2 via pivot table
        $parentRecord->students()->attach($child2->id);

        DB::table('holidays')->insert([
            'name' => 'Victory Day',
            'date' => '2026-12-16',
            'type' => 'public',
            'is_active' => true,
        ]);

        StudentAttendance::create([
            'student_id' => $child1->id,
            'class_id' => 1,
            'section_id' => 1,
            'academic_year_id' => 1,
            'date' => '2026-12-09',
            'status' => 'present',
        ]);

        DB::table('holidays')->insert([
            'name' => 'Victory Day',
            'date' => '2026-12-16',
            'type' => 'public',
            'is_active' => true,
        ]);

        StudentAttendance::create([
            'student_id' => $child2->id,
            'class_id' => 1,
            'section_id' => 1,
            'academic_year_id' => 1,
            'date' => '2026-12-09',
            'status' => 'absent',
        ]);

        $loginRes = $this->postJson('/api/v1/auth/login', [
            'login' => 'guardian1',
            'password' => 'secret123',
            'device_name' => 'pixel-test',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('data.active_role', 'parent');

        $token = $loginRes->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/me/students')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($token)
            ->getJson("/api/v1/students/{$child1->id}/attendance?month=2026-12")
            ->assertOk()
            ->assertJsonPath('data.student.id', $child1->id)
            ->assertJsonPath('data.summary.present', 1)
            ->assertJsonPath('data.summary.absent', 0);

        $this->withToken($token)
            ->getJson("/api/v1/students/{$child2->id}/attendance?month=2026-12")
            ->assertOk()
            ->assertJsonPath('data.student.id', $child2->id)
            ->assertJsonPath('data.summary.present', 0)
            ->assertJsonPath('data.summary.absent', 1);

        // Unlink child 2 and verify original token is immediately denied
        $parentRecord->students()->detach($child2->id);

        $this->withToken($token)
            ->getJson("/api/v1/students/{$child2->id}/attendance?month=2026-12")
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'STUDENT_NOT_AUTHORIZED')
            ->assertJsonMissingPath('data.student');
    }

    public function test_unlinked_parent_returns_empty_list_without_creating_parent_row(): void
    {
        $user = User::factory()->create([
            'username' => 'unlinked_parent',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);
        $user->roles()->attach($this->parentRole->id);

        $token = $this->postJson('/api/v1/auth/login', [
            'login' => 'unlinked_parent',
            'password' => 'secret123',
        ])->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/me/students')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertDatabaseMissing('student_parents', ['user_id' => $user->id]);
    }

    public function test_results_fees_notices_isolation_and_publication_rules(): void
    {
        $studentUser = User::factory()->create([
            'username' => 'student1',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);
        $studentUser->roles()->attach($this->studentRole->id);

        $student = Student::create([
            'user_id' => $studentUser->id,
            'academic_year_id' => 1,
            'class_id' => 1,
            'section_id' => 1,
            'admission_number' => 'ADM-201',
            'first_name' => 'Nadia',
            'last_name' => 'Islam',
            'gender' => 'female',
            'date_of_birth' => '2013-02-01',
            'admission_date' => '2026-01-01',
            'present_address' => 'Dhaka',
            'status' => 'active',
        ]);

        $exam = Exam::create([
            'academic_year_id' => 1,
            'name' => 'Annual Exam',
            'exam_type' => 'final',
            'exam_kind' => 'annual',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-15',
            'status' => 'completed',
            'is_published' => true,
        ]);

        $publishedResult = Result::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'class_id' => 1,
            'total_marks' => 100,
            'obtained_marks' => 88,
            'percentage' => 88,
            'gpa' => 5.00,
            'grade' => 'A+',
            'result_status' => 'pass',
            'is_published' => true,
        ]);

        $draftExam = Exam::create([
            'academic_year_id' => 1,
            'name' => 'Midterm Exam',
            'exam_type' => 'midterm',
            'exam_kind' => 'semester',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
            'status' => 'completed',
            'is_published' => false,
        ]);

        $draftResult = Result::create([
            'exam_id' => $draftExam->id,
            'student_id' => $student->id,
            'class_id' => 1,
            'total_marks' => 100,
            'obtained_marks' => 50,
            'percentage' => 50,
            'gpa' => 3.00,
            'grade' => 'B',
            'result_status' => 'pass',
            'is_published' => false,
        ]);

        Mark::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'subject_id' => 1,
            'class_id' => 1,
            'total_marks' => 100,
            'obtained_marks' => 88,
            'grade' => 'A+',
            'grade_point' => 5.00,
        ]);

        $fee = FeeCollection::create([
            'receipt_number' => 'RCP-20261209-0001',
            'student_id' => $student->id,
            'fee_type_id' => 1,
            'academic_year_id' => 1,
            'month' => 12,
            'year' => 2026,
            'amount' => 1500,
            'total_amount' => 1500,
            'paid_amount' => 1500,
            'payment_date' => '2026-12-01',
            'payment_method' => 'cash',
            'status' => 'paid',
            'collected_by' => $studentUser->id,
        ]);

        $studentNotice = Notice::create([
            'title' => 'Winter Vacation',
            'content' => 'School closed for winter.',
            'type' => 'holiday',
            'priority' => 'high',
            'target_audience' => ['Student'],
            'is_published' => true,
            'published_at' => now(),
            'created_by' => $studentUser->id,
        ]);

        $parentOnlyNotice = Notice::create([
            'title' => 'PTA Meeting',
            'content' => 'Parents only.',
            'type' => 'general',
            'priority' => 'normal',
            'target_audience' => ['Parent'],
            'is_published' => true,
            'published_at' => now(),
            'created_by' => $studentUser->id,
        ]);

        // Login using admission_number (Student ID)
        $loginByAdmission = $this->postJson('/api/v1/auth/login', [
            'login' => 'ADM-201',
            'password' => 'secret123',
        ])->assertOk();

        $token = $loginByAdmission->json('data.token');

        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/profile")
            ->assertOk()
            ->assertJsonPath('data.admission_number', 'ADM-201');

        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/calendar?month=2026-12")
            ->assertOk()
            ->assertJsonPath('data.month', '2026-12');

        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/library")
            ->assertOk()
            ->assertJsonPath('data.issued_books', []);

        // Published result visible; draft result blocked
        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/results")
            ->assertOk()
            ->assertJsonCount(1, 'data.results')
            ->assertJsonPath('data.results.0.id', $publishedResult->id);

        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/results/{$publishedResult->id}")
            ->assertOk()
            ->assertJsonPath('data.marks.0.obtained_marks', '88.00');

        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/results/{$draftResult->id}")
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'RESULT_NOT_PUBLISHED');

        // Fees and receipt
        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/fees")
            ->assertOk()
            ->assertJsonPath('data.currency_code', 'BDT')
            ->assertJsonPath('data.summary.total_paid', '1500.00');

        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/fees/{$fee->id}/receipt")
            ->assertOk()
            ->assertJsonPath('data.receipt.receipt_number', 'RCP-20261209-0001')
            ->assertJsonPath('data.receipt.lines.0.paid_amount', '1500.00');

        // Notices enforce audience identically on list and detail
        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/notices")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $studentNotice->id);

        $this->withToken($token)
            ->getJson("/api/v1/students/{$student->id}/notices/{$parentOnlyNotice->id}")
            ->assertStatus(404);
    }

    public function test_activation_role_switch_and_logout_revocation(): void
    {
        $user = User::factory()->create([
            'username' => 'dualrole',
            'email' => 'dual@example.com',
            'password' => Hash::make('oldpass123'),
            'status' => 'active',
        ]);
        $user->roles()->attach([$this->studentRole->id, $this->parentRole->id]);

        $plainCode = 'ACT-' . Str::random(10);
        DB::table('mobile_activation_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainCode),
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Activate account with new password
        $this->postJson('/api/v1/auth/activate', [
            'login' => 'dualrole',
            'activation_code' => $plainCode,
            'password' => 'newpass1234',
            'password_confirmation' => 'newpass1234',
        ])->assertOk()->assertJsonPath('data.activated', true);

        // Reuse of activation code fails
        $this->postJson('/api/v1/auth/activate', [
            'login' => 'dualrole',
            'activation_code' => $plainCode,
            'password' => 'another1234',
            'password_confirmation' => 'another1234',
        ])->assertStatus(422);

        // Login and switch role
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'login' => 'dualrole',
            'password' => 'newpass1234',
            'role' => 'student',
        ])->assertOk()->assertJsonPath('data.active_role', 'student');

        $token1 = $loginRes->json('data.token');

        $switchRes = $this->withToken($token1)
            ->postJson('/api/v1/auth/role', ['role' => 'parent'])
            ->assertOk()
            ->assertJsonPath('data.active_role', 'parent');

        $token2 = $switchRes->json('data.token');

        // Logout-all revokes token2
        $this->withToken($token2)
            ->deleteJson('/api/v1/auth/sessions')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_notifications_inbox_triggers_and_device_token_cleanup(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $studentUser = User::factory()->create([
            'username' => 'notif_student',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);
        $studentUser->roles()->attach($this->studentRole->id);

        $student = Student::create([
            'user_id' => $studentUser->id,
            'academic_year_id' => 1,
            'class_id' => 1,
            'section_id' => 1,
            'admission_number' => 'ADM-301',
            'first_name' => 'Tariq',
            'last_name' => 'Hasan',
            'gender' => 'male',
            'date_of_birth' => '2014-01-01',
            'admission_date' => '2026-01-01',
            'present_address' => 'Dhaka',
            'status' => 'active',
        ]);

        // Triggers: attendance + fee + notice
        StudentAttendance::create([
            'student_id' => $student->id,
            'class_id' => 1,
            'section_id' => 1,
            'academic_year_id' => 1,
            'date' => '2026-12-09',
            'status' => 'present',
        ]);

        FeeCollection::create([
            'receipt_number' => 'RCP-20261209-0099',
            'student_id' => $student->id,
            'fee_type_id' => 1,
            'academic_year_id' => 1,
            'month' => 12,
            'year' => 2026,
            'amount' => 1200,
            'total_amount' => 1200,
            'paid_amount' => 1200,
            'payment_date' => '2026-12-09',
            'payment_method' => 'cash',
            'status' => 'paid',
            'collected_by' => $studentUser->id,
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'login' => 'ADM-301',
            'password' => 'secret123',
        ])->json('data.token');

        // Register push token
        $this->withToken($token)
            ->postJson('/api/v1/devices/push-token', [
                'fcm_token' => 'fcm-test-token-123',
                'platform' => 'android',
                'locale' => 'bn',
            ])
            ->assertOk()
            ->assertJsonPath('data.registered', true);

        $this->assertDatabaseHas('mobile_device_tokens', [
            'user_id' => $studentUser->id,
            'fcm_token' => 'fcm-test-token-123',
        ]);

        // Fetch inbox
        $inbox = $this->withToken($token)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(2, 'data');

        $firstId = $inbox->json('data.0.id');

        $this->withToken($token)
            ->postJson("/api/v1/notifications/{$firstId}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->withToken($token)
            ->postJson('/api/v1/notifications/read-all')
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // Logout cleans up push token
        $this->withToken($token)
            ->deleteJson('/api/v1/auth/session')
            ->assertOk();

        $this->assertDatabaseCount('mobile_device_tokens', 0);
    }
}
