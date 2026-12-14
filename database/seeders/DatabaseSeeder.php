<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed all authoritative system permissions
        PermissionRegistry::sync();

        // Create Roles
        $superAdmin = Role::updateOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $adminRole = Role::updateOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $principal = Role::updateOrCreate(['slug' => 'principal'], ['name' => 'Principal']);
        $teacher = Role::updateOrCreate(['slug' => 'teacher'], ['name' => 'Teacher']);
        $accountant = Role::updateOrCreate(['slug' => 'accountant'], ['name' => 'Accountant']);
        $librarian = Role::updateOrCreate(['slug' => 'librarian'], ['name' => 'Librarian']);
        $studentRole = Role::updateOrCreate(['slug' => 'student'], ['name' => 'Student']);
        $parentRole = Role::updateOrCreate(['slug' => 'parent'], ['name' => 'Parent']);

        // Assign all permissions to Super Admin
        $superAdmin->permissions()->sync(Permission::query()->pluck('id')->toArray());

        // Assign permissions to Admin (full school operations; Super Admin can customize anytime)
        $adminPermissionIds = Permission::whereNotIn('slug', ['delete_users', 'manage_permissions'])
            ->pluck('id');
        $adminRole->permissions()->sync($adminPermissionIds->toArray());

        // Assign permissions to Principal (almost all except user/permission management)
        $principalPermissions = Permission::whereNotIn('slug', ['delete_users', 'manage_settings', 'manage_permissions'])
            ->pluck('id');
        $principal->permissions()->sync($principalPermissions->toArray());

        // Assign permissions to Teacher
        $teacherPermissions = Permission::whereIn('slug', [
            'view_students', 'view_classes', 'view_attendance', 'mark_attendance',
            'view_batches', 'view_coaching_routine', 'view_batch_attendance', 'mark_batch_attendance',
            'view_model_tests', 'manage_model_tests',
            'manage_exams', 'view_results', 'view_marks', 'enter_marks', 'edit_marks',
            'manage_notices', 'view_notices', 'send_messages', 'view_leaves', 'apply_leaves',
        ])->pluck('id');
        $teacher->permissions()->sync($teacherPermissions->toArray());

        // Assign permissions to Student
        $studentPermissions = Permission::whereIn('slug', [
            'view_attendance', 'view_results', 'view_fees', 'view_books', 'view_notices', 'send_messages',
        ])->pluck('id');
        $studentRole->permissions()->sync($studentPermissions->toArray());

        // Assign permissions to Parent
        $parentPermissions = Permission::whereIn('slug', [
            'view_attendance', 'view_results', 'view_fees', 'view_notices', 'send_messages',
        ])->pluck('id');
        $parentRole->permissions()->sync($parentPermissions->toArray());

        // Assign permissions to Accountant
        $accountantPermissions = Permission::whereIn('slug', [
            'view_students', 'manage_fees', 'collect_fees', 'view_fees', 'view_fee_overdues',
            'manage_accounting', 'view_salary', 'manage_salary', 'manage_provident_fund',
            'view_teacher_payouts', 'manage_teacher_payouts',
        ])->pluck('id');
        $accountant->permissions()->sync($accountantPermissions->toArray());

        // Assign permissions to Librarian
        $librarianPermissions = Permission::whereIn('slug', [
            'manage_library', 'view_books', 'create_books', 'issue_books', 'return_books',
        ])->pluck('id');
        $librarian->permissions()->sync($librarianPermissions->toArray());

        $this->call(LeaveManagementSeeder::class);

        $this->command->info('System roles and permissions seeded successfully! Run Setup Wizard to initialize institute and super admin.');
    }
}
