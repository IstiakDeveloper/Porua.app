<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Models\DeviceSetting;
use App\Models\OtherStaff;
use App\Models\OtherStaffAttendance;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Marks absent only when that is certain: a working day, every machine has reported
 * since the cut-off, and at least one person punched that day.
 */
class AbsentMarker
{
    /** Days to look back, so a machine that was offline is caught up later. */
    private const LOOK_BACK_DAYS = 3;

    public function __construct(private readonly DeviceRoster $roster) {}

    public function run(): int
    {
        $settings = DeviceSetting::current();
        if (! $settings->auto_mark_absent) {
            return 0;
        }

        $marked = 0;
        for ($back = self::LOOK_BACK_DAYS; $back >= 0; $back--) {
            $marked += $this->markDate(today()->subDays($back)->toDateString(), $settings);
        }

        return $marked;
    }

    private function markDate(string $date, DeviceSetting $settings): int
    {
        if ($settings->isHoliday($date)
            || ! AttendancePunch::query()->where('status', 'processed')->whereBetween('punched_at', [$date.' 00:00:00', $date.' 23:59:59'])->exists()) {
            return 0;
        }

        $marked = 0;
        $default = $settings->auto_mark_absent_after ?: '10:00:00';
        $year = $this->roster->currentYear();

        if (! $settings->isWeekend($date) && $year
            && $date >= $year->start_date->toDateString() && $date <= $year->end_date->toDateString()) {
            $classes = SchoolClass::query()->with('attendanceShift')->whereDate('attendance_start_date', '<=', $date)->get();
            foreach ($classes as $class) {
                if (! $this->certain($date, $class->attendanceShift?->absent_after ?: $default)) {
                    continue;
                }
                $students = Student::query()->where('status', 'active')->where('academic_year_id', $year->id)
                    ->where('class_id', $class->id)->whereDate('admission_date', '<=', $date)
                    ->whereNotIn('id', StudentAttendance::query()->whereDate('date', $date)->select('student_id'))->get();
                foreach ($students as $student) {
                    $marked += $this->create(StudentAttendance::class, [
                        'student_id' => $student->id,
                        'class_id' => $student->class_id,
                        'section_id' => $student->section_id,
                        'academic_year_id' => $year->id,
                        'date' => $date,
                        'status' => 'absent',
                    ]);
                }
            }
        }

        $start = $settings->staff_attendance_start_date;
        if ($start && $date >= $start->toDateString()) {
            if (! $settings->isWeekend($date)) {
                $teachers = Teacher::query()->with('attendanceShift')->where('status', 'active')->whereDate('joining_date', '<=', $date)
                    ->whereNotIn('id', TeacherAttendance::query()->whereDate('date', $date)->select('teacher_id'))->get();
                foreach ($teachers as $teacher) {
                    if (! $this->certain($date, $settings->forTeacher($teacher, $date)?->auto_mark_absent_after ?: $default)) {
                        continue;
                    }
                    $marked += $this->create(TeacherAttendance::class, ['teacher_id' => $teacher->id, 'date' => $date, 'status' => 'absent']);
                }
            }
            $staff = OtherStaff::query()->where('status', 'active')->whereDate('created_at', '<=', $date)
                ->whereNotIn('id', OtherStaffAttendance::query()->whereDate('date', $date)->select('other_staff_id'))->get()
                ->reject(fn (OtherStaff $person) => $person->isWeekend($date));
            foreach ($staff as $person) {
                if ($this->certain($date, $settings->forStaff($person)->auto_mark_absent_after)) {
                    $marked += $this->create(OtherStaffAttendance::class, ['other_staff_id' => $person->id, 'employee_id' => $person->employee_id, 'date' => $date, 'status' => 'absent']);
                }
            }
        }

        return $marked;
    }

    private function certain(string $date, string $after): bool
    {
        $cutoff = Carbon::parse($date.' '.$after);
        if (now()->lt($cutoff)) {
            return false;
        }

        $devices = AttendanceDevice::query()->active()->get();

        // online_since: a machine that just came back may still be uploading.
        return $devices->isNotEmpty() && $devices->every(fn (AttendanceDevice $device) => $device->last_seen_at?->gte($cutoff)
            && $device->online_since?->lte(now()->subMinutes(10)));
    }

    private function create(string $class, array $values): int
    {
        try {
            $class::query()->create($values);

            return 1;
        } catch (UniqueConstraintViolationException) {
            return 0; // a punch arrived meanwhile
        }
    }
}
