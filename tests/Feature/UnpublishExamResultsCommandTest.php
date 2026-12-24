<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\Result;
use App\Models\SchoolClass;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UnpublishExamResultsCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('numeric_value')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years');
            $table->string('name');
            $table->string('exam_type')->nullable();
            $table->string('exam_kind')->nullable();
            $table->integer('term_number')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->date('result_publish_date')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('completed');
            $table->boolean('is_published')->default(false);
            $table->boolean('marks_locked')->default(false);
            $table->integer('min_attendance_percent')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams');
            $table->unsignedBigInteger('student_id');
            $table->foreignId('class_id')->constrained('classes');
            $table->decimal('total_marks', 8, 2)->default(100);
            $table->decimal('obtained_marks', 8, 2)->default(80);
            $table->decimal('percentage', 5, 2)->default(80);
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

    public function test_unpublishes_results_for_a_specific_exam_and_unlocks_exam(): void
    {
        $year = AcademicYear::create(['name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1]);
        $exam = Exam::create([
            'academic_year_id' => $year->id,
            'name' => 'Final Exam',
            'is_published' => true,
            'marks_locked' => true,
            'published_at' => now(),
        ]);

        $result = Result::create([
            'exam_id' => $exam->id,
            'student_id' => 1,
            'class_id' => $class->id,
            'is_published' => true,
        ]);

        $this->artisan("exams:unpublish-results --exam={$exam->id} --force")
            ->assertExitCode(0);

        $this->assertFalse($result->fresh()->is_published);
        $exam->refresh();
        $this->assertFalse($exam->is_published);
        $this->assertFalse($exam->marks_locked);
        $this->assertNull($exam->published_at);
    }

    public function test_unpublishes_only_specified_class_and_keeps_exam_locked_when_other_class_is_published(): void
    {
        $year = AcademicYear::create(['name' => '2026', 'is_current' => true]);
        $classOne = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1]);
        $classTwo = SchoolClass::create(['name' => 'Class 2', 'numeric_value' => 2]);
        $exam = Exam::create([
            'academic_year_id' => $year->id,
            'name' => 'Mid Term',
            'is_published' => true,
            'marks_locked' => true,
            'published_at' => now(),
        ]);

        $r1 = Result::create([
            'exam_id' => $exam->id,
            'student_id' => 1,
            'class_id' => $classOne->id,
            'is_published' => true,
        ]);
        $r2 = Result::create([
            'exam_id' => $exam->id,
            'student_id' => 2,
            'class_id' => $classTwo->id,
            'is_published' => true,
        ]);

        $this->artisan("exams:unpublish-results --exam={$exam->id} --class={$classOne->id} --force")
            ->assertExitCode(0);

        $this->assertFalse($r1->fresh()->is_published);
        $this->assertTrue($r2->fresh()->is_published);
        $this->assertTrue($exam->fresh()->marks_locked);
    }

    public function test_unpublishes_all_published_results_across_exams(): void
    {
        $year = AcademicYear::create(['name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1]);

        $exam1 = Exam::create([
            'academic_year_id' => $year->id,
            'name' => 'Exam 1',
            'is_published' => true,
            'marks_locked' => true,
        ]);
        $exam2 = Exam::create([
            'academic_year_id' => $year->id,
            'name' => 'Exam 2',
            'is_published' => true,
            'marks_locked' => true,
        ]);

        Result::create(['exam_id' => $exam1->id, 'student_id' => 1, 'class_id' => $class->id, 'is_published' => true]);
        Result::create(['exam_id' => $exam2->id, 'student_id' => 2, 'class_id' => $class->id, 'is_published' => true]);

        $this->artisan('exams:unpublish-results --all --force')
            ->assertExitCode(0);

        $this->assertSame(0, Result::where('is_published', true)->count());
        $this->assertFalse($exam1->fresh()->marks_locked);
        $this->assertFalse($exam2->fresh()->marks_locked);
    }

    public function test_fails_when_combining_all_and_exam_options(): void
    {
        $this->artisan('exams:unpublish-results --all --exam=1 --force')
            ->assertExitCode(1);
    }
}
