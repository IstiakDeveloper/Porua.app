<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Account;
use App\Models\Event;
use App\Models\Exam;
use App\Models\FeeCollection;
use App\Models\Notice;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    /**
     * Display the executive dashboard.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Redirect to role-specific dashboard if user is not admin / management
        if ($user->hasRole('Student')) {
            return redirect()->route('student.dashboard');
        } elseif ($user->hasRole('Teacher')) {
            return redirect()->route('teacher.dashboard');
        } elseif ($user->hasRole('Parent')) {
            return redirect()->route('parent.dashboard');
        }

        // 1. Current Academic / Financial Year
        $academicYear = AcademicYear::where('is_current', true)->first() ?: AcademicYear::latest('start_date')->first();
        $academicYearId = $academicYear?->id;
        $academicYearName = $academicYear?->name;

        // 2. Core Counts (scoped to current academic year via student_sessions when available)
        $totalStudents = Student::where('status', 'active')
            ->when($academicYearId, fn ($q) => $q->whereHas('sessions', fn ($sq) => $sq->where('academic_year_id', $academicYearId)))
            ->count();
        $totalTeachers = Teacher::where('status', 'active')->count();
        $totalClasses = SchoolClass::where('status', 'active')->count();
        $liquidBalance = (float) Account::where('status', 'active')->sum('current_balance');

        // 3. Accurate Financial Metrics for Active Session (computed in SQL, not PHP loops)
        $now = now();
        $todayStr = $now->toDateString();
        $monthStart = $now->copy()->startOfMonth()->toDateString();
        $monthEnd = $now->copy()->endOfMonth()->toDateString();
        $isSqlite = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite';
        $monthExpr = $isSqlite
            ? "CAST(strftime('%m', payment_date) AS INTEGER)"
            : 'MONTH(payment_date)';

        $feesBaseQuery = FeeCollection::query()
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->where('status', '!=', 'cancelled')
            ->when($academicYear, function ($q) use ($academicYearId, $academicYearName) {
                $q->where(function ($sq) use ($academicYearId, $academicYearName) {
                    if ($academicYearId) {
                        $sq->where('academic_year_id', $academicYearId);
                    }
                    if (is_numeric($academicYearName)) {
                        $sq->orWhere(function ($yq) use ($academicYearName) {
                            $yq->whereNull('academic_year_id')->where('year', (int) $academicYearName);
                        });
                    }
                });
            });

        $feeTotals = (clone $feesBaseQuery)
            ->selectRaw('
                COALESCE(SUM(amount + late_fee), 0) as total_gross,
                COALESCE(SUM(discount), 0) as total_discount,
                COALESCE(SUM(paid_amount), 0) as total_paid,
                COALESCE(SUM(CASE WHEN (amount + late_fee - discount - paid_amount) > 0 THEN (amount + late_fee - discount - paid_amount) ELSE 0 END), 0) as total_due,
                COALESCE(SUM(CASE WHEN DATE(payment_date) = ? THEN paid_amount ELSE 0 END), 0) as today_collection,
                COALESCE(SUM(CASE WHEN DATE(payment_date) >= ? AND DATE(payment_date) <= ? THEN paid_amount ELSE 0 END), 0) as this_month_collection
            ', [$todayStr, $monthStart, $monthEnd])
            ->first();

        $totalGross = round((float) ($feeTotals->total_gross ?? 0));
        $totalDiscount = round((float) ($feeTotals->total_discount ?? 0));
        $totalNet = max($totalGross - $totalDiscount, 0);
        $totalPaid = round((float) ($feeTotals->total_paid ?? 0));
        $totalDue = round((float) ($feeTotals->total_due ?? 0));
        $todayCollection = (float) ($feeTotals->today_collection ?? 0);
        $thisMonthCollection = (float) ($feeTotals->this_month_collection ?? 0);
        $collectionRate = $totalNet > 0 ? round(($totalPaid / $totalNet) * 100, 1) : 0;
        $discountRate = $totalGross > 0 ? round(($totalDiscount / $totalGross) * 100, 1) : 0;
        $dueRate = $totalNet > 0 ? round(($totalDue / $totalNet) * 100, 1) : 0;

        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
            7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
        ];

        $monthlyTrends = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyTrends[$m] = [
                'month' => $m,
                'name' => $monthNames[$m],
                'gross' => 0.0,
                'discount' => 0.0,
                'billed' => 0.0,
                'paid' => 0.0,
                'due' => 0.0,
            ];
        }

        $monthlyRows = (clone $feesBaseQuery)
            ->selectRaw("
                COALESCE(month, {$monthExpr}) as m,
                COALESCE(SUM(amount + late_fee), 0) as gross,
                COALESCE(SUM(discount), 0) as discount,
                COALESCE(SUM(paid_amount), 0) as paid,
                COALESCE(SUM(CASE WHEN (amount + late_fee - discount - paid_amount) > 0 THEN (amount + late_fee - discount - paid_amount) ELSE 0 END), 0) as due
            ")
            ->groupByRaw("COALESCE(month, {$monthExpr})")
            ->get();

        foreach ($monthlyRows as $row) {
            $m = (int) $row->m;
            if ($m >= 1 && $m <= 12 && isset($monthlyTrends[$m])) {
                $gross = round((float) $row->gross);
                $discount = round((float) $row->discount);
                $billed = max($gross - $discount, 0);
                $paid = round((float) $row->paid);
                $monthlyTrends[$m]['gross'] = $gross;
                $monthlyTrends[$m]['discount'] = $discount;
                $monthlyTrends[$m]['billed'] = $billed;
                $monthlyTrends[$m]['paid'] = $paid;
                $monthlyTrends[$m]['due'] = round((float) $row->due);
            }
        }

        // 4. Attendance Statistics (Smart Fallback if Today is not recorded yet — single GROUP BY query)
        $isToday = true;
        $attendanceDate = $todayStr;
        $studentCounts = StudentAttendance::where('date', $todayStr)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        if ($studentCounts->isEmpty()) {
            $latestDate = StudentAttendance::max('date');
            if ($latestDate) {
                $attendanceDate = $latestDate;
                $isToday = false;
                $studentCounts = StudentAttendance::where('date', $attendanceDate)
                    ->selectRaw('status, COUNT(*) as cnt')
                    ->groupBy('status')
                    ->pluck('cnt', 'status');
            }
        }

        $studentPresent = (int) ($studentCounts['present'] ?? 0);
        $studentAbsent = (int) ($studentCounts['absent'] ?? 0);
        $studentLate = (int) ($studentCounts['late'] ?? 0);
        $studentTotal = (int) $studentCounts->sum();
        $studentRate = $studentTotal > 0 ? round((($studentPresent + $studentLate) / $studentTotal) * 100, 1) : 0;

        $teacherCounts = TeacherAttendance::where('date', $attendanceDate)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $teacherPresent = (int) (($teacherCounts['present'] ?? 0) + ($teacherCounts['late'] ?? 0) + ($teacherCounts['early_leave'] ?? 0));
        $teacherAbsent = (int) ($teacherCounts['absent'] ?? 0);
        $teacherTotal = (int) $teacherCounts->sum();
        $teacherRate = $teacherTotal > 0 ? round(($teacherPresent / $teacherTotal) * 100, 1) : 0;

        // 5. Recent Live Paid Collections
        $recentCollections = FeeCollection::with(['student.schoolClass', 'feeType'])
            ->where('status', 'paid')
            ->latest('payment_date')
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(function ($c) {
                $student = $c->student;
                $sName = $student ? trim(($student->first_name ?? '').' '.($student->last_name ?? '')) : 'Unknown';
                if ($sName === '' && $student) {
                    $sName = $student->user->name ?? 'Student #'.$student->id;
                }

                return [
                    'id' => $c->id,
                    'short_receipt_number' => $c->short_receipt_number,
                    'receipt_number' => $c->receipt_number,
                    'student_name' => $sName,
                    'student_id' => $student?->student_id ?? '-',
                    'class_name' => $student?->schoolClass?->name ?? '-',
                    'fee_type' => $c->feeType?->name ?? 'Tuition Fee',
                    'amount' => (float) $c->paid_amount,
                    'payment_method' => $c->payment_method ? ucfirst($c->payment_method) : 'Cash',
                    'date' => $c->payment_date ? $c->payment_date->format('d M Y') : null,
                ];
            });

        // 6. Class-Wise Snapshot (single aggregated query across all 6 classes)
        $topClasses = SchoolClass::withCount(['students' => function ($q) {
            $q->where('status', 'active');
        }])
            ->active()
            ->ordered()
            ->limit(6)
            ->get();

        $classIds = $topClasses->pluck('id')->all();
        $classFeeStats = empty($classIds) ? collect() : FeeCollection::query()
            ->join('students', 'students.id', '=', 'fee_collections.student_id')
            ->whereNull('students.deleted_at')
            ->where('students.status', 'active')
            ->whereIn('students.class_id', $classIds)
            ->where('fee_collections.status', '!=', 'cancelled')
            ->when($academicYearId, function ($q) use ($academicYearId, $academicYearName) {
                $q->where(function ($sq) use ($academicYearId, $academicYearName) {
                    $sq->where('fee_collections.academic_year_id', $academicYearId);
                    if (is_numeric($academicYearName)) {
                        $sq->orWhere(function ($yq) use ($academicYearName) {
                            $yq->whereNull('fee_collections.academic_year_id')
                                ->where('fee_collections.year', (int) $academicYearName);
                        });
                    }
                });
            })
            ->selectRaw('
                students.class_id as class_id,
                COALESCE(SUM(fee_collections.amount + fee_collections.late_fee), 0) as gross,
                COALESCE(SUM(fee_collections.discount), 0) as discount,
                COALESCE(SUM(fee_collections.paid_amount), 0) as paid,
                COALESCE(SUM(CASE WHEN (fee_collections.amount + fee_collections.late_fee - fee_collections.discount - fee_collections.paid_amount) > 0 THEN (fee_collections.amount + fee_collections.late_fee - fee_collections.discount - fee_collections.paid_amount) ELSE 0 END), 0) as due
            ')
            ->groupBy('students.class_id')
            ->get()
            ->keyBy('class_id');

        $classesSnapshot = $topClasses->map(function ($cls) use ($classFeeStats) {
            $row = $classFeeStats->get($cls->id);
            $gross = round((float) ($row->gross ?? 0));
            $discount = round((float) ($row->discount ?? 0));
            $net = max($gross - $discount, 0);
            $paid = round((float) ($row->paid ?? 0));
            $due = round((float) ($row->due ?? 0));
            $rate = $net > 0 ? round(($paid / $net) * 100, 1) : 0;

            return [
                'id' => $cls->id,
                'name' => $cls->name,
                'student_count' => $cls->students_count,
                'billed' => $gross,
                'discount' => $discount,
                'net' => $net,
                'paid' => $paid,
                'due' => $due,
                'collection_rate' => $rate,
            ];
        });

        // 7. Upcoming Exams, Notices, Events
        $upcomingExams = Exam::where('start_date', '>=', $todayStr)
            ->orderBy('start_date')
            ->limit(5)
            ->get(['id', 'name', 'exam_type', 'start_date', 'end_date'])
            ->map(function ($e) {
                return [
                    'id' => $e->id,
                    'name' => $e->name,
                    'exam_type' => $e->exam_type,
                    'start_date' => $e->start_date ? Carbon::parse($e->start_date)->format('d M Y') : null,
                    'end_date' => $e->end_date ? Carbon::parse($e->end_date)->format('d M Y') : null,
                ];
            });

        $recentNotices = Notice::where('is_published', true)
            ->latest('published_at')
            ->limit(5)
            ->get(['id', 'title', 'published_at'])
            ->map(function ($n) {
                return [
                    'id' => $n->id,
                    'title' => $n->title,
                    'published_at' => $n->published_at ? Carbon::parse($n->published_at)->format('d M Y, h:i A') : null,
                ];
            });

        $upcomingEvents = Event::upcoming()
            ->orderBy('start_date')
            ->limit(5)
            ->get(['id', 'title', 'start_date', 'end_date', 'type'])
            ->map(function ($e) {
                return [
                    'id' => $e->id,
                    'title' => $e->title,
                    'start_date' => $e->start_date ? Carbon::parse($e->start_date)->format('d M Y') : null,
                    'end_date' => $e->end_date ? Carbon::parse($e->end_date)->format('d M Y') : null,
                    'type' => $e->type,
                ];
            });

        return Inertia::render('Dashboard', [
            'academicYear' => $academicYear,
            'kpis' => [
                'total_students' => $totalStudents,
                'total_teachers' => $totalTeachers,
                'total_classes' => $totalClasses,
                'total_receivable' => $totalGross,
                'total_billed' => $totalGross,
                'total_gross' => $totalGross,
                'total_discount' => $totalDiscount,
                'total_net' => $totalNet,
                'total_collected' => $totalPaid,
                'total_due' => $totalDue,
                'collection_rate' => $collectionRate,
                'discount_rate' => $discountRate,
                'due_rate' => $dueRate,
                'today_collection' => $todayCollection,
                'this_month_collection' => $thisMonthCollection,
                'liquid_balance' => $liquidBalance,
            ],
            'attendance' => [
                'date' => $attendanceDate,
                'formatted_date' => Carbon::parse($attendanceDate)->format('d M Y'),
                'is_today' => $isToday,
                'student_present' => $studentPresent,
                'student_absent' => $studentAbsent,
                'student_late' => $studentLate,
                'student_total' => $studentTotal,
                'student_rate' => $studentRate,
                'teacher_present' => $teacherPresent,
                'teacher_absent' => $teacherAbsent,
                'teacher_total' => $teacherTotal,
                'teacher_rate' => $teacherRate,
            ],
            'monthlyTrends' => array_values($monthlyTrends),
            'recentCollections' => $recentCollections,
            'classesSnapshot' => $classesSnapshot,
            'upcomingExams' => $upcomingExams,
            'recentNotices' => $recentNotices,
            'upcomingEvents' => $upcomingEvents,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name'),
                'avatar' => $user->avatar,
            ],
        ]);
    }
}
