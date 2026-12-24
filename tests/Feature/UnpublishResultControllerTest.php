<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\Result;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UnpublishResultControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('user_type')->default('admin');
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
            $table->softDeletes();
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
            $table->string('result_status')->default('pass');
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        (require database_path('migrations/037_create_activity_logs_table.php'))->up();

        $user = User::create(['name' => 'Admin', 'email' => 'admin@example.com']);
        $role = new Role(['name' => 'Super Admin']);
        $role->setRelation('permissions', collect());
        $user->setRelation('roles', collect([$role]));
        $this->actingAs($user);
        Gate::before(fn () => true);
    }

    public function test_can_unpublish_all_published_results_across_all_exams(): void
    {
        $year = AcademicYear::create(['name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1]);
        $exam1 = Exam::create(['academic_year_id' => $year->id, 'name' => 'Exam 1', 'is_published' => true, 'marks_locked' => true]);
        $exam2 = Exam::create(['academic_year_id' => $year->id, 'name' => 'Exam 2', 'is_published' => true, 'marks_locked' => true]);

        Result::create(['exam_id' => $exam1->id, 'student_id' => 1, 'class_id' => $class->id, 'is_published' => true]);
        Result::create(['exam_id' => $exam2->id, 'student_id' => 2, 'class_id' => $class->id, 'is_published' => true]);

        $this->post('/results/unpublish', [
            'exam_id' => 'all',
            'class_id' => 'all',
        ])->assertRedirect();

        $this->assertSame(0, Result::where('is_published', true)->count());
        $this->assertFalse($exam1->fresh()->marks_locked);
        $this->assertFalse($exam2->fresh()->marks_locked);
        $this->assertFalse($exam1->fresh()->is_published);
        $this->assertFalse($exam2->fresh()->is_published);
    }

    public function test_can_unpublish_a_single_result_row(): void
    {
        $year = AcademicYear::create(['name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1]);
        $exam = Exam::create(['academic_year_id' => $year->id, 'name' => 'Exam 1', 'is_published' => true, 'marks_locked' => true]);

        $r1 = Result::create(['exam_id' => $exam->id, 'student_id' => 1, 'class_id' => $class->id, 'is_published' => true]);
        $r2 = Result::create(['exam_id' => $exam->id, 'student_id' => 2, 'class_id' => $class->id, 'is_published' => true]);

        $this->post('/results/unpublish', [
            'result_id' => $r1->id,
        ])->assertRedirect();

        $this->assertFalse($r1->fresh()->is_published);
        $this->assertTrue($r2->fresh()->is_published);
        $this->assertTrue($exam->fresh()->marks_locked);

        $this->post('/results/unpublish', [
            'result_id' => $r2->id,
        ])->assertRedirect();

        $this->assertFalse($r2->fresh()->is_published);
        $this->assertFalse($exam->fresh()->marks_locked);
    }

    public function test_can_unpublish_multiple_selected_results(): void
    {
        $year = AcademicYear::create(['name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1]);
        $exam = Exam::create(['academic_year_id' => $year->id, 'name' => 'Exam 1', 'is_published' => true, 'marks_locked' => true]);

        $r1 = Result::create(['exam_id' => $exam->id, 'student_id' => 1, 'class_id' => $class->id, 'is_published' => true]);
        $r2 = Result::create(['exam_id' => $exam->id, 'student_id' => 2, 'class_id' => $class->id, 'is_published' => true]);
        $r3 = Result::create(['exam_id' => $exam->id, 'student_id' => 3, 'class_id' => $class->id, 'is_published' => true]);

        $this->post('/results/unpublish', [
            'result_ids' => [$r1->id, $r2->id],
        ])->assertRedirect();

        $this->assertFalse($r1->fresh()->is_published);
        $this->assertFalse($r2->fresh()->is_published);
        $this->assertTrue($r3->fresh()->is_published);
        $this->assertTrue($exam->fresh()->marks_locked);
    }
}
