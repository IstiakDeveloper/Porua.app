<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\FeeCollection;
use App\Models\FeeStructure;
use App\Services\ExamPlanService;
use App\Services\ExamStatusService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExamController extends Controller
{
    public function __construct(
        private ExamPlanService $plans,
        private ExamStatusService $statuses,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('manage_exams');

        $this->statuses->syncDueStatuses();

        $baseQuery = Exam::query()
            ->when($request->academic_year_id, fn($q) => $q->where('academic_year_id', $request->academic_year_id))
            ->when($request->exam_type, fn($q) => $q->where('exam_type', $request->exam_type));

        $statusCounts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $exams = (clone $baseQuery)
            ->with(['academicYear', 'classes'])
            ->withCount('schedules')
            ->when($request->status, fn($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(20)->withQueryString();

        return Inertia::render('Exams/Index', [
            'exams' => $exams,
            'filters' => $request->only(['academic_year_id', 'exam_type', 'status']),
            'academicYears' => AcademicYear::all(),
            'statusCounts' => [
                'all' => (int) $statusCounts->sum(),
                'upcoming' => (int) ($statusCounts['upcoming'] ?? 0),
                'ongoing' => (int) ($statusCounts['ongoing'] ?? 0),
                'completed' => (int) ($statusCounts['completed'] ?? 0),
                'cancelled' => (int) ($statusCounts['cancelled'] ?? 0),
            ],
        ]);
    }

    public function create()
    {
        $this->authorize('manage_exams');

        return Inertia::render('Exams/Create', [
            'academicYears' => AcademicYear::where('status', 'active')->get(),
            'classes' => SchoolClass::where('status', 'active')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'name' => 'required|string|max:255',
            'exam_type' => 'nullable|in:first_term,mid_term,final,test,practical',
            'exam_kind' => 'nullable|in:class_test,semester,annual',
            'term_number' => 'nullable|integer|in:1,2',
            'min_attendance_percent' => 'nullable|integer|min:0|max:100',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'result_publish_date' => 'nullable|date|after_or_equal:end_date',
            'status' => 'nullable|in:upcoming,ongoing,completed,cancelled',
            'description' => 'nullable|string',
            'classes' => 'array',
            'classes.*' => 'exists:classes,id',
        ]);

        $validated = array_merge($validated, $this->plans->normalize($validated));
        $validated['status'] = $this->statuses->resolveStatus(
            $validated['start_date'],
            $validated['end_date'],
            $validated['status'] ?? null
        );
        $this->plans->assertSlotAvailable(
            (int) $validated['academic_year_id'],
            $validated['classes'] ?? [],
            $validated['exam_kind'],
            $validated['term_number']
        );

        DB::beginTransaction();
        try {
            $exam = Exam::create($validated);

            if (!empty($validated['classes'])) {
                $exam->classes()->sync($validated['classes']);

                if ($validated['exam_kind'] !== 'class_test') {
                    $this->generateExamFeesForStudents($exam, $validated['classes'], $validated['academic_year_id']);
                }
            }

            DB::commit();

            logActivity('create', "Created exam: {$exam->name}", Exam::class, $exam->id);

            $message = $validated['exam_kind'] === 'class_test'
                ? 'Class test created. Exam fees were not generated.'
                : 'Exam created successfully and fees generated for students';

            if ($request->input('redirect_to') === 'show') {
                return redirect()->route('exams.show', ['exam' => $exam->id, 'tab' => 'builder'])
                    ->with('success', $message . ' — now build the exam routine.');
            }

            return redirect()->route('exams.index')
                ->with('success', $message);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to create exam: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Failed to create exam: ' . $e->getMessage());
        }
    }

    public function show(Exam $exam)
    {
        $this->authorize('manage_exams');

        $this->syncSingleExamStatus($exam);
        $exam->load([
            'academicYear',
            'classes.subjects' => fn ($q) => $q->where('subjects.status', 'active')->orderBy('subjects.name'),
            'schedules.subject',
            'schedules.schoolClass',
        ]);

        return Inertia::render('Exams/Show', [
            'exam' => $exam,
            'allSubjects' => Subject::where('status', 'active')->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function bulkSchedules(Request $request, Exam $exam)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'class_id' => 'required|exists:classes,id',
            'rows' => 'required|array|min:1',
            'rows.*.subject_id' => 'required|exists:subjects,id',
            'rows.*.included' => 'required|boolean',
            'rows.*.exam_date' => 'nullable|required_if:rows.*.included,true|date',
            'rows.*.start_time' => 'nullable|required_if:rows.*.included,true|string',
            'rows.*.end_time' => 'nullable|required_if:rows.*.included,true|string',
            'rows.*.room_number' => 'nullable|string|max:50',
        ]);

        $classId = (int) $validated['class_id'];
        $savedCount = 0;
        $removedCount = 0;

        DB::transaction(function () use ($exam, $classId, $validated, &$savedCount, &$removedCount) {
            foreach ($validated['rows'] as $row) {
                $subjectId = (int) $row['subject_id'];

                if (! $row['included']) {
                    $removedCount += ExamSchedule::query()
                        ->where('exam_id', $exam->id)
                        ->where('class_id', $classId)
                        ->where('subject_id', $subjectId)
                        ->delete();
                    continue;
                }

                $start = Carbon::parse($row['start_time']);
                $end = Carbon::parse($row['end_time']);
                $duration = $end->greaterThan($start) ? (int) $start->diffInMinutes($end) : null;

                ExamSchedule::updateOrCreate(
                    [
                        'exam_id' => $exam->id,
                        'class_id' => $classId,
                        'subject_id' => $subjectId,
                    ],
                    [
                        'exam_date' => $row['exam_date'],
                        'start_time' => $start->format('H:i:s'),
                        'end_time' => $end->format('H:i:s'),
                        'duration_minutes' => $duration,
                        'room_number' => $row['room_number'] ?: null,
                    ]
                );
                $savedCount++;
            }
        });

        logActivity('update', "Updated routine for exam {$exam->name} (class #{$classId})", Exam::class, $exam->id);

        return back()->with('success', "Routine saved: {$savedCount} subject(s) scheduled" . ($removedCount > 0 ? ", {$removedCount} removed." : '.'));
    }

    public function edit(Exam $exam)
    {
        $this->authorize('manage_exams');

        $this->syncSingleExamStatus($exam);
        $exam->load('classes');

        return Inertia::render('Exams/Edit', [
            'exam' => $exam,
            'academicYears' => AcademicYear::all(),
            'classes' => SchoolClass::where('status', 'active')->get(),
        ]);
    }

    private function syncSingleExamStatus(Exam $exam): void
    {
        if (! $exam->start_date || ! $exam->end_date || $exam->status === 'cancelled') {
            return;
        }

        $resolved = $this->statuses->resolveStatus($exam->start_date, $exam->end_date, $exam->status);
        if ($resolved !== $exam->status) {
            $exam->update(['status' => $resolved]);
        }
    }

    public function update(Request $request, Exam $exam)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'name' => 'required|string|max:255',
            'exam_type' => 'nullable|in:first_term,mid_term,final,test,practical',
            'exam_kind' => 'nullable|in:class_test,semester,annual',
            'term_number' => 'nullable|integer|in:1,2',
            'min_attendance_percent' => 'nullable|integer|min:0|max:100',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'result_publish_date' => 'nullable|date|after_or_equal:end_date',
            'status' => 'nullable|in:upcoming,ongoing,completed,cancelled',
            'description' => 'nullable|string',
            'classes' => 'array',
            'classes.*' => 'exists:classes,id',
        ]);

        $validated = array_merge($validated, $this->plans->normalize($validated));
        $validated['status'] = $this->statuses->resolveStatus(
            $validated['start_date'],
            $validated['end_date'],
            $validated['status'] ?? null
        );
        $this->plans->assertSlotAvailable(
            (int) $validated['academic_year_id'],
            $validated['classes'] ?? [],
            $validated['exam_kind'],
            $validated['term_number'],
            $exam->id
        );

        $exam->update($validated);
        $exam->classes()->sync($validated['classes'] ?? []);

        logActivity('update', "Updated exam: {$exam->name}", Exam::class, $exam->id);

        return redirect()->route('exams.index')
            ->with('success', 'Exam updated successfully');
    }

    public function destroy(Exam $exam)
    {
        $this->authorize('manage_exams');

        if ($exam->marks()->count() > 0) {
            return back()->with('error', 'Cannot delete exam with recorded marks');
        }

        $hasExamIdColumn = Schema::hasColumn('fee_collections', 'exam_id');
        $examFeesQuery = FeeCollection::query()->where(function ($query) use ($exam, $hasExamIdColumn) {
            if ($hasExamIdColumn) {
                $query->where('exam_id', $exam->id)
                    ->orWhere(function ($legacy) use ($exam) {
                        $legacy->whereNull('exam_id')
                            ->where('academic_year_id', $exam->academic_year_id)
                            ->where('remarks', "Auto-generated for exam: {$exam->name}");
                    });
            } else {
                $query->where('academic_year_id', $exam->academic_year_id)
                    ->where('remarks', "Auto-generated for exam: {$exam->name}");
            }
        });

        $hasCollectedFees = (clone $examFeesQuery)
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->where('paid_amount', '>', 0)
                    ->orWhereIn('status', ['paid', 'partial']);
            })
            ->exists();

        if ($hasCollectedFees) {
            return back()->with('error', 'Cannot delete exam because fee collection(s) have already been recorded for this exam. Please delete those fee collections first.');
        }

        $examName = $exam->name;
        $examId = $exam->id;

        DB::transaction(function () use ($exam, $examFeesQuery, $examName, $examId) {
            (clone $examFeesQuery)->forceDelete();
            $exam->delete();

            logActivity('delete', "Deleted exam: {$examName}", Exam::class, $examId);
        });

        return redirect()->route('exams.index')
            ->with('success', 'Exam and its unpaid auto-generated fees deleted successfully');
    }

    /**
     * Auto-generate exam fees for students in selected classes
     */
    private function generateExamFeesForStudents(Exam $exam, array $classIds, int $academicYearId)
    {
        try {
            $examStartDate = Carbon::parse($exam->start_date);
            $dueDate = $examStartDate->copy()->subDays(7); // Due 7 days before exam

            foreach ($classIds as $classId) {
                // Get Exam Fee structure for this class
                $examFeeStructure = FeeStructure::with('feeType')
                    ->where('class_id', $classId)
                    ->where('academic_year_id', $academicYearId)
                    ->whereHas('feeType', function($q) {
                        $q->where(function($query) {
                            $query->where('name', 'LIKE', '%Exam Fee%')
                                  ->orWhere('name', 'LIKE', '%exam fee%')
                                  ->orWhere('frequency', 'quarterly');
                        });
                    })
                    ->first();

                // Skip if no exam fee structure found for this class
                if (!$examFeeStructure) {
                    \Log::warning("No Exam Fee structure found for class ID: {$classId}");
                    continue;
                }

                // Get all active students in this class
                $students = Student::where('class_id', $classId)
                    ->where('academic_year_id', $academicYearId)
                    ->where('status', 'active')
                    ->get();

                foreach ($students as $student) {
                    $payload = [
                        'receipt_number' => 'FEE-' . date('Ymd') . '-' . str_pad(
                            FeeCollection::whereDate('created_at', today())->count() + 1,
                            6,
                            '0',
                            STR_PAD_LEFT
                        ),
                        'student_id' => $student->id,
                        'fee_type_id' => $examFeeStructure->fee_type_id,
                        'academic_year_id' => $academicYearId,
                        'month' => $examStartDate->month,
                        'year' => $examStartDate->year,
                        'amount' => $examFeeStructure->amount,
                        'late_fee' => 0,
                        'discount' => 0,
                        'total_amount' => $examFeeStructure->amount,
                        'paid_amount' => 0,
                        'payment_date' => $dueDate,
                        'status' => 'pending',
                        'remarks' => "Auto-generated for exam: {$exam->name}",
                        'collected_by' => auth()->id() ?? 1,
                    ];

                    if (Schema::hasColumn('fee_collections', 'exam_id')) {
                        $payload['exam_id'] = $exam->id;
                    }

                    FeeCollection::createPendingIfAbsent($payload);
                }

                \Log::info("Generated exam fees for " . $students->count() . " students in class ID: {$classId}");
            }

        } catch (\Exception $e) {
            \Log::error('Failed to generate exam fees: ' . $e->getMessage());
            throw $e; // Re-throw to trigger transaction rollback
        }
    }
}
