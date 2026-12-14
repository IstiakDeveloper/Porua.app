<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeCollection;
use App\Models\FeeType;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FeeReceiptPlacementSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    public function test_receipt_preserves_class_1_placement_after_student_is_promoted_to_class_2(): void
    {
        $user = User::create([
            'name' => 'Test Student',
            'email' => 'student@example.com',
            'password' => bcrypt('password'),
            'role' => 'student',
        ]);

        $year1 = AcademicYear::create([
            'name' => '2025',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'is_current' => false,
        ]);

        $year2 = AcademicYear::create([
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
        ]);

        $class1 = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1, 'status' => 'active']);
        $class2 = SchoolClass::create(['name' => 'Class 2', 'numeric_value' => 2, 'status' => 'active']);

        $sec1 = Section::create(['class_id' => $class1->id, 'name' => 'A', 'status' => 'active']);
        $sec2 = Section::create(['class_id' => $class2->id, 'name' => 'B', 'status' => 'active']);

        $student = Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-001',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'academic_year_id' => $year1->id,
            'class_id' => $class1->id,
            'section_id' => $sec1->id,
            'roll_number' => '01',
            'status' => 'active',
        ]);

        StudentSession::syncPlacement($student);

        $feeType = FeeType::create(['name' => 'Tuition Fee', 'frequency' => 'monthly', 'status' => 'active']);

        // Pay fee while in Class 1
        $class1Receipt = FeeCollection::create([
            'receipt_number' => 'RCP-20250110-0001',
            'student_id' => $student->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $year1->id,
            'month' => 1,
            'year' => 2025,
            'amount' => 1000,
            'total_amount' => 1000,
            'paid_amount' => 1000,
            'payment_date' => '2025-01-10',
            'payment_method' => 'cash',
            'status' => 'paid',
            'collected_by' => $user->id,
        ]);

        // Also simulate a legacy row without snapshot columns (class_id = null)
        $legacyId = DB::table('fee_collections')->insertGetId([
            'receipt_number' => 'RCP-20250210-0002',
            'student_id' => $student->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $year1->id,
            'class_id' => null,
            'section_id' => null,
            'roll_number' => null,
            'month' => 2,
            'year' => 2025,
            'amount' => 1000,
            'late_fee' => 0,
            'discount' => 0,
            'total_amount' => 1000,
            'paid_amount' => 1000,
            'payment_date' => '2025-02-10',
            'payment_method' => 'cash',
            'status' => 'paid',
            'collected_by' => $user->id,
        ]);
        $legacyReceipt = FeeCollection::findOrFail($legacyId);

        // Promote student to Class 2
        $student->update([
            'academic_year_id' => $year2->id,
            'class_id' => $class2->id,
            'section_id' => $sec2->id,
            'roll_number' => '05',
        ]);
        StudentSession::syncPlacement($student->fresh());

        // Pay fee in Class 2
        $class2Receipt = FeeCollection::create([
            'receipt_number' => 'RCP-20260110-0003',
            'student_id' => $student->id,
            'fee_type_id' => $feeType->id,
            'academic_year_id' => $year2->id,
            'month' => 1,
            'year' => 2026,
            'amount' => 1200,
            'total_amount' => 1200,
            'paid_amount' => 1200,
            'payment_date' => '2026-01-10',
            'payment_method' => 'cash',
            'status' => 'paid',
            'collected_by' => $user->id,
        ]);

        $class1Placement = $class1Receipt->fresh(['schoolClass', 'section', 'student.schoolClass'])->resolvedPlacement();
        $legacyPlacement = $legacyReceipt->fresh(['schoolClass', 'section', 'student.sessions.schoolClass', 'student.sessions.section'])->resolvedPlacement();
        $class2Placement = $class2Receipt->fresh(['schoolClass', 'section', 'student.schoolClass'])->resolvedPlacement();

        // Class 1 snapshot must remain Class 1, Section A, Roll 01
        $this->assertSame('Class 1', $class1Placement['class_name']);
        $this->assertSame('A', $class1Placement['section_name']);
        $this->assertSame('01', $class1Placement['roll_number']);

        // Legacy row without snapshot must resolve Class 1 via StudentSession
        $this->assertSame('Class 1', $legacyPlacement['class_name']);
        $this->assertSame('A', $legacyPlacement['section_name']);
        $this->assertSame('01', $legacyPlacement['roll_number']);

        // Class 2 receipt must show Class 2, Section B, Roll 05
        $this->assertSame('Class 2', $class2Placement['class_name']);
        $this->assertSame('B', $class2Placement['section_name']);
        $this->assertSame('05', $class2Placement['roll_number']);

        // Class filter scopes must match historical class for snapshot rows
        $this->assertTrue(FeeCollection::forClass($class1->id)->where('id', $class1Receipt->id)->exists());
        $this->assertFalse(FeeCollection::forClass($class2->id)->where('id', $class1Receipt->id)->exists());
        $this->assertTrue(FeeCollection::forClass($class2->id)->where('id', $class2Receipt->id)->exists());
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

        Schema::create('fee_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('frequency')->default('monthly');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('fee_collections', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->nullable();
            $table->foreignId('student_id');
            $table->foreignId('fee_type_id');
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('class_id')->nullable();
            $table->foreignId('section_id')->nullable();
            $table->string('roll_number')->nullable();
            $table->foreignId('student_promotion_id')->nullable();
            $table->integer('month')->nullable();
            $table->integer('year')->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('late_fee', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->date('payment_date')->nullable();
            $table->string('payment_method')->default('cash');
            $table->string('status')->default('pending');
            $table->foreignId('collected_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
