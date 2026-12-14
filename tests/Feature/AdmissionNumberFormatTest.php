<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdmissionNumberFormatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('class_id')->nullable();
            $table->foreignId('section_id')->nullable();
            $table->string('admission_number')->unique();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->date('admission_date')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_next_admission_number_generates_6_digit_yy_sequence(): void
    {
        $user = User::create([
            'name' => 'Student One',
            'email' => 's1@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->assertSame('260001', Student::nextAdmissionNumber('2026-12-14'));
        $this->assertSame('250001', Student::nextAdmissionNumber('2025-05-01'));

        Student::create([
            'user_id' => $user->id,
            'admission_number' => '260001',
            'first_name' => 'Student',
            'last_name' => 'One',
            'admission_date' => '2026-12-14',
        ]);

        $this->assertSame('260002', Student::nextAdmissionNumber('2026-12-14'));
    }

    public function test_migration_normalizes_existing_admission_numbers_and_matching_usernames(): void
    {
        $u1 = User::create([
            'name' => 'Old 2025',
            'username' => 'ADM20259911',
            'email' => 'u1@example.com',
            'password' => bcrypt('password'),
        ]);
        $u2 = User::create([
            'name' => 'Old 2026',
            'username' => 'ADM20264422',
            'email' => 'u2@example.com',
            'password' => bcrypt('password'),
        ]);
        $u3 = User::create([
            'name' => 'Already 6 Digit',
            'username' => '260001',
            'email' => 'u3@example.com',
            'password' => bcrypt('password'),
        ]);

        $s1 = Student::create([
            'user_id' => $u1->id,
            'admission_number' => 'ADM20259911',
            'first_name' => 'Old',
            'last_name' => '2025',
            'admission_date' => '2025-01-10',
        ]);
        $s2 = Student::create([
            'user_id' => $u2->id,
            'admission_number' => 'ADM20264422',
            'first_name' => 'Old',
            'last_name' => '2026',
            'admission_date' => '2026-01-15',
        ]);
        $s3 = Student::create([
            'user_id' => $u3->id,
            'admission_number' => '260001',
            'first_name' => 'Already',
            'last_name' => 'Six',
            'admission_date' => '2026-01-01',
        ]);

        $migration = require database_path('migrations/2026_12_14_110000_normalize_student_admission_numbers_to_6_digits.php');
        $migration->up();

        $this->assertSame('250001', $s1->fresh()->admission_number);
        $this->assertSame('250001', DB::table('users')->where('id', $u1->id)->value('username'));

        // 260001 is already taken by s3, so s2 gets 260002
        $this->assertSame('260002', $s2->fresh()->admission_number);
        $this->assertSame('260002', DB::table('users')->where('id', $u2->id)->value('username'));

        // s3 stays untouched
        $this->assertSame('260001', $s3->fresh()->admission_number);
    }
}
