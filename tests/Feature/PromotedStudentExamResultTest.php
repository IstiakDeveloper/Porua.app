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
use App\Services\ResultCalculationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PromotedStudentExamResultTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    public function test_previous_year_results_can_be_generated_and_tabulated_after_students_are_promoted(): void
    {
        $user = User::create([
            'name' => 'Promoted Student',
            'email' => 'promoted@example.com',
            'password' => bcrypt('password'),
            'role' => 'student',
        ]);

        $year2026 = AcademicYear::create([
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => false,
        ]);

        $year2027 = AcademicYear::create([
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_current' => true,
        ]);

        $class1 = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1, 'status' => 'active']);
        $class2 = SchoolClass::create(['name' => 'Class 2', 'numeric_value' => 2, 'status' => 'active']);

        $secA = Section::create(['class_id' => $class1->id, 'name' => 'A', 'status' => 'active']);
        $secB = Section::create(['class_id' => $class2->id, 'name' => 'B', 'status' => 'active']);

        $subject = Subject::create([
            'name' => 'Mathematics',
            'code' => 'MATH-1',
            'total_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-101',
            'first_name' => 'Promoted',
            'last_name' => 'Student',
            'academic_year_id' => $year2026->id,
            'class_id' => $class1->id,
            'section_id' => $secA->id,
            'roll_number' => '01',
            'status' => 'active',
        ]);
        StudentSession::syncPlacement($student);

        $exam2026 = Exam::create([
            'name' => 'Annual Exam 2026',
            'academic_year_id' => $year2026->id,
            'exam_kind' => 'annual',
            'start_date' => '2026-11-15',
            'end_date' => '2026-11-30',
        ]);

        Mark::create([
            'exam_id' => $exam2026->id,
            'student_id' => $student->id,
            'class_id' => $class1->id,
            'subject_id' => $subject->id,
            'total_marks' => 100,
            'theory_marks' => 85,
            'practical_marks' => 0,
            'obtained_marks' => 85,
            'is_absent' => false,
            'verified_by' => $user->id,
            'verified_at' => now(),
        ]);

        // Promote student to 2027 Class 2 Section B Roll 05 before generating 2026 results
        StudentSession::where('student_id', $student->id)
            ->where('academic_year_id', $year2026->id)
            ->update(['status' => 'promoted']);

        $student->update([
            'academic_year_id' => $year2027->id,
            'class_id' => $class2->id,
            'section_id' => $secB->id,
            'roll_number' => '05',
        ]);
        StudentSession::syncPlacement($student->fresh());

        $service = app(ResultCalculationService::class);
        $outcome = $service->generate($exam2026->id, $class1->id);

        $this->assertTrue($outcome['success'], $outcome['message']);
        $this->assertSame(1, $outcome['count']);

        $result = Result::where('exam_id', $exam2026->id)
            ->where('student_id', $student->id)
            ->first();

        $this->assertNotNull($result);
        $this->assertSame($class1->id, (int) $result->class_id);
        $this->assertSame(1, (int) $result->class_position);
        $this->assertSame(1, (int) $result->section_position);
        $this->assertSame('pass', $result->result_status);
        $this->assertSame('A+', $result->grade);

        $tabulation = $service->getTabulationData($exam2026->id, $class1->id, $secA->id);
        $this->assertCount(1, $tabulation['rows']);
        $this->assertSame('01', $tabulation['rows'][0]['roll_number']);
        $this->assertSame('A', $tabulation['rows'][0]['section_name']);

        // Confirm resolved students for mark entry also preserve 2026 placement
        $resolved = StudentSession::resolveForExamClass($exam2026, $class1->id, $secA->id);
        $this->assertCount(1, $resolved);
        $this->assertSame($secA->id, (int) $resolved->first()->section_id);
        $this->assertSame('01', $resolved->first()->roll_number);
    }

    public function test_tabulation_sheet_merges_scheduled_class_and_marked_subjects(): void
    {
        $user = User::create([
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

        $schoolClass = SchoolClass::create(['name' => 'Class 5', 'numeric_value' => 5, 'status' => 'active']);
        $section = Section::create(['class_id' => $schoolClass->id, 'name' => 'A', 'status' => 'active']);

        $scheduledSubject = Subject::create([
            'name' => 'Bangla',
            'code' => 'BAN-5',
            'total_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);
        $classOnlySubject = Subject::create([
            'name' => 'English',
            'code' => 'ENG-5',
            'total_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);
        $markOnlySubject = Subject::create([
            'name' => 'Science',
            'code' => 'SCI-5',
            'total_marks' => 100,
            'pass_marks' => 33,
            'status' => 'active',
        ]);
        $trashedSubject = Subject::create([
            'name' => 'Drawing',
            'code' => 'DRW-5',
            'total_marks' => 50,
            'pass_marks' => 17,
            'status' => 'active',
        ]);

        $schoolClass->subjects()->sync([$classOnlySubject->id]);

        $student = Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-201',
            'first_name' => 'Student',
            'last_name' => 'One',
            'academic_year_id' => $year->id,
            'class_id' => $schoolClass->id,
            'section_id' => $section->id,
            'roll_number' => '01',
            'status' => 'active',
        ]);
        StudentSession::syncPlacement($student);

        $exam = Exam::create([
            'name' => 'Half Yearly 2026',
            'academic_year_id' => $year->id,
            'exam_kind' => 'term',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
        ]);

        \App\Models\ExamSchedule::create([
            'exam_id' => $exam->id,
            'class_id' => $schoolClass->id,
            'subject_id' => $scheduledSubject->id,
        ]);

        foreach ([$scheduledSubject, $trashedSubject] as $sub) {
            Mark::create([
                'exam_id' => $exam->id,
                'student_id' => $student->id,
                'class_id' => $schoolClass->id,
                'subject_id' => $sub->id,
                'total_marks' => $sub->total_marks,
                'theory_marks' => 40,
                'practical_marks' => 0,
                'obtained_marks' => 40,
                'is_absent' => false,
                'verified_by' => $user->id,
                'verified_at' => now(),
            ]);
        }

        // Mark with only theory/practical (obtained_marks null before result generation)
        Mark::create([
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'class_id' => $schoolClass->id,
            'subject_id' => $markOnlySubject->id,
            'total_marks' => $markOnlySubject->total_marks,
            'theory_marks' => 55,
            'practical_marks' => 20,
            'obtained_marks' => null,
            'is_absent' => false,
            'verified_by' => $user->id,
            'verified_at' => now(),
        ]);

        $trashedSubject->delete();

        $service = app(ResultCalculationService::class);
        $tabulation = $service->getTabulationData($exam->id, $schoolClass->id);

        $subjectIds = collect($tabulation['subjects'])->pluck('id')->all();
        $this->assertCount(3, $subjectIds);
        $this->assertContains($scheduledSubject->id, $subjectIds);
        $this->assertContains($classOnlySubject->id, $subjectIds);
        $this->assertContains($markOnlySubject->id, $subjectIds);
        $this->assertNotContains($trashedSubject->id, $subjectIds);

        $markOnlyCell = $tabulation['rows'][0]['subject_marks'][$markOnlySubject->id];
        $this->assertEquals(75.0, (float) $markOnlyCell['obtained_marks']);
        $this->assertSame('-', $markOnlyCell['grade']);
        $this->assertSame('-', $markOnlyCell['grade_point']);
    }

    public function test_ranking_is_ordered_by_marks_and_duplicate_subjects_and_promoted_classes_are_handled(): void
    {
        $u1 = User::create(['name' => 'Stu A', 'email' => 'stua@example.com', 'password' => bcrypt('password'), 'role' => 'student']);
        $u2 = User::create(['name' => 'Stu B', 'email' => 'stub@example.com', 'password' => bcrypt('password'), 'role' => 'student']);
        $u3 = User::create(['name' => 'Stu C', 'email' => 'stuc@example.com', 'password' => bcrypt('password'), 'role' => 'student']);

        $class2 = SchoolClass::create(['name' => 'Class 2', 'numeric_value' => 2, 'status' => 'active']);
        $class3 = SchoolClass::create(['name' => 'Class 3', 'numeric_value' => 3, 'status' => 'active']);

        // Two subjects with the same name ("Bangla")
        $banglaA = Subject::create(['name' => 'Bangla', 'code' => 'BAN-2A', 'total_marks' => 100, 'pass_marks' => 33, 'status' => 'active']);
        $banglaB = Subject::create(['name' => 'Bangla', 'code' => 'BAN-2B', 'total_marks' => 100, 'pass_marks' => 33, 'status' => 'active']);
        $math = Subject::create(['name' => 'Math', 'code' => 'MATH-2', 'total_marks' => 100, 'pass_marks' => 33, 'status' => 'active']);

        $class2->subjects()->sync([$banglaA->id, $math->id]);

        $s1 = Student::create(['user_id' => $u1->id, 'first_name' => 'Stu', 'last_name' => 'A', 'class_id' => $class2->id, 'roll_number' => '01', 'status' => 'active']);
        $s2 = Student::create(['user_id' => $u2->id, 'first_name' => 'Stu', 'last_name' => 'B', 'class_id' => $class2->id, 'roll_number' => '02', 'status' => 'active']);
        $s3 = Student::create(['user_id' => $u3->id, 'first_name' => 'Stu', 'last_name' => 'C', 'class_id' => $class2->id, 'roll_number' => '03', 'status' => 'active']);

        // Exam without academic_year_id
        $exam = Exam::create(['name' => 'Annual Exam', 'academic_year_id' => null, 'exam_kind' => 'annual']);

        // s1: 70 + 70 = 140 (higher GPA: 4.0 + 4.0 = 4.0)
        Mark::create(['exam_id' => $exam->id, 'student_id' => $s1->id, 'class_id' => $class2->id, 'subject_id' => $banglaA->id, 'total_marks' => 100, 'obtained_marks' => 70, 'verified_by' => $u1->id, 'verified_at' => now()]);
        Mark::create(['exam_id' => $exam->id, 'student_id' => $s1->id, 'class_id' => $class2->id, 'subject_id' => $math->id, 'total_marks' => 100, 'obtained_marks' => 70, 'verified_by' => $u1->id, 'verified_at' => now()]);

        // s2: 95 + 50 = 145 (higher total marks, lower GPA: (5.0 + 3.0)/2 = 4.0, or 99 + 48 = 147 -> (5.0+2.0)/2 = 3.5)
        Mark::create(['exam_id' => $exam->id, 'student_id' => $s2->id, 'class_id' => $class2->id, 'subject_id' => $banglaB->id, 'total_marks' => 100, 'obtained_marks' => 99, 'verified_by' => $u1->id, 'verified_at' => now()]);
        Mark::create(['exam_id' => $exam->id, 'student_id' => $s2->id, 'class_id' => $class2->id, 'subject_id' => $math->id, 'total_marks' => 100, 'obtained_marks' => 48, 'verified_by' => $u1->id, 'verified_at' => now()]);

        // Promote s1 and s2 to Class 3 after marks entry
        $s1->update(['class_id' => $class3->id]);
        $s2->update(['class_id' => $class3->id]);

        $service = app(ResultCalculationService::class);
        $outcome = $service->generate($exam->id, $class2->id);
        $this->assertTrue($outcome['success']);

        // Tabulation for Class 2: s2 (147 marks) must rank #1, s1 (140 marks) #2, s3 (no result) #3
        $tabClass2 = $service->getTabulationData($exam->id, $class2->id);
        $this->assertCount(2, $tabClass2['subjects']); // Bangla deduplicated + Math
        $this->assertSame([$s2->id, $s1->id, $s3->id], array_column($tabClass2['rows'], 'student_id'));
        $this->assertSame(1, $tabClass2['rows'][0]['class_position']);
        $this->assertSame(2, $tabClass2['rows'][1]['class_position']);
        $this->assertNull($tabClass2['rows'][2]['class_position']);

        // Roll sort option: s1 (roll 01), s2 (roll 02), s3 (roll 03)
        $tabClass2Roll = $service->getTabulationData($exam->id, $class2->id, null, 'roll');
        $this->assertSame([$s1->id, $s2->id, $s3->id], array_column($tabClass2Roll['rows'], 'student_id'));

        // Tabulation for Class 3 must NOT include s1 or s2 from Class 2's exam
        $tabClass3 = $service->getTabulationData($exam->id, $class3->id);
        $this->assertCount(0, $tabClass3['rows']);
    }

    public function test_same_year_promotion_still_resolves_annual_exam_in_previous_class_not_promoted_class(): void
    {
        $u1 = User::create(['name' => 'Promoted Same Year', 'email' => 'sameyear@example.com', 'password' => bcrypt('password'), 'role' => 'student']);

        $year2026 = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
        $class2 = SchoolClass::create(['name' => 'Class 2', 'numeric_value' => 2, 'status' => 'active']);
        $class3 = SchoolClass::create(['name' => 'Class 3', 'numeric_value' => 3, 'status' => 'active']);
        $secA = Section::create(['class_id' => $class2->id, 'name' => 'A', 'status' => 'active']);
        $secB = Section::create(['class_id' => $class3->id, 'name' => 'B', 'status' => 'active']);
        $subject = Subject::create(['name' => 'English', 'code' => 'ENG-2', 'total_marks' => 100, 'pass_marks' => 33, 'status' => 'active']);

        $student = Student::create([
            'user_id' => $u1->id,
            'first_name' => 'Promoted',
            'last_name' => 'SameYear',
            'academic_year_id' => $year2026->id,
            'class_id' => $class3->id,
            'section_id' => $secB->id,
            'roll_number' => '12',
            'status' => 'active',
        ]);
        // Simulate overwritten same-year student_session pointing to Class 3
        StudentSession::syncPlacement($student);

        \App\Models\StudentPromotion::create([
            'student_id' => $student->id,
            'from_academic_year_id' => $year2026->id,
            'to_academic_year_id' => $year2026->id,
            'from_class_id' => $class2->id,
            'to_class_id' => $class3->id,
            'from_section_id' => $secA->id,
            'to_section_id' => $secB->id,
            'from_roll' => '03',
            'to_roll' => '12',
            'promotion_date' => '2026-12-20',
            'status' => 'promoted',
        ]);

        $exam2026 = Exam::create([
            'name' => 'Annual 2026',
            'academic_year_id' => $year2026->id,
            'exam_kind' => 'annual',
            'start_date' => '2026-11-15',
            'end_date' => '2026-11-30',
        ]);

        Mark::create([
            'exam_id' => $exam2026->id,
            'student_id' => $student->id,
            'class_id' => $class2->id,
            'subject_id' => $subject->id,
            'total_marks' => 100,
            'obtained_marks' => 88,
            'verified_by' => $u1->id,
            'verified_at' => now(),
        ]);

        $service = app(ResultCalculationService::class);
        $service->generate($exam2026->id, $class2->id);

        $tabClass2 = $service->getTabulationData($exam2026->id, $class2->id);
        $this->assertCount(1, $tabClass2['rows']);
        $this->assertSame('03', $tabClass2['rows'][0]['roll_number']);

        $tabClass3 = $service->getTabulationData($exam2026->id, $class3->id);
        $this->assertCount(0, $tabClass3['rows']);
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
            $table->string('code')->nullable();
            $table->integer('total_marks')->default(100);
            $table->integer('pass_marks')->default(33);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('class_subject', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id');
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

        Schema::create('student_promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('from_academic_year_id')->nullable();
            $table->foreignId('to_academic_year_id')->nullable();
            $table->foreignId('from_class_id');
            $table->foreignId('to_class_id');
            $table->foreignId('from_section_id')->nullable();
            $table->foreignId('to_section_id')->nullable();
            $table->string('from_roll')->nullable();
            $table->string('to_roll')->nullable();
            $table->date('promotion_date')->nullable();
            $table->string('status')->default('promoted');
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
    }
}
