<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSummary;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\SchoolClass;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AttendanceSummaryController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('view_attendance');

        $summaries = AttendanceSummary::with(['student' => fn ($q) => $q->withTrashed()->with('schoolClass:id,name')])
            // The summary has no class column; a student's class comes from that session's enrolment.
            ->when($request->class_id, fn ($q) => $q->whereHas('student.sessions', fn ($session) => $session
                ->where('class_id', $request->class_id)
                ->whereColumn('student_sessions.academic_year_id', 'attendance_summary.academic_year_id')))
            ->when($request->student_id, fn ($q) => $q->where('student_id', $request->student_id))
            ->when($request->academic_year_id, fn ($q) => $q->where('academic_year_id', $request->academic_year_id))
            ->when($request->month, fn ($q) => $q->where('month', $request->month))
            ->when($request->year, fn ($q) => $q->where('year', $request->year))
            ->orderByDesc('year')->orderByDesc('month')->orderByDesc('attendance_percentage')
            ->paginate(50)->withQueryString();

        return Inertia::render('Attendance/Summary/Index', [
            'summaries' => $summaries,
            'filters' => $request->only(['class_id', 'academic_year_id', 'month', 'year']),
            'classes' => SchoolClass::where('status', 'active')->get(['id', 'name']),
            'academicYears' => AcademicYear::orderByDesc('is_current')->orderByDesc('start_date')->get(['id', 'name', 'is_current']),
        ]);
    }

    public function generate(Request $request)
    {
        $this->authorize('mark_attendance');

        $validated = $request->validate([
            'class_id' => 'required|exists:classes,id',
            'academic_year_id' => 'required|exists:academic_years,id',
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2000',
        ]);

        DB::beginTransaction();
        try {
            $students = Student::whereHas('sessions', fn ($q) => $q
                ->where('class_id', $validated['class_id'])
                ->where('academic_year_id', $validated['academic_year_id']))
                ->get();

            foreach ($students as $student) {
                $attendances = $student->attendance()
                    ->whereMonth('date', $validated['month'])
                    ->whereYear('date', $validated['year'])
                    ->where('academic_year_id', $validated['academic_year_id'])
                    ->whereNotIn('status', ['weekend', 'holiday'])
                    ->get();

                $totalDays = $attendances->count();
                $presentDays = $attendances->where('status', 'present')->count();
                $absentDays = $attendances->where('status', 'absent')->count();
                $lateDays = $attendances->where('status', 'late')->count();
                $halfDays = $attendances->where('status', 'half_day')->count();

                $leaveDays = $attendances->where('status', 'leave')->count();

                AttendanceSummary::updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'month' => $validated['month'],
                        'year' => $validated['year'],
                    ],
                    [
                        'academic_year_id' => $validated['academic_year_id'],
                        'total_days' => $totalDays,
                        'present_days' => $presentDays,
                        'absent_days' => $absentDays,
                        'late_days' => $lateDays,
                        'leave_days' => $leaveDays,
                        'half_days' => $halfDays,
                        'attendance_percentage' => StudentAttendance::percentage($attendances),
                    ]
                );
            }

            DB::commit();

            logActivity('create', "Generated attendance summary", AttendanceSummary::class);

            return back()->with('success', 'Attendance summary generated successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to generate summary: ' . $e->getMessage());
        }
    }

    public function student(Student $student)
    {
        return redirect()->route('attendance-summary.index', ['student_id' => $student->id]);
    }

    public function class(Request $request)
    {
        return redirect()->route('attendance-summary.index', $request->only(['class_id', 'month', 'year']));
    }

    public function destroy(AttendanceSummary $attendanceSummary)
    {
        $this->authorize('mark_attendance');

        $attendanceSummary->delete();

        logActivity('delete', "Deleted attendance summary", AttendanceSummary::class, $attendanceSummary->id);

        return back()->with('success', 'Attendance summary deleted successfully');
    }
}
