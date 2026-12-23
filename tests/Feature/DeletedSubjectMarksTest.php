<?php

namespace Tests\Feature;

use App\Http\Controllers\Academic\SubjectController;
use App\Http\Controllers\Exam\MarkController;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\Mark;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\Subject;
use App\Models\User;
use App\Services\ResultCalculationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DeletedSubjectMarksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    public function test_deleted_subject_remains_visible_on_marks_and_can_be_reassigned_or_purged(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $studentUser = User::create([
            'name' => 'Student One',
            'email' => 'student1@example.com',
            'password' => bcrypt('password'),
            'role' => 'student',
        ]);

        $year = AcademicYear::create([
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
        ]);

        $class = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1, 'status' => 'active']);
        $section = Section::create(['class_id' => $class->id, 'name' => 'A', 'status' => 'active']);

        $wrongSubject = Subject::create([
            'name' => 'Wrong Subject',
            'code' => 'WRG-1',
            'total_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);

        $correctSubject = Subject::create([
            'name' => 'English',
            'code' => 'ENG-1',
            'total_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);

        $student = Student::create([
            'user_id' => $studentUser->id,
            'admission_number' => 'ADM-01',
            'first_name' => 'Student',
            'last_name' => 'One',
            'academic_year_id' => $year->id,
            'class_id' => $class->id,
            'section_id' => $section->id,
            'roll_number' => '01',
            'status' => 'active',
        ]);
        StudentSession::syncPlacement($student);

        $exam = Exam::create([
            'name' => 'Annual Exam 2026',
            'academic_year_id' => $year->id,
            'exam_kind' => 'annual',
            'start_date' => '2026-11-15',
            'end_date' => '2026-11-30',
        ]);

        $mark = Mark::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'class_id' => $class->id,
            'subject_id' => $wrongSubject->id,
            'total_marks' => 100,
            'theory_marks' => 75,
            'practical_marks' => 0,
            'obtained_marks' => 75,
            'is_absent' => false,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);

        app(ResultCalculationService::class)->generate($exam->id, $class->id);

        // Simulate legacy soft-deleted subject
        $wrongSubject->delete();

        $loadedMark = Mark::with('subject')->findOrFail($mark->id);
        $this->assertNotNull($loadedMark->subject);
        $this->assertSame('Wrong Subject', $loadedMark->subject->name);

        // Reassign marks to active subject without needing permission middleware
        $this->be($admin);
        $controller = new class(
            app(\App\Services\MarkGuard::class),
            app(\App\Services\ExamStatusService::class),
            app(ResultCalculationService::class),
        ) extends MarkController {
            public function authorize($ability, $arguments = [])
            {
                return true;
            }
        };

        $reassignRequest = Request::create('/marks/reassign-subject', 'POST', [
            'exam_id' => $exam->id,
            'class_id' => $class->id,
            'from_subject_id' => $wrongSubject->id,
            'to_subject_id' => $correctSubject->id,
        ]);

        $response = $controller->reassignSubject($reassignRequest);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame($correctSubject->id, (int) $mark->fresh()->subject_id);

        // Now purge marks for correctSubject and confirm Result is cleaned up
        $purgeRequest = Request::create('/marks/purge-subject', 'POST', [
            'exam_id' => $exam->id,
            'class_id' => $class->id,
            'subject_id' => $correctSubject->id,
        ]);

        $purgeResponse = $controller->purgeSubjectMarks($purgeRequest);
        $this->assertSame(302, $purgeResponse->getStatusCode());
        $this->assertDatabaseCount('marks', 0);
        $this->assertDatabaseCount('results', 0);
    }

    public function test_subject_cannot_be_deleted_when_marks_exist(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin2@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $subject = Subject::create([
            'name' => 'Science',
            'code' => 'SCI-1',
            'total_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);

        Mark::create([
            'exam_id' => 1,
            'student_id' => 1,
            'class_id' => 1,
            'subject_id' => $subject->id,
            'total_marks' => 100,
            'obtained_marks' => 60,
        ]);

        $this->be($admin);
        $subjectController = new class extends SubjectController {
            public function authorize($ability, $arguments = [])
            {
                return true;
            }
        };

        $response = $subjectController->destroy($subject);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertNull($subject->fresh()->deleted_at);
    }

    private function createMinimalSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('student');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('numeric_value')->default(1);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id');
            $table->string('name');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_bengali')->nullable();
            $table->string('code')->nullable();
            $table->integer('total_marks')->default(100);
            $table->integer('pass_marks')->default(33);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('teacher_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id');
            $table->foreignId('subject_id');
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('admission_number')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('class_id')->nullable();
            $table->foreignId('section_id')->nullable();
            $table->string('roll_number')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('student_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('academic_year_id');
            $table->foreignId('class_id');
            $table->foreignId('section_id')->nullable();
            $table->string('roll_number')->nullable();
            $table->string('status')->default('enrolled');
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('academic_year_id')->nullable();
            $table->string('exam_kind')->nullable();
            $table->integer('term_number')->nullable();
            $table->integer('min_attendance_percent')->nullable();
            $table->boolean('marks_locked')->default(false);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exam_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id');
            $table->foreignId('class_id');
            $table->foreignId('subject_id');
            $table->timestamps();
        });

        Schema::create('grade_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->nullable();
            $table->string('grade_name');
            $table->decimal('grade_point', 4, 2);
            $table->decimal('min_marks', 5, 2);
            $table->decimal('max_marks', 5, 2)->nullable();
            $table->string('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id');
            $table->foreignId('student_id');
            $table->foreignId('class_id');
            $table->foreignId('subject_id');
            $table->decimal('total_marks', 8, 2)->default(100);
            $table->decimal('theory_marks', 8, 2)->nullable();
            $table->decimal('practical_marks', 8, 2)->nullable();
            $table->decimal('obtained_marks', 8, 2)->nullable();
            $table->string('grade')->nullable();
            $table->decimal('grade_point', 4, 2)->nullable();
            $table->boolean('is_absent')->default(false);
            $table->foreignId('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id');
            $table->foreignId('student_id');
            $table->foreignId('class_id');
            $table->decimal('total_marks', 8, 2)->default(0);
            $table->decimal('obtained_marks', 8, 2)->default(0);
            $table->decimal('percentage', 5, 2)->default(0);
            $table->decimal('gpa', 4, 2)->default(0);
            $table->string('grade')->nullable();
            $table->integer('class_position')->nullable();
            $table->integer('section_position')->nullable();
            $table->string('result_status')->nullable();
            $table->string('remarks')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('action')->nullable();
            $table->string('description')->nullable();
            $table->string('model_type')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
    }
}
