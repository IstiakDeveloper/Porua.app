<?php

namespace Tests\Feature;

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
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicResultSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    private function createMinimalSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('user_type')->default('student');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('numeric_value')->default(1);
            $table->string('status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes');
            $table->string('name');
            $table->unsignedBigInteger('teacher_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years');
            $table->foreignId('class_id')->nullable()->constrained('classes');
            $table->foreignId('section_id')->nullable()->constrained('sections');
            $table->string('admission_number')->nullable();
            $table->string('student_id')->nullable();
            $table->string('roll_number')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('name_en')->nullable();
            $table->string('name_bn')->nullable();
            $table->string('status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('student_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('academic_year_id')->constrained('academic_years');
            $table->foreignId('class_id')->constrained('classes');
            $table->foreignId('section_id')->nullable()->constrained('sections');
            $table->string('roll_number')->nullable();
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years');
            $table->string('name');
            $table->string('status')->default('completed');
            $table->boolean('is_published')->default(true);
            $table->boolean('marks_locked')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams');
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('class_id')->constrained('classes');
            $table->foreignId('subject_id')->constrained('subjects');
            $table->decimal('total_marks', 8, 2)->default(100);
            $table->decimal('obtained_marks', 8, 2)->default(85);
            $table->string('grade')->default('A+');
            $table->decimal('grade_point', 3, 2)->default(5.00);
            $table->boolean('is_absent')->default(false);
            $table->timestamps();
        });

        Schema::create('results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams');
            $table->foreignId('student_id')->constrained('students');
            $table->foreignId('class_id')->constrained('classes');
            $table->decimal('total_marks', 8, 2)->default(100);
            $table->decimal('obtained_marks', 8, 2)->default(85);
            $table->decimal('percentage', 5, 2)->default(85);
            $table->decimal('gpa', 3, 2)->default(5.00);
            $table->string('grade')->default('A+');
            $table->integer('class_position')->nullable();
            $table->integer('section_position')->nullable();
            $table->string('result_status')->default('pass');
            $table->text('remarks')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });
    }

    public function test_public_result_can_be_searched_by_admission_id_roll_or_name_and_hides_unpublished(): void
    {
        $year = AcademicYear::create(['name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['name' => 'Class 5', 'numeric_value' => 5]);
        $section = Section::create(['class_id' => $class->id, 'name' => 'A']);
        $subject = Subject::create(['name' => 'Mathematics', 'code' => 'MATH']);

        $user1 = User::create(['name' => 'Ayaan Rahman', 'email' => 'ayaan@example.com']);
        $student1 = Student::create([
            'user_id' => $user1->id,
            'academic_year_id' => $year->id,
            'class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => '260001',
            'roll_number' => '101',
            'first_name' => 'Ayaan',
            'last_name' => 'Rahman',
        ]);
        StudentSession::create([
            'student_id' => $student1->id,
            'academic_year_id' => $year->id,
            'class_id' => $class->id,
            'section_id' => $section->id,
            'roll_number' => '101',
        ]);

        $user2 = User::create(['name' => 'Nabila Islam', 'email' => 'nabila@example.com']);
        $student2 = Student::create([
            'user_id' => $user2->id,
            'academic_year_id' => $year->id,
            'class_id' => $class->id,
            'section_id' => $section->id,
            'admission_number' => '260002',
            'roll_number' => '102',
            'first_name' => 'Nabila',
            'last_name' => 'Islam',
        ]);

        $exam = Exam::create(['academic_year_id' => $year->id, 'name' => 'Annual Exam 2026']);

        Mark::create([
            'exam_id' => $exam->id,
            'student_id' => $student1->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'total_marks' => 100,
            'obtained_marks' => 90,
            'grade' => 'A+',
            'grade_point' => 5.00,
        ]);

        $published = Result::create([
            'exam_id' => $exam->id,
            'student_id' => $student1->id,
            'class_id' => $class->id,
            'is_published' => true,
        ]);

        $unpublished = Result::create([
            'exam_id' => $exam->id,
            'student_id' => $student2->id,
            'class_id' => $class->id,
            'is_published' => false,
        ]);

        // Search by admission ID
        $this->get('/check-result?q=260001')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Results')
                ->has('results', 1)
                ->where('results.0.id', $published->id)
                ->where('results.0.admission_number', '260001')
            );

        // Search by roll number
        $this->get('/check-result?q=101')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Results')
                ->has('results', 1)
                ->where('results.0.roll_number', '101')
            );

        // Search by student name
        $this->get('/check-result?q=Ayaan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Results')
                ->has('results', 1)
                ->where('results.0.student_name', 'Ayaan Rahman')
            );

        // Unpublished result must NOT appear
        $this->get('/check-result?q=260002')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Results')
                ->has('results', 0)
            );

        // Unpublished marksheet must return 404
        $this->get("/check-result/{$unpublished->id}/marksheet")
            ->assertNotFound();
    }
}
