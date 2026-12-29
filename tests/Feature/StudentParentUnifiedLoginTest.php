<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentParentUnifiedLoginTest extends TestCase
{
    protected Role $studentRole;

    protected Role $parentRole;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('status')->default('active');
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('role_id');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permission_id');
            $table->foreignId('role_id');
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('parent_id')->nullable();
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('class_id')->nullable();
            $table->foreignId('section_id')->nullable();
            $table->string('admission_number')->unique();
            $table->string('student_id')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('father_phone')->nullable();
            $table->string('mother_phone')->nullable();
            $table->string('guardian_phone')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('student_parents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->string('relation')->nullable();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('father_name')->nullable();
            $table->string('father_phone')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('mother_phone')->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('student_parent_pivot', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('parent_id');
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('action');
            $table->text('description')->nullable();
            $table->string('model_type')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        $this->studentRole = Role::create(['name' => 'Student', 'slug' => 'student']);
        $this->parentRole = Role::create(['name' => 'Parent', 'slug' => 'parent']);
    }

    public function test_student_can_login_with_admission_number_or_parent_phone_and_default_password_1234(): void
    {
        $studentUser = User::create([
            'name' => 'Test Student',
            'username' => '260001',
            'email' => 'student_260001@porua.app',
            'password' => Hash::make('1234'),
            'status' => 'active',
        ]);
        $studentUser->roles()->attach($this->studentRole->id);

        $parent = StudentParent::create([
            'user_id' => null,
            'name' => 'Father Name',
            'phone' => '01799887766',
            'status' => 'active',
        ]);

        $student = Student::create([
            'user_id' => $studentUser->id,
            'parent_id' => $parent->id,
            'admission_number' => '260001',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'father_phone' => '01711223344',
            'mother_phone' => '01811223344',
            'guardian_phone' => '01911223344',
            'status' => 'active',
        ]);
        $parent->students()->attach($student->id);

        // Login with admission_number
        $this->post('/login', ['login' => '260001', 'password' => '1234'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($studentUser);
        $this->post('/logout');

        // Login with father_phone
        $this->post('/login', ['login' => '01711223344', 'password' => '1234'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($studentUser);
        $this->post('/logout');

        // Login with mother_phone
        $this->post('/login', ['login' => '01811223344', 'password' => '1234'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($studentUser);
        $this->post('/logout');

        // Login with linked StudentParent phone
        $this->post('/login', ['login' => '01799887766', 'password' => '1234'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($studentUser);
    }

    public function test_siblings_sharing_parent_phone_resolve_correct_student_by_password(): void
    {
        $user1 = User::create([
            'name' => 'Sibling One',
            'username' => '260010',
            'email' => 's1@porua.app',
            'password' => Hash::make('1234'),
            'status' => 'active',
        ]);
        $user1->roles()->attach($this->studentRole->id);
        Student::create([
            'user_id' => $user1->id,
            'admission_number' => '260010',
            'first_name' => 'Sibling',
            'last_name' => 'One',
            'father_phone' => '01700000001',
            'status' => 'active',
        ]);

        $user2 = User::create([
            'name' => 'Sibling Two',
            'username' => '260011',
            'email' => 's2@porua.app',
            'password' => Hash::make('5678'),
            'status' => 'active',
        ]);
        $user2->roles()->attach($this->studentRole->id);
        Student::create([
            'user_id' => $user2->id,
            'admission_number' => '260011',
            'first_name' => 'Sibling',
            'last_name' => 'Two',
            'father_phone' => '01700000001',
            'status' => 'active',
        ]);

        $this->post('/login', ['login' => '01700000001', 'password' => '5678'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($user2);
    }

    public function test_consolidation_migration_resets_student_passwords_to_1234_and_removes_parent_users(): void
    {
        $studentUser = User::create([
            'name' => 'Old Student',
            'username' => null,
            'email' => 'old_student@porua.app',
            'password' => Hash::make('12345678'),
            'status' => 'active',
        ]);
        $studentUser->roles()->attach($this->studentRole->id);
        Student::create([
            'user_id' => $studentUser->id,
            'admission_number' => '250001',
            'first_name' => 'Old',
            'last_name' => 'Student',
            'status' => 'active',
        ]);

        $parentUser = User::create([
            'name' => 'Old Parent',
            'username' => '01755555555',
            'email' => 'old_parent@porua.app',
            'phone' => '01755555555',
            'password' => Hash::make('secret'),
            'status' => 'active',
        ]);
        $parentUser->roles()->attach($this->parentRole->id);
        $parent = StudentParent::create([
            'user_id' => $parentUser->id,
            'name' => 'Old Parent',
            'phone' => '01755555555',
            'status' => 'active',
        ]);

        $migration = require database_path('migrations/2026_12_29_120000_consolidate_student_parent_users.php');
        $migration->up();

        $studentUser->refresh();
        $parent->refresh();

        $this->assertTrue(Hash::check('1234', $studentUser->password));
        $this->assertNull($parent->user_id);
        $this->assertNull(User::find($parentUser->id));
        $this->assertSame(0, DB::table('role_user')->where('role_id', $this->parentRole->id)->count());

        // Old student can now log in with admission_number + 1234
        $this->post('/login', ['login' => '250001', 'password' => '1234'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($studentUser);
    }
}
