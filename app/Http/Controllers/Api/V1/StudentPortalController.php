<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ExamSeatPlan;
use App\Models\FeeCollection;
use App\Models\Mark;
use App\Models\Notice;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Support\MobilePortalResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class StudentPortalController extends Controller
{
    public function students(Request $request): JsonResponse
    {
        $role = $request->attributes->get('mobile_role');
        $students = MobilePortalResolver::authorizedStudents($request->user(), $role);

        return response()->json([
            'data' => $students->map(fn (Student $student) => $this->studentSummary($student))->values(),
            'meta' => $this->meta($request),
        ]);
    }

    public function dashboard(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $tz = config('mobile.timezone', 'Asia/Dhaka');
        $today = now($tz)->toDateString();

        $todayAttendance = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereDate('date', $today)
            ->first();

        $monthStart = now($tz)->startOfMonth()->toDateString();
        $monthEnd = now($tz)->endOfMonth()->toDateString();
        $monthAttendance = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->get();

        $visibleFees = FeeCollection::query()
            ->where('student_id', $student->id)
            ->visible()
            ->get();

        $outstandingFees = FeeCollection::query()
            ->where('student_id', $student->id)
            ->outstanding()
            ->get();

        $latestResult = Result::query()
            ->where('student_id', $student->id)
            ->where('is_published', true)
            ->with('exam')
            ->orderByDesc('id')
            ->first();

        $role = $request->attributes->get('mobile_role');
        $recentNotices = $this->scopedNoticeQuery($student, $role)
            ->orderByDesc('created_at')
            ->take(3)
            ->get()
            ->map(fn (Notice $n) => $this->noticeSummary($n))
            ->values();

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'reporting_timezone' => $tz,
                'today' => $today,
                'today_attendance' => [
                    'status' => $todayAttendance?->status ?? 'missing',
                    'in_time' => $this->formatTimeIso($todayAttendance?->in_time, $today, $tz),
                    'out_time' => $this->formatTimeIso($todayAttendance?->out_time, $today, $tz),
                    'reason' => $todayAttendance?->reason,
                ],
                'monthly_attendance_summary' => [
                    'present' => $monthAttendance->where('status', 'present')->count(),
                    'absent' => $monthAttendance->where('status', 'absent')->count(),
                    'late' => $monthAttendance->where('status', 'late')->count(),
                    'half_day' => $monthAttendance->where('status', 'half_day')->count(),
                    'total_recorded' => $monthAttendance->count(),
                ],
                'fee_summary' => [
                    'currency_code' => config('mobile.currency_code', 'BDT'),
                    'total_paid' => MobilePortalResolver::decimal($visibleFees->sum('paid_amount')),
                    'total_due' => MobilePortalResolver::decimal($outstandingFees->sum(fn ($f) => $f->remaining)),
                    'overdue_count' => $outstandingFees->where('status', 'overdue')->count(),
                ],
                'latest_result' => $latestResult ? [
                    'id' => $latestResult->id,
                    'exam_name' => $latestResult->exam->name ?? 'Exam',
                    'grade' => $latestResult->grade ?? 'N/A',
                    'gpa' => MobilePortalResolver::decimal($latestResult->gpa),
                    'percentage' => MobilePortalResolver::decimal($latestResult->percentage),
                    'result_status' => $latestResult->result_status ?? 'pass',
                ] : null,
                'recent_notices' => $recentNotices,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function profile(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        return response()->json([
            'data' => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'name_bn' => $student->name_bn,
                'admission_number' => $student->admission_number,
                'student_code' => $student->student_id,
                'roll_number' => $student->roll_number,
                'class_name' => $student->schoolClass->name ?? 'N/A',
                'section_name' => $student->section->name ?? 'N/A',
                'date_of_birth' => $student->date_of_birth?->format('Y-m-d'),
                'gender' => $student->gender,
                'blood_group' => $student->blood_group,
                'father_name' => $student->father_name,
                'mother_name' => $student->mother_name,
                'guardian_name' => $student->guardian_name ?: $student->father_name,
                'guardian_phone' => $student->guardian_phone ?: ($student->father_phone ?: $student->phone),
                'present_address' => $student->present_address,
                'photo_url' => $student->photo_url,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function calendar(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $tz = config('mobile.timezone', 'Asia/Dhaka');
        $monthParam = $request->query('month', now($tz)->format('Y-m'));

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $monthParam)) {
            return MobilePortalResolver::errorResponse(
                'INVALID_MONTH',
                'The month parameter must use YYYY-MM format.',
                422,
                $request
            );
        }

        $monthStart = Carbon::createFromFormat('Y-m', (string) $monthParam, $tz)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $holidays = [];
        if (Schema::hasTable('holidays')) {
            $holidays = \Illuminate\Support\Facades\DB::table('holidays')
                ->where('is_active', true)
                ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->orderBy('date')
                ->get(['id', 'date', 'name', 'type'])
                ->map(fn ($h) => [
                    'id' => $h->id,
                    'date' => $h->date,
                    'title' => $h->name,
                    'type' => $h->type,
                ])
                ->values()
                ->all();
        }

        $events = [];
        if (Schema::hasTable('events')) {
            $events = \App\Support\ParentPortal::eventsForMonth($monthStart->year, $monthStart->month);
        }

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'month' => $monthStart->format('Y-m'),
                'holidays' => $holidays,
                'events' => $events,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function library(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $books = [];
        if (Schema::hasTable('book_issues') && Schema::hasTable('books')) {
            $books = \App\Support\ParentPortal::issuedBooks($student);
        }

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'issued_books' => $books,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function attendance(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $tz = config('mobile.timezone', 'Asia/Dhaka');
        $monthParam = $request->query('month', now($tz)->format('Y-m'));

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $monthParam)) {
            return MobilePortalResolver::errorResponse(
                'INVALID_MONTH',
                'The month parameter must use YYYY-MM format.',
                422,
                $request
            );
        }

        $monthStart = Carbon::createFromFormat('Y-m', (string) $monthParam, $tz)->startOfMonth();
        $minAllowed = now($tz)->subYears(5)->startOfMonth();
        $maxAllowed = now($tz)->addYear()->endOfMonth();

        if ($monthStart->lt($minAllowed) || $monthStart->gt($maxAllowed)) {
            return MobilePortalResolver::errorResponse(
                'MONTH_OUT_OF_RANGE',
                'Requested month is outside the allowed reporting window.',
                422,
                $request
            );
        }

        $monthEnd = $monthStart->copy()->endOfMonth();

        $records = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderBy('date')
            ->get()
            ->keyBy(fn (StudentAttendance $r) => $r->date->format('Y-m-d'));

        $holidayDates = [];
        try {
            if (Schema::hasTable('holidays')) {
                $holidayDates = \Illuminate\Support\Facades\DB::table('holidays')
                    ->where('is_active', true)
                    ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                    ->pluck('name', 'date')
                    ->toArray();
            }
        } catch (\Throwable) {
            $holidayDates = [];
        }

        $days = [];
        $cursor = $monthStart->copy();
        while ($cursor->lte($monthEnd)) {
            $dateStr = $cursor->toDateString();
            $record = $records->get($dateStr);

            if ($record) {
                $status = $record->status;
                $reason = $record->reason;
            } elseif (isset($holidayDates[$dateStr])) {
                $status = 'holiday';
                $reason = $holidayDates[$dateStr];
            } else {
                $status = 'missing';
                $reason = null;
            }

            $days[] = [
                'date' => $dateStr,
                'day_of_week' => $cursor->format('l'),
                'status' => $status,
                'in_time' => $this->formatTimeIso($record?->in_time, $dateStr, $tz),
                'out_time' => $this->formatTimeIso($record?->out_time, $dateStr, $tz),
                'reason' => $reason,
            ];

            $cursor->addDay();
        }

        $recordedCollection = collect($days)->whereNotIn('status', ['missing', 'holiday']);

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'month' => $monthStart->format('Y-m'),
                'reporting_timezone' => $tz,
                'summary' => [
                    'present' => collect($days)->where('status', 'present')->count(),
                    'absent' => collect($days)->where('status', 'absent')->count(),
                    'late' => collect($days)->where('status', 'late')->count(),
                    'half_day' => collect($days)->where('status', 'half_day')->count(),
                    'holiday' => collect($days)->where('status', 'holiday')->count(),
                    'missing' => collect($days)->where('status', 'missing')->count(),
                    'total_recorded' => $recordedCollection->count(),
                ],
                'days' => $days,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function exams(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $tz = config('mobile.timezone', 'Asia/Dhaka');

        $exams = Exam::query()
            ->with('academicYear')
            ->whereHas('classes', fn ($q) => $q->where('class_id', $student->class_id))
            ->orderByDesc('start_date')
            ->get()
            ->map(function (Exam $exam) use ($student) {
                $publishedResult = Result::query()
                    ->where('student_id', $student->id)
                    ->where('exam_id', $exam->id)
                    ->where('is_published', true)
                    ->first();

                return [
                    'id' => $exam->id,
                    'name' => $exam->name,
                    'exam_kind' => $exam->exam_kind,
                    'start_date' => $exam->start_date?->format('Y-m-d'),
                    'end_date' => $exam->end_date?->format('Y-m-d'),
                    'academic_year' => $exam->academicYear->name ?? null,
                    'has_published_result' => $publishedResult !== null,
                    'result_id' => $publishedResult?->id,
                ];
            })
            ->values();

        $upcomingSchedules = ExamSchedule::query()
            ->with(['exam', 'subject'])
            ->where('class_id', $student->class_id)
            ->whereDate('exam_date', '>=', now($tz)->toDateString())
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->take(20)
            ->get()
            ->map(fn (ExamSchedule $schedule) => [
                'id' => $schedule->id,
                'exam_id' => $schedule->exam_id,
                'exam_name' => $schedule->exam->name ?? 'Exam',
                'subject_name' => $schedule->subject->name ?? 'Subject',
                'exam_date' => $schedule->exam_date?->format('Y-m-d'),
                'start_time' => $schedule->start_time,
                'end_time' => $schedule->end_time,
                'room_number' => $schedule->room_number,
            ])
            ->values();

        $seatPlan = null;
        if (Schema::hasTable('exam_seat_plans') && Schema::hasTable('exam_halls')) {
            $scheduleIds = $upcomingSchedules->pluck('id')->all();
            if (! empty($scheduleIds)) {
                $seat = ExamSeatPlan::query()
                    ->whereIn('exam_schedule_id', $scheduleIds)
                    ->where('student_id', $student->id)
                    ->with('examHall')
                    ->first();
                if ($seat) {
                    $seatPlan = [
                        'hall_name' => $seat->examHall->name ?? 'Exam Hall',
                        'seat_number' => $seat->seat_number,
                    ];
                }
            }
        }

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'exams' => $exams,
                'upcoming_schedules' => $upcomingSchedules,
                'seat_plan' => $seatPlan,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function results(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $tz = config('mobile.timezone', 'Asia/Dhaka');

        $results = Result::query()
            ->where('student_id', $student->id)
            ->where('is_published', true)
            ->with('exam')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Result $result) => [
                'id' => $result->id,
                'exam_id' => $result->exam_id,
                'exam_name' => $result->exam->name ?? 'Exam',
                'exam_kind' => $result->exam->exam_kind ?? null,
                'total_marks' => MobilePortalResolver::decimal($result->total_marks),
                'obtained_marks' => MobilePortalResolver::decimal($result->obtained_marks),
                'percentage' => MobilePortalResolver::decimal($result->percentage),
                'gpa' => MobilePortalResolver::decimal($result->gpa),
                'grade' => $result->grade ?? 'N/A',
                'result_status' => $result->result_status ?? 'pass',
                'class_position' => $result->class_position,
                'section_position' => $result->section_position,
                'published_at' => $result->created_at?->setTimezone($tz)->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'results' => $results,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function resultDetail(Request $request, int $studentId, int $resultId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $result = Result::query()
            ->where('id', $resultId)
            ->where('student_id', $student->id)
            ->with('exam')
            ->first();

        if (! $result) {
            return MobilePortalResolver::errorResponse(
                'RESULT_NOT_FOUND',
                'The requested result was not found for this student.',
                404,
                $request
            );
        }

        if (! $result->is_published) {
            return MobilePortalResolver::errorResponse(
                'RESULT_NOT_PUBLISHED',
                'This exam result has not been published yet.',
                403,
                $request
            );
        }

        $marks = Mark::query()
            ->where('exam_id', $result->exam_id)
            ->where('student_id', $student->id)
            ->with('subject')
            ->orderBy('id')
            ->get()
            ->map(fn (Mark $mark) => [
                'id' => $mark->id,
                'subject_id' => $mark->subject_id,
                'subject_name' => $mark->subject->name ?? 'Subject',
                'theory_marks' => $mark->theory_marks !== null ? MobilePortalResolver::decimal($mark->theory_marks) : null,
                'practical_marks' => $mark->practical_marks !== null ? MobilePortalResolver::decimal($mark->practical_marks) : null,
                'total_marks' => MobilePortalResolver::decimal($mark->total_marks),
                'obtained_marks' => MobilePortalResolver::decimal($mark->obtained_marks),
                'grade' => $mark->grade ?? 'N/A',
                'grade_point' => MobilePortalResolver::decimal($mark->grade_point),
                'is_absent' => (bool) $mark->is_absent,
                'remarks' => $mark->remarks,
            ])
            ->values();

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'result' => [
                    'id' => $result->id,
                    'exam_id' => $result->exam_id,
                    'exam_name' => $result->exam->name ?? 'Exam',
                    'total_marks' => MobilePortalResolver::decimal($result->total_marks),
                    'obtained_marks' => MobilePortalResolver::decimal($result->obtained_marks),
                    'percentage' => MobilePortalResolver::decimal($result->percentage),
                    'gpa' => MobilePortalResolver::decimal($result->gpa),
                    'grade' => $result->grade ?? 'N/A',
                    'result_status' => $result->result_status ?? 'pass',
                    'class_position' => $result->class_position,
                    'section_position' => $result->section_position,
                    'remarks' => $result->remarks,
                ],
                'marks' => $marks,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function fees(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $currency = config('mobile.currency_code', 'BDT');

        $collections = FeeCollection::query()
            ->where('student_id', $student->id)
            ->visible()
            ->with(['feeType', 'collector'])
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        $outstanding = FeeCollection::query()
            ->where('student_id', $student->id)
            ->outstanding()
            ->get();

        $items = $collections->map(fn (FeeCollection $fee) => [
            'id' => $fee->id,
            'receipt_number' => $fee->receipt_number,
            'short_receipt_number' => $fee->short_receipt_number,
            'fee_type' => $fee->feeType->name ?? 'Fee',
            'month' => $fee->month,
            'year' => $fee->year,
            'currency_code' => $currency,
            'amount' => MobilePortalResolver::decimal($fee->amount),
            'late_fee' => MobilePortalResolver::decimal($fee->late_fee),
            'discount' => MobilePortalResolver::decimal($fee->discount),
            'total_amount' => MobilePortalResolver::decimal($fee->total_amount),
            'paid_amount' => MobilePortalResolver::decimal($fee->paid_amount),
            'remaining_amount' => MobilePortalResolver::decimal($fee->remaining),
            'status' => $fee->status,
            'is_overdue' => (bool) $fee->is_overdue,
            'payment_date' => $fee->payment_date?->format('Y-m-d'),
            'payment_method' => $fee->payment_method,
            'remarks' => $fee->remarks,
        ])->values();

        return response()->json([
            'data' => [
                'student' => $this->studentSummary($student),
                'currency_code' => $currency,
                'summary' => [
                    'total_amount' => MobilePortalResolver::decimal($collections->sum('total_amount')),
                    'total_paid' => MobilePortalResolver::decimal($collections->sum('paid_amount')),
                    'total_due' => MobilePortalResolver::decimal($outstanding->sum(fn ($f) => $f->remaining)),
                    'overdue_amount' => MobilePortalResolver::decimal($outstanding->where('status', 'overdue')->sum(fn ($f) => $f->remaining)),
                    'overdue_count' => $outstanding->where('status', 'overdue')->count(),
                ],
                'items' => $items,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function receipt(Request $request, int $studentId, int $feeId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $fee = FeeCollection::query()
            ->where('id', $feeId)
            ->where('student_id', $student->id)
            ->visible()
            ->with([
                'feeType',
                'academicYear',
                'schoolClass',
                'section',
                'student.sessions.schoolClass',
                'student.sessions.section',
                'collector',
            ])
            ->first();

        if (! $fee) {
            return MobilePortalResolver::errorResponse(
                'RECEIPT_NOT_FOUND',
                'The requested fee receipt was not found for this student.',
                404,
                $request
            );
        }

        $currency = config('mobile.currency_code', 'BDT');
        $placement = $fee->resolvedPlacement();
        $studentSummary = $this->studentSummary($student);
        $studentSummary['class_name'] = $placement['class_name'];
        $studentSummary['section_name'] = $placement['section_name'] ?: ($studentSummary['section_name'] ?? 'N/A');
        $studentSummary['roll_number'] = $placement['roll_number'] ?? ($studentSummary['roll_number'] ?? null);

        return response()->json([
            'data' => [
                'student' => $studentSummary,
                'receipt' => [
                    'id' => $fee->id,
                    'receipt_number' => $fee->receipt_number,
                    'short_receipt_number' => $fee->short_receipt_number,
                    'academic_year' => $fee->academicYear->name ?? null,
                    'currency_code' => $currency,
                    'status' => $fee->status,
                    'payment_date' => $fee->payment_date?->format('Y-m-d'),
                    'payment_method' => $fee->payment_method ?? 'Cash',
                    'transaction_id' => $fee->transaction_id,
                    'collected_by' => $fee->collector->name ?? 'Accounts Office',
                    'remarks' => $fee->remarks,
                    'lines' => [
                        [
                            'description' => $fee->feeType->name ?? 'Fee',
                            'month' => $fee->month,
                            'year' => $fee->year,
                            'amount' => MobilePortalResolver::decimal($fee->amount),
                            'late_fee' => MobilePortalResolver::decimal($fee->late_fee),
                            'discount' => MobilePortalResolver::decimal($fee->discount),
                            'total_amount' => MobilePortalResolver::decimal($fee->total_amount),
                            'paid_amount' => MobilePortalResolver::decimal($fee->paid_amount),
                            'remaining_amount' => MobilePortalResolver::decimal($fee->remaining),
                        ],
                    ],
                ],
            ],
            'meta' => $this->meta($request),
        ]);
    }

    public function notices(Request $request, int $studentId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $role = $request->attributes->get('mobile_role');

        $notices = $this->scopedNoticeQuery($student, $role)
            ->with('creator')
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $notices->getCollection()->map(fn (Notice $n) => $this->noticeSummary($n))->values(),
            'pagination' => [
                'current_page' => $notices->currentPage(),
                'last_page' => $notices->lastPage(),
                'per_page' => $notices->perPage(),
                'total' => $notices->total(),
            ],
            'student' => $this->studentSummary($student),
            'meta' => $this->meta($request),
        ]);
    }

    public function noticeDetail(Request $request, int $studentId, int $noticeId): JsonResponse
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $role = $request->attributes->get('mobile_role');

        $notice = $this->scopedNoticeQuery($student, $role)
            ->with('creator')
            ->where('id', $noticeId)
            ->first();

        if (! $notice) {
            return MobilePortalResolver::errorResponse(
                'NOTICE_NOT_FOUND',
                'The requested notice is not available.',
                404,
                $request
            );
        }

        return response()->json([
            'data' => array_merge($this->noticeSummary($notice), [
                'student' => $this->studentSummary($student),
            ]),
            'meta' => $this->meta($request),
        ]);
    }

    public function noticeAttachment(Request $request, int $studentId, int $noticeId, string $fileId): Response
    {
        $student = $this->authorizeStudent($request, $studentId);
        if ($student instanceof JsonResponse) {
            return $student;
        }

        $role = $request->attributes->get('mobile_role');

        $notice = $this->scopedNoticeQuery($student, $role)
            ->where('id', $noticeId)
            ->first();

        if (! $notice || empty($notice->attachment)) {
            return MobilePortalResolver::errorResponse(
                'ATTACHMENT_NOT_FOUND',
                'The requested attachment is not available.',
                404,
                $request
            );
        }

        if ($fileId !== 'primary' && $fileId !== basename($notice->attachment)) {
            return MobilePortalResolver::errorResponse(
                'ATTACHMENT_NOT_FOUND',
                'The requested attachment was not found.',
                404,
                $request
            );
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($notice->attachment)) {
            return MobilePortalResolver::errorResponse(
                'ATTACHMENT_NOT_FOUND',
                'The attachment file is missing from storage.',
                404,
                $request
            );
        }

        $size = $disk->size($notice->attachment);
        $maxBytes = (int) config('mobile.attachments.max_size_bytes', 10 * 1024 * 1024);
        if ($size > $maxBytes) {
            return MobilePortalResolver::errorResponse(
                'ATTACHMENT_TOO_LARGE',
                'The attachment exceeds the maximum supported size.',
                422,
                $request
            );
        }

        $mime = $disk->mimeType($notice->attachment) ?: 'application/octet-stream';
        $allowed = config('mobile.attachments.allowed_mime_types', []);
        if (! empty($allowed) && ! in_array($mime, $allowed, true)) {
            return MobilePortalResolver::errorResponse(
                'UNSUPPORTED_ATTACHMENT_TYPE',
                'This attachment file type is not supported.',
                422,
                $request
            );
        }

        return $disk->response($notice->attachment, basename($notice->attachment), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorizeStudent(Request $request, int $studentId): Student|JsonResponse
    {
        $role = $request->attributes->get('mobile_role');
        $student = MobilePortalResolver::resolveAuthorizedStudent($request->user(), $role, $studentId);

        if (! $student) {
            return MobilePortalResolver::errorResponse(
                'STUDENT_NOT_AUTHORIZED',
                'You are not authorized to access this student record.',
                403,
                $request
            );
        }

        return $student;
    }

    private function scopedNoticeQuery(Student $student, string $role): Builder
    {
        $audienceLabel = $role === 'parent' ? 'Parent' : 'Student';

        return Notice::query()
            ->published()
            ->active()
            ->where(function (Builder $query) use ($student, $audienceLabel) {
                $query->whereJsonContains('target_audience', $audienceLabel)
                    ->orWhereJsonContains('target_audience', 'All')
                    ->orWhereJsonContains('target_audience', 'all');

                if ($student->class_id) {
                    $query->orWhereJsonContains('target_classes', $student->class_id);
                }
            });
    }

    private function studentSummary(Student $student): array
    {
        return [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'class_name' => $student->schoolClass->name ?? 'N/A',
            'section_name' => $student->section->name ?? 'N/A',
            'roll_number' => $student->roll_number,
            'admission_number' => $student->admission_number,
            'photo_url' => $student->photo_url,
        ];
    }

    private function noticeSummary(Notice $notice): array
    {
        $tz = config('mobile.timezone', 'Asia/Dhaka');

        return [
            'id' => $notice->id,
            'title' => $notice->title,
            'content' => $notice->content,
            'type' => $notice->type,
            'priority' => $notice->priority,
            'valid_from' => $notice->valid_from?->format('Y-m-d'),
            'valid_to' => $notice->valid_to?->format('Y-m-d'),
            'published_at' => ($notice->published_at ?? $notice->created_at)?->setTimezone($tz)->toIso8601String(),
            'created_by' => $notice->creator->name ?? 'Administration',
            'attachments' => $notice->attachment ? [
                [
                    'id' => 'primary',
                    'name' => basename($notice->attachment),
                ],
            ] : [],
        ];
    }

    private function formatTimeIso(mixed $value, ?string $dateStr, string $tz): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            if ($value instanceof \Carbon\CarbonInterface) {
                return $value->copy()->setTimezone($tz)->toIso8601String();
            }

            $raw = trim((string) $value);
            if ($dateStr && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $raw)) {
                return Carbon::parse("{$dateStr} {$raw}", $tz)->toIso8601String();
            }

            return Carbon::parse($raw, $tz)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    private function meta(Request $request): array
    {
        return [
            'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
            'request_id' => $request->attributes->get('request_id'),
        ];
    }
}
