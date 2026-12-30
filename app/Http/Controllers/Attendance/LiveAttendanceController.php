<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceAlert;
use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Models\AttendanceShift;
use App\Models\OtherStaffAttendance;
use App\Models\SchoolClass;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Services\Attendance\DeviceRoster;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LiveAttendanceController extends Controller
{
    public function __invoke(Request $request, DeviceRoster $roster)
    {
        $this->authorize('view_attendance');

        $filters = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'shift_id' => 'nullable|integer',
            'class_id' => 'nullable|integer',
            'type' => 'nullable|in:student,teacher,staff',
            'status' => 'nullable|string|max:20',
        ]);
        $date = $filters['date'] ?? today()->toDateString();
        $classes = SchoolClass::query()->active()->ordered()->get(['id', 'name', 'attendance_shift_id']);
        $shiftOf = $classes->pluck('attendance_shift_id', 'id');
        $names = $classes->pluck('name', 'id');
        $teacherShifts = Teacher::query()->pluck('attendance_shift_id', 'id');

        $rows = [
            'student' => StudentAttendance::query()->whereDate('date', $date)->get()->keyBy('student_id'),
            'teacher' => TeacherAttendance::query()->whereDate('date', $date)->get()->keyBy('teacher_id'),
            'staff' => OtherStaffAttendance::query()->whereDate('date', $date)->get()->keyBy('other_staff_id'),
        ];
        $punches = AttendancePunch::query()->with('device:id,name')->where('status', 'processed')
            ->whereBetween('punched_at', [$date.' 00:00:00', $date.' 23:59:59'])->orderBy('punched_at')->get()
            ->groupBy(fn ($punch) => $punch->person_type.':'.$punch->person_id);

        $people = $roster->people()->values()
            ->map(function ($person) use ($rows, $punches, $names, $shiftOf, $teacherShifts) {
                $row = $rows[$person['type']]->get($person['id']);
                $own = $punches->get($person['type'].':'.$person['id'], collect());

                return [
                    ...$person,
                    'class' => $names[$person['class_id']] ?? null,
                    'status' => $row?->status ?? 'waiting',
                    'in_time' => $row?->in_time?->format('h:i A'),
                    'out_time' => $row?->out_time?->format('h:i A'),
                    'machines' => $own->map(fn ($punch) => $punch->device->name)->unique()->values(),
                    'shift_id' => $person['type'] === 'teacher' ? ($teacherShifts[$person['id']] ?? null) : ($shiftOf[$person['class_id']] ?? null),
                    'last_punch' => $own->last()?->punched_at->format('H:i:s'),
                ];
            })
            ->when($filters['type'] ?? null, fn ($c, $type) => $c->where('type', $type))
            ->when($filters['class_id'] ?? null, fn ($c, $id) => $c->where('class_id', (int) $id))
            ->when($filters['shift_id'] ?? null, fn ($c, $id) => $c->filter(fn ($p) => (int) $p['shift_id'] === (int) $id));

        $stats = $people->countBy('status');

        return Inertia::render('Attendance/Live', [
            'people' => $people->when($filters['status'] ?? null, fn ($c, $status) => $c->where('status', $status))
                ->sortByDesc('last_punch')->values(),
            'stats' => $stats,
            'total' => $people->count(),
            'filters' => ['date' => $date] + $filters,
            'alerts' => AttendanceAlert::query()->open()->latest('id')->get(['id', 'message']),
            'shifts' => AttendanceShift::query()->orderBy('in_time')->get(['id', 'name']),
            'classes' => $classes->map->only(['id', 'name']),
            'devices' => AttendanceDevice::query()->active()->get()->map(fn ($device) => [
                'name' => $device->name, 'online' => $device->isOnline(),
            ]),
        ]);
    }
}
