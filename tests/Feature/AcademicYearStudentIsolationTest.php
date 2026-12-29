<?php

namespace Tests\Feature;

use App\Http\Controllers\Academic\AcademicYearController;
use App\Http\Controllers\Academic\ClassController;
use App\Http\Controllers\Attendance\StudentAttendanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Student\StudentController;
use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Response as InertiaResponse;
use Tests\TestCase;

final class AcademicYearStudentIsolationTest extends TestCase
{
    private AcademicYear $year2026;

    private AcademicYear $year2027;

    private SchoolClass $class1;

    private Section $sectionA;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        foreach ([
            '001_create_users_table',
            '005_create_academic_years_table',
            '006_create_classes_table',
            '007_create_sections_table',
            '008_create_subjects_table',
            '009_create_class_subject_table',
            '010_create_students_table',
            '013_create_student_promotions_table',
            '014_create_student_attendance_table',
            '016_create_teachers_table',
            '017_create_teacher_subjects_table',
            '018_create_teacher_attendance_table',
            '021_create_exams_table',
            '026_create_fee_types_table',
            '027_create_fee_structures_table',
            '027a_create_accounts_table',
            '028_create_fee_collections_table',
            '032_create_notices_table',
            '035_create_events_table',
            '036_create_settings_table',
            '037_create_activity_logs_table',
            '2026_11_10_235500_add_username_to_users_table',
            '2026_11_11_100000_create_student_sessions_and_promotion_rules',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->year2026 = AcademicYear::create([
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'active',
            'is_current' => false,
        ]);

        $this->year2027 = AcademicYear::create([
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'status' => 'active',
            'is_current' => true,
        ]);

        $this->class1 = SchoolClass::create([
            'name' => 'Class 1',
            'numeric_value' => 1,
            'order' => 1,
            'status' => 'active',
        ]);

        $this->sectionA = Section::create([
            'class_id' => $this->class1->id,
            'name' => 'A',
            'status' => 'active',
        ]);

        $admin = User::factory()->create();
        $admin->setRelation('roles', collect([new Role(['name' => 'Super Admin'])]));
        $this->actingAs($admin);
    }

    private function createStudent(string $name, AcademicYear $year, string $status = 'active'): Student
    {
        $user = User::factory()->create(['name' => $name]);
        $student = Student::create([
            'user_id' => $user->id,
            'admission_number' => 'ADM-'.$user->id,
            'first_name' => $name,
            'last_name' => 'Test',
            'date_of_birth' => '2015-01-01',
            'gender' => 'male',
            'present_address' => 'Dhaka',
            'permanent_address' => 'Dhaka',
            'academic_year_id' => $year->id,
            'class_id' => $this->class1->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => (string) $user->id,
            'admission_date' => $year->start_date,
            'status' => $status,
        ]);

        StudentSession::syncPlacement($student);

        return $student;
    }

    private function inertiaProps(InertiaResponse $response): array
    {
        $reflection = new \ReflectionProperty($response, 'props');
        $reflection->setAccessible(true);

        return $reflection->getValue($response);
    }

    public function test_dashboard_and_class_counts_only_include_active_students_in_current_academic_year(): void
    {
        $this->createStudent('Promoted2027', $this->year2027, 'active');
        $this->createStudent('Unpromoted2026', $this->year2026, 'active');
        $this->createStudent('Passed2026', $this->year2026, 'passed');

        $dashboardRequest = Request::create('/dashboard', 'GET');
        $dashboardRequest->setUserResolver(fn () => auth()->user());
        $dashboardProps = $this->inertiaProps(app(DashboardController::class)->index($dashboardRequest));

        $this->assertSame(1, $dashboardProps['kpis']['total_students']);

        $classProps = $this->inertiaProps(app(ClassController::class)->index());
        $this->assertSame(1, $classProps['classes']->first()->students_count);
    }

    public function test_attendance_get_students_excludes_unpromoted_students_from_previous_year(): void
    {
        $student2027 = $this->createStudent('Student2027', $this->year2027, 'active');
        $this->createStudent('Stale2026', $this->year2026, 'active');

        $request = Request::create('/student-attendance/students', 'GET', [
            'class_id' => $this->class1->id,
            'section_id' => $this->sectionA->id,
        ]);

        $response = app(StudentAttendanceController::class)->getStudents($request);
        $ids = collect($response->getData(true))->pluck('id')->all();

        $this->assertSame([$student2027->id], $ids);
    }

    public function test_student_index_status_counts_are_scoped_when_academic_year_filter_is_applied(): void
    {
        $this->createStudent('Student2027', $this->year2027, 'active');
        $this->createStudent('Unpromoted2026', $this->year2026, 'active');
        $this->createStudent('Passed2026', $this->year2026, 'passed');

        $request = Request::create('/students', 'GET', [
            'academic_year_id' => $this->year2027->id,
        ]);
        $request->setUserResolver(fn () => auth()->user());

        $props = $this->inertiaProps(app(StudentController::class)->index($request));

        $this->assertSame([
            'all' => 1,
            'active' => 1,
            'inactive' => 0,
        ], $props['statusCounts']);
    }

    public function test_set_current_warns_when_active_students_remain_in_other_academic_years(): void
    {
        $unpromoted = $this->createStudent('Unpromoted2026', $this->year2026, 'active');

        $response = app(AcademicYearController::class)->setCurrent($this->year2027);
        $flash = $response->getSession()->get('success');

        $this->assertStringContainsString('1 active student(s) are still in other academic year(s)', $flash);

        $unpromoted->update(['status' => 'passed']);

        $cleanResponse = app(AcademicYearController::class)->setCurrent($this->year2027);
        $this->assertSame('Academic year set as current', $cleanResponse->getSession()->get('success'));
    }

    public function test_student_index_defaults_to_current_year_and_all_sessions_returns_all(): void
    {
        $this->createStudent('Student2027', $this->year2027, 'active');
        $this->createStudent('Unpromoted2026', $this->year2026, 'active');

        $defaultRequest = Request::create('/students', 'GET');
        $defaultRequest->setUserResolver(fn () => auth()->user());
        $defaultProps = $this->inertiaProps(app(StudentController::class)->index($defaultRequest));

        $this->assertSame((string) $this->year2027->id, $defaultProps['filters']['academic_year_id']);
        $this->assertSame(1, $defaultProps['statusCounts']['all']);

        $allRequest = Request::create('/students', 'GET', ['academic_year_id' => 'all']);
        $allRequest->setUserResolver(fn () => auth()->user());
        $allProps = $this->inertiaProps(app(StudentController::class)->index($allRequest));

        $this->assertSame('all', $allProps['filters']['academic_year_id']);
        $this->assertSame(2, $allProps['statusCounts']['all']);
    }

    public function test_student_export_print_and_excel_group_by_class_and_section_with_settings(): void
    {
        Setting::set('institute_name', 'Demo Academy');
        Setting::set('school_address', 'Dhaka, Bangladesh');

        $class2 = SchoolClass::create([
            'name' => 'Class 2',
            'numeric_value' => 2,
            'order' => 2,
            'status' => 'active',
        ]);
        $sectionB = Section::create([
            'class_id' => $class2->id,
            'name' => 'B',
            'status' => 'active',
        ]);

        $s1 = $this->createStudent('Alice', $this->year2027, 'active');
        $s2 = $this->createStudent('Bob', $this->year2027, 'active');
        $s2->update(['class_id' => $class2->id, 'section_id' => $sectionB->id]);
        StudentSession::syncPlacement($s2->fresh());

        $printRequest = Request::create('/students/export/print', 'GET');
        $printRequest->setUserResolver(fn () => auth()->user());
        $printHtml = app(StudentController::class)->exportPrint($printRequest)->getContent();

        $this->assertStringContainsString('Demo Academy', $printHtml);
        $this->assertStringContainsString('Class: Class 1', $printHtml);
        $this->assertStringContainsString('Section: A', $printHtml);
        $this->assertStringContainsString('Class: Class 2', $printHtml);
        $this->assertStringContainsString('Section: B', $printHtml);
        $this->assertStringContainsString($s1->first_name, $printHtml);
        $this->assertStringContainsString($s2->first_name, $printHtml);

        $excelRequest = Request::create('/students/export/excel', 'GET');
        $excelRequest->setUserResolver(fn () => auth()->user());
        $excelResponse = app(StudentController::class)->exportExcel($excelRequest);

        ob_start();
        $excelResponse->sendContent();
        $csv = ob_get_clean();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Demo Academy', $csv);
        $this->assertStringContainsString('Class: Class 1 | Section: A', $csv);
        $this->assertStringContainsString('Class: Class 2 | Section: B', $csv);
        $this->assertStringContainsString('Alice Test', $csv);
        $this->assertStringContainsString('Bob Test', $csv);
    }
}
