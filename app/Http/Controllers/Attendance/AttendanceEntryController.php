<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\OtherStaffAttendance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Services\Attendance\DeviceRoster;
use App\Services\Attendance\PunchRecorder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Corrects one person's attendance for one day. */
class AttendanceEntryController extends Controller
{
    public const MODELS = [
        'student' => [StudentAttendance::class, 'student_id'],
        'teacher' => [TeacherAttendance::class, 'teacher_id'],
        'staff' => [OtherStaffAttendance::class, 'other_staff_id'],
    ];

    private const NO_TIMES = ['absent', 'leave', 'holiday', 'weekend'];

    public function update(Request $request, DeviceRoster $roster)
    {
        [$type, $person, $date] = $this->target($request, $roster);
        $statuses = ['present', 'late', 'half_day', 'absent', 'leave', 'holiday', ...($type === 'student' ? [] : ['early_leave'])];
        $data = $request->validate([
            'status' => ['required', Rule::in($statuses)],
            'in_time' => 'nullable|date_format:H:i',
            'out_time' => 'nullable|date_format:H:i|after:in_time',
            'reason' => 'nullable|string|max:500',
        ]);

        [$class, $key] = self::MODELS[$type];
        $row = $class::query()->firstOrNew([$key => $person->getKey(), 'date' => $date]);
        if ($blocked = $this->onApprovedLeave($row)) {
            return $blocked;
        }

        $time = fn (?string $value) => $value && ! in_array($data['status'], self::NO_TIMES, true) ? Carbon::parse($date.' '.$value) : null;
        $row->fill([
            'status' => $data['status'],
            'in_time' => $time($data['in_time'] ?? null),
            'out_time' => $time($data['out_time'] ?? null),
            'marked_by' => $request->user()->id,
            $type === 'staff' ? 'notes' : 'reason' => $data['reason'] ?? null,
        ]);
        if (! $row->exists && $person instanceof Student) {
            $row->fill(['class_id' => $person->class_id, 'section_id' => $person->section_id, 'academic_year_id' => $person->academic_year_id]);
        }
        if ($type === 'staff') {
            $row->employee_id = $person->employee_id;
        }
        $row->save();
        logActivity('update', "Set attendance of {$roster->name($type, $person)} on {$date} to {$data['status']}", $class, $row->id);

        return back()->with('success', 'Attendance saved.');
    }

    /** Drops the manual entry and works the day out again from the machine's punches. */
    public function reset(Request $request, DeviceRoster $roster, PunchRecorder $punches)
    {
        [$type, $person, $date] = $this->target($request, $roster);
        [$class, $key] = self::MODELS[$type];
        $row = $class::query()->where($key, $person->getKey())->whereDate('date', $date)->first();
        if ($row && ($blocked = $this->onApprovedLeave($row))) {
            return $blocked;
        }
        $row?->delete();
        $punches->rebuildDay($type, $person, $date);
        logActivity('delete', "Reset attendance of {$roster->name($type, $person)} on {$date}", $class, $row?->id);

        return back()->with('success', 'Attendance now follows the machine.');
    }

    /** @return array{0: string, 1: Model, 2: string} */
    private function target(Request $request, DeviceRoster $roster): array
    {
        $hidden = $request->type === 'student' ? StudentAttendance::hiddenBefore() : null;
        $data = $request->validate([
            'type' => 'required|in:student,teacher,staff',
            'person_id' => 'required|integer',
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($hidden ? ['after_or_equal:'.$hidden] : [])],
        ]);
        abort_unless($request->user()->hasAnyPermission([$data['type'] === 'staff' ? 'mark_staff_attendance' : 'mark_attendance']), 403);

        $person = $roster->find($data['type'], (int) $data['person_id']);
        abort_unless($person !== null, 404);
        abort_if($person instanceof Teacher && $person->user_id === $request->user()->id, 403, 'You cannot change your own attendance.');

        return [$data['type'], $person, $data['date']];
    }

    private function onApprovedLeave(Model $row)
    {
        return $row instanceof TeacherAttendance && $row->leave_application_id
            ? back()->with('error', 'This day is an approved leave. Change the leave application instead.')
            : null;
    }
}
