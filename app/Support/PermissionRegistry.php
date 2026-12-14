<?php

namespace App\Support;

use App\Models\Permission;

class PermissionRegistry
{
    /**
     * Authoritative list of all system permissions grouped by module.
     *
     * @return array<int, array{slug: string, name: string, module: string, description: string}>
     */
    public static function all(): array
    {
        return [
            // User Management
            ['slug' => 'view_users', 'name' => 'View Users', 'module' => 'User Management', 'description' => 'View user accounts'],
            ['slug' => 'create_users', 'name' => 'Create Users', 'module' => 'User Management', 'description' => 'Create new user accounts'],
            ['slug' => 'edit_users', 'name' => 'Edit Users', 'module' => 'User Management', 'description' => 'Edit user accounts and toggle status'],
            ['slug' => 'delete_users', 'name' => 'Delete Users', 'module' => 'User Management', 'description' => 'Delete user accounts'],

            // Role & Permission Management
            ['slug' => 'view_roles', 'name' => 'View Roles', 'module' => 'Role & Permission', 'description' => 'View roles and assigned permissions'],
            ['slug' => 'create_roles', 'name' => 'Create Roles', 'module' => 'Role & Permission', 'description' => 'Create new roles'],
            ['slug' => 'edit_roles', 'name' => 'Edit Roles', 'module' => 'Role & Permission', 'description' => 'Edit roles and assign permissions'],
            ['slug' => 'delete_roles', 'name' => 'Delete Roles', 'module' => 'Role & Permission', 'description' => 'Delete roles'],
            ['slug' => 'manage_permissions', 'name' => 'Manage Permissions', 'module' => 'Role & Permission', 'description' => 'Create, edit, delete, and sync system permissions'],

            // Student Management
            ['slug' => 'view_students', 'name' => 'View Students', 'module' => 'Student Management', 'description' => 'View student profiles, documents, and parents'],
            ['slug' => 'create_students', 'name' => 'Create Students', 'module' => 'Student Management', 'description' => 'Admit/create students and parent links'],
            ['slug' => 'edit_students', 'name' => 'Edit Students', 'module' => 'Student Management', 'description' => 'Edit student profiles, documents, and parent links'],
            ['slug' => 'delete_students', 'name' => 'Delete Students', 'module' => 'Student Management', 'description' => 'Delete students, documents, and parent links'],
            ['slug' => 'promote_students', 'name' => 'Promote Students', 'module' => 'Student Management', 'description' => 'Promote students to next class/session'],

            // Teacher Management
            ['slug' => 'view_teachers', 'name' => 'View Teachers', 'module' => 'Teacher Management', 'description' => 'View teachers and subject assignments'],
            ['slug' => 'create_teachers', 'name' => 'Create Teachers', 'module' => 'Teacher Management', 'description' => 'Create teachers and assign subjects'],
            ['slug' => 'edit_teachers', 'name' => 'Edit Teachers', 'module' => 'Teacher Management', 'description' => 'Edit teacher profiles'],
            ['slug' => 'delete_teachers', 'name' => 'Delete Teachers', 'module' => 'Teacher Management', 'description' => 'Delete teachers and subject assignments'],

            // Staff Management
            ['slug' => 'view_staff', 'name' => 'View Staff', 'module' => 'Staff Management', 'description' => 'View staff members'],
            ['slug' => 'create_staff', 'name' => 'Create Staff', 'module' => 'Staff Management', 'description' => 'Create staff members'],
            ['slug' => 'edit_staff', 'name' => 'Edit Staff', 'module' => 'Staff Management', 'description' => 'Edit staff members'],
            ['slug' => 'delete_staff', 'name' => 'Delete Staff', 'module' => 'Staff Management', 'description' => 'Delete staff members'],
            ['slug' => 'view_other_staff', 'name' => 'View Other Staff', 'module' => 'Staff Management', 'description' => 'View non-teaching/other staff and attendance'],
            ['slug' => 'manage_other_staff', 'name' => 'Manage Other Staff', 'module' => 'Staff Management', 'description' => 'Create, edit, and delete other staff'],
            ['slug' => 'mark_staff_attendance', 'name' => 'Mark Staff Attendance', 'module' => 'Staff Management', 'description' => 'Mark and manage other staff attendance'],

            // Academic
            ['slug' => 'view_classes', 'name' => 'View Classes', 'module' => 'Academic', 'description' => 'View academic years, classes, and sections'],
            ['slug' => 'create_classes', 'name' => 'Create Classes', 'module' => 'Academic', 'description' => 'Create academic years, classes, and sections'],
            ['slug' => 'edit_classes', 'name' => 'Edit Classes', 'module' => 'Academic', 'description' => 'Edit academic years, classes, and sections'],
            ['slug' => 'delete_classes', 'name' => 'Delete Classes', 'module' => 'Academic', 'description' => 'Delete academic years, classes, and sections'],
            ['slug' => 'view_subjects', 'name' => 'View Subjects', 'module' => 'Academic', 'description' => 'View subjects'],
            ['slug' => 'create_subjects', 'name' => 'Create Subjects', 'module' => 'Academic', 'description' => 'Create subjects'],
            ['slug' => 'edit_subjects', 'name' => 'Edit Subjects', 'module' => 'Academic', 'description' => 'Edit subjects'],
            ['slug' => 'delete_subjects', 'name' => 'Delete Subjects', 'module' => 'Academic', 'description' => 'Delete subjects'],

            // Coaching Management
            ['slug' => 'view_courses', 'name' => 'View Courses', 'module' => 'Coaching', 'description' => 'View coaching courses'],
            ['slug' => 'create_courses', 'name' => 'Create Courses', 'module' => 'Coaching', 'description' => 'Create coaching courses'],
            ['slug' => 'edit_courses', 'name' => 'Edit Courses', 'module' => 'Coaching', 'description' => 'Edit coaching courses'],
            ['slug' => 'delete_courses', 'name' => 'Delete Courses', 'module' => 'Coaching', 'description' => 'Delete coaching courses'],
            ['slug' => 'view_batches', 'name' => 'View Batches', 'module' => 'Coaching', 'description' => 'View coaching batches'],
            ['slug' => 'create_batches', 'name' => 'Create Batches', 'module' => 'Coaching', 'description' => 'Create coaching batches'],
            ['slug' => 'edit_batches', 'name' => 'Edit Batches', 'module' => 'Coaching', 'description' => 'Edit coaching batches'],
            ['slug' => 'delete_batches', 'name' => 'Delete Batches', 'module' => 'Coaching', 'description' => 'Delete coaching batches'],
            ['slug' => 'view_enrollments', 'name' => 'View Enrollments', 'module' => 'Coaching', 'description' => 'View batch enrollments'],
            ['slug' => 'create_enrollments', 'name' => 'Create Enrollments', 'module' => 'Coaching', 'description' => 'Enroll students into batches'],
            ['slug' => 'edit_enrollments', 'name' => 'Edit Enrollments', 'module' => 'Coaching', 'description' => 'Edit batch enrollments'],
            ['slug' => 'delete_enrollments', 'name' => 'Delete Enrollments', 'module' => 'Coaching', 'description' => 'Remove batch enrollments'],
            ['slug' => 'view_coaching_routine', 'name' => 'View Coaching Routine', 'module' => 'Coaching', 'description' => 'View and manage coaching class routines'],
            ['slug' => 'view_batch_attendance', 'name' => 'View Batch Attendance', 'module' => 'Coaching', 'description' => 'View coaching batch attendance'],
            ['slug' => 'mark_batch_attendance', 'name' => 'Mark Batch Attendance', 'module' => 'Coaching', 'description' => 'Mark coaching batch attendance'],
            ['slug' => 'view_model_tests', 'name' => 'View Model Tests', 'module' => 'Coaching', 'description' => 'View coaching model tests'],
            ['slug' => 'manage_model_tests', 'name' => 'Manage Model Tests', 'module' => 'Coaching', 'description' => 'Create, edit, and grade model tests'],
            ['slug' => 'view_teacher_payouts', 'name' => 'View Teacher Payouts', 'module' => 'Coaching', 'description' => 'View coaching teacher payouts'],
            ['slug' => 'manage_teacher_payouts', 'name' => 'Manage Teacher Payouts', 'module' => 'Coaching', 'description' => 'Create and process coaching teacher payouts'],

            // Attendance
            ['slug' => 'view_attendance', 'name' => 'View Attendance', 'module' => 'Attendance', 'description' => 'View student and teacher attendance'],
            ['slug' => 'mark_attendance', 'name' => 'Mark Attendance', 'module' => 'Attendance', 'description' => 'Mark student and teacher attendance'],
            ['slug' => 'edit_attendance', 'name' => 'Edit Attendance', 'module' => 'Attendance', 'description' => 'Edit attendance records'],

            // Examination
            ['slug' => 'manage_exams', 'name' => 'Manage Exams', 'module' => 'Examination', 'description' => 'Full exam, schedule, hall, seat plan, and mark management'],
            ['slug' => 'view_results', 'name' => 'View Results', 'module' => 'Examination', 'description' => 'View exam results'],
            ['slug' => 'view_exams', 'name' => 'View Exams', 'module' => 'Examination', 'description' => 'View exams and schedules'],
            ['slug' => 'create_exams', 'name' => 'Create Exams', 'module' => 'Examination', 'description' => 'Create exams'],
            ['slug' => 'edit_exams', 'name' => 'Edit Exams', 'module' => 'Examination', 'description' => 'Edit exams'],
            ['slug' => 'delete_exams', 'name' => 'Delete Exams', 'module' => 'Examination', 'description' => 'Delete exams'],
            ['slug' => 'view_marks', 'name' => 'View Marks', 'module' => 'Examination', 'description' => 'View exam marks'],
            ['slug' => 'enter_marks', 'name' => 'Enter Marks', 'module' => 'Examination', 'description' => 'Enter exam marks'],
            ['slug' => 'edit_marks', 'name' => 'Edit Marks', 'module' => 'Examination', 'description' => 'Edit exam marks'],
            ['slug' => 'publish_results', 'name' => 'Publish Results', 'module' => 'Examination', 'description' => 'Publish exam results'],

            // Fee Management
            ['slug' => 'manage_fees', 'name' => 'Manage Fees', 'module' => 'Fee Management', 'description' => 'Manage fee structures, types, and waivers'],
            ['slug' => 'collect_fees', 'name' => 'Collect Fees', 'module' => 'Fee Management', 'description' => 'Collect student and coaching fees'],
            ['slug' => 'view_fees', 'name' => 'View Fees', 'module' => 'Fee Management', 'description' => 'View fee records and invoices'],
            ['slug' => 'create_fee_types', 'name' => 'Create Fee Types', 'module' => 'Fee Management', 'description' => 'Create fee types'],
            ['slug' => 'manage_fee_waivers', 'name' => 'Manage Fee Waivers', 'module' => 'Fee Management', 'description' => 'Create and manage fee waivers'],
            ['slug' => 'view_fee_overdues', 'name' => 'View Fee Overdues', 'module' => 'Fee Management', 'description' => 'View overdue fee reports and reminders'],

            // Salary & Payroll
            ['slug' => 'view_salary', 'name' => 'View Salary', 'module' => 'Salary & Payroll', 'description' => 'View salary records and payment history'],
            ['slug' => 'manage_salary', 'name' => 'Manage Salary', 'module' => 'Salary & Payroll', 'description' => 'Generate, pay, and update staff/teacher salaries'],
            ['slug' => 'manage_provident_fund', 'name' => 'Manage Provident Fund', 'module' => 'Salary & Payroll', 'description' => 'Manage provident fund deposits and withdrawals'],

            // Leave Management
            ['slug' => 'view_leaves', 'name' => 'View Leaves', 'module' => 'Leave Management', 'description' => 'View leave applications'],
            ['slug' => 'apply_leaves', 'name' => 'Apply Leaves', 'module' => 'Leave Management', 'description' => 'Apply for leave'],
            ['slug' => 'approve_leaves', 'name' => 'Approve Leaves', 'module' => 'Leave Management', 'description' => 'Approve or reject leave applications'],
            ['slug' => 'manage_leave_types', 'name' => 'Manage Leave Types', 'module' => 'Leave Management', 'description' => 'Create, edit, and delete leave types'],
            ['slug' => 'view_leave_reports', 'name' => 'View Leave Reports', 'module' => 'Leave Management', 'description' => 'View leave reports'],

            // Library
            ['slug' => 'manage_library', 'name' => 'Manage Library', 'module' => 'Library', 'description' => 'Full library book and issue management'],
            ['slug' => 'view_books', 'name' => 'View Books', 'module' => 'Library', 'description' => 'View library books'],
            ['slug' => 'create_books', 'name' => 'Create Books', 'module' => 'Library', 'description' => 'Add library books'],
            ['slug' => 'issue_books', 'name' => 'Issue Books', 'module' => 'Library', 'description' => 'Issue books to members'],
            ['slug' => 'return_books', 'name' => 'Return Books', 'module' => 'Library', 'description' => 'Process returned books'],

            // Communication
            ['slug' => 'manage_notices', 'name' => 'Manage Notices', 'module' => 'Communication', 'description' => 'Create, edit, delete notices and events'],
            ['slug' => 'view_notices', 'name' => 'View Notices', 'module' => 'Communication', 'description' => 'View notices and events'],
            ['slug' => 'create_notices', 'name' => 'Create Notices', 'module' => 'Communication', 'description' => 'Create notices'],
            ['slug' => 'send_messages', 'name' => 'Send Messages', 'module' => 'Communication', 'description' => 'Send and view internal messages'],

            // Accounting
            ['slug' => 'manage_accounting', 'name' => 'Manage Accounting', 'module' => 'Accounting', 'description' => 'Manage accounts, transactions, funds, assets, investors, loans, and accounting reports'],

            // Reports
            ['slug' => 'view_reports', 'name' => 'View Reports', 'module' => 'Reports', 'description' => 'View system reports'],
            ['slug' => 'export_reports', 'name' => 'Export Reports', 'module' => 'Reports', 'description' => 'Export system reports'],

            // Settings & Logs
            ['slug' => 'manage_settings', 'name' => 'Manage Settings', 'module' => 'Settings', 'description' => 'Manage institute settings and onboarding'],
            ['slug' => 'manage_device_settings', 'name' => 'Manage Device Settings', 'module' => 'Settings', 'description' => 'Manage ZKTeco/biometric device settings'],
            ['slug' => 'view_activity_logs', 'name' => 'View Activity Logs', 'module' => 'Settings', 'description' => 'View system activity logs'],
            ['slug' => 'delete_activity_logs', 'name' => 'Delete Activity Logs', 'module' => 'Settings', 'description' => 'Delete/clear system activity logs'],
        ];
    }

    /**
     * Sync all permissions into the database idempotently.
     *
     * @return int Total permissions synced
     */
    public static function sync(): int
    {
        $definitions = self::all();

        foreach ($definitions as $item) {
            $slug = $item['slug'];

            $existing = Permission::where('slug', $slug)
                ->orWhere('name', $slug)
                ->orWhere('name', $item['name'])
                ->first();

            if ($existing) {
                $existing->update([
                    'slug' => $slug,
                    'module' => $item['module'],
                    'description' => $existing->description ?: $item['description'],
                ]);
            } else {
                Permission::create([
                    'slug' => $slug,
                    'name' => $slug,
                    'module' => $item['module'],
                    'description' => $item['description'],
                ]);
            }
        }

        return count($definitions);
    }
}
