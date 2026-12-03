<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ExamRoutineDateTest extends TestCase
{
    public function test_existing_routine_date_survives_display_edit_and_repeat_save(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        foreach ([
            '001_create_users_table', '2026_11_10_235500_add_username_to_users_table',
            '005_create_academic_years_table', '006_create_classes_table', '008_create_subjects_table',
            '009_create_class_subject_table', '021_create_exams_table', '022_create_exam_schedules_table',
            '023_create_class_exam_table', '037_create_activity_logs_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $user = User::factory()->create();
        $user->setRelation('roles', collect([new Role(['name' => 'Super Admin'])]));
        $this->actingAs($user)->withoutVite();
        $year = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $class = SchoolClass::create(['name' => 'Class 1', 'numeric_value' => 1]);
        $subject = Subject::create(['name' => 'Mathematics', 'code' => 'MATH']);
        $exam = Exam::create([
            'academic_year_id' => $year->id, 'name' => 'Annual', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
        ]);
        $exam->classes()->attach($class);
        $class->subjects()->attach($subject);
        $rows = [[
            'subject_id' => $subject->id, 'included' => true, 'exam_date' => '2026-12-10',
            'start_time' => '09:00', 'end_time' => '11:00', 'room_number' => '1',
        ]];
        DB::table('exam_schedules')->insert([
            'exam_id' => $exam->id, 'class_id' => $class->id, 'subject_id' => $subject->id,
            'exam_date' => '2026-12-01', 'start_time' => '09:00', 'end_time' => '11:00',
        ]);

        $readDate = function () use ($exam): string {
            return $this->get(route('exams.show', $exam))->assertOk()->viewData('page')['props']['exam']['schedules'][0]['exam_date'];
        };
        $this->assertSame('2026-12-01', $readDate());
        for ($save = 0; $save < 2; $save++) {
            $this->post(route('exams.schedules.bulk', $exam), ['class_id' => $class->id, 'rows' => $rows])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('2026-12-10', ExamSchedule::sole()->exam_date->toDateString());
            $rows[0]['exam_date'] = $readDate();
            $this->assertSame('2026-12-10', $rows[0]['exam_date']);
        }
    }
}
