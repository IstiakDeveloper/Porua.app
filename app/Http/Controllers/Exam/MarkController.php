<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\Mark;
use App\Models\Exam;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Student;
use App\Models\StudentSession;
use App\Services\ExamStatusService;
use App\Services\MarkGuard;
use App\Services\ResultCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MarkController extends Controller
{
    public function __construct(
        private MarkGuard $guard,
        private ExamStatusService $statuses,
        private ResultCalculationService $calculations,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('manage_exams');

        $marks = Mark::with(['student.user', 'exam', 'schoolClass', 'subject'])
            ->when($request->exam_id, fn($q) => $q->where('exam_id', $request->exam_id))
            ->when($request->class_id, fn($q) => $q->where('class_id', $request->class_id))
            ->when($request->subject_id, fn($q) => $q->where('subject_id', $request->subject_id))
            ->latest()
            ->paginate(50)->withQueryString();

        $deletedMarkSubjects = Mark::query()
            ->whereHas('subject', fn ($q) => $q->onlyTrashed())
            ->when($request->exam_id, fn ($q) => $q->where('exam_id', $request->exam_id))
            ->when($request->class_id, fn ($q) => $q->where('class_id', $request->class_id))
            ->selectRaw('exam_id, class_id, subject_id, COUNT(*) as marks_count')
            ->groupBy('exam_id', 'class_id', 'subject_id')
            ->with(['exam:id,name', 'schoolClass:id,name', 'subject'])
            ->get()
            ->map(fn (Mark $row) => [
                'exam_id' => (int) $row->exam_id,
                'exam_name' => $row->exam?->name ?? 'Exam',
                'class_id' => (int) $row->class_id,
                'class_name' => $row->schoolClass?->name ?? 'Class',
                'subject_id' => (int) $row->subject_id,
                'subject_name' => $row->subject?->name ?? 'Deleted Subject',
                'marks_count' => (int) $row->marks_count,
            ])
            ->values();

        return Inertia::render('Exams/Marks/Index', [
            'marks' => $marks,
            'filters' => $request->only(['exam_id', 'class_id', 'subject_id']),
            'exams' => Exam::all(),
            'classes' => SchoolClass::where('status', 'active')->get(),
            'subjects' => Subject::where('status', 'active')->get(),
            'deletedMarkSubjects' => $deletedMarkSubjects,
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('manage_exams');

        $this->statuses->syncDueStatuses();

        return Inertia::render('Exams/Marks/Create', [
            'exams' => Exam::whereIn('status', ['ongoing', 'completed'])
                ->orderByDesc('start_date')
                ->get(),
            'classes' => SchoolClass::where('status', 'active')->get(),
            'sections' => Section::where('status', 'active')->orderBy('name')->get(['id', 'name', 'class_id']),
            'subjects' => Subject::where('status', 'active')->get(),
            'preselected' => [
                'exam_id' => $request->query('exam_id'),
                'class_id' => $request->query('class_id'),
                'subject_id' => $request->query('subject_id'),
            ],
        ]);
    }

    public function getStudents(Request $request)
    {
        $exam = $request->exam_id ? Exam::find($request->exam_id) : null;
        $classId = (int) $request->class_id;
        $sectionId = $request->section_id ? (int) $request->section_id : null;
        $with = [
            'user',
            'section:id,name',
            'marks' => function ($q) use ($request) {
                $q->where('exam_id', $request->exam_id)
                  ->where('subject_id', $request->subject_id);
            },
        ];

        $students = $exam
            ? StudentSession::resolveForExamClass($exam, $classId, $sectionId, $with)
            : Student::with($with)
                ->where('class_id', $classId)
                ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                ->where('status', 'active')
                ->orderBy('roll_number')
                ->get();

        return response()->json($students);
    }

    public function store(Request $request)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'class_id' => 'required|exists:classes,id',
            'subject_id' => 'required|exists:subjects,id',
            'marks' => 'required|array|min:1',
            'marks.*.student_id' => 'required|exists:students,id',
            'marks.*.theory_marks' => 'nullable|numeric|min:0',
            'marks.*.practical_marks' => 'nullable|numeric|min:0',
            'marks.*.total_marks' => 'nullable|numeric|min:0',
            'marks.*.is_absent' => 'nullable|boolean',
            'marks.*.grade' => 'nullable|string|max:10',
            'marks.*.remarks' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $this->guard->assertEntryWindowOpen(
                (int) $validated['exam_id'],
                (int) $validated['class_id'],
                (int) $validated['subject_id']
            );

            $subject = Subject::find($validated['subject_id']);
            $subjectFullMarks = (float) ($subject->total_marks ?? 100);

            foreach ($validated['marks'] as $mark) {
                $this->guard->assertEditable(
                    (int) $validated['exam_id'],
                    (int) $mark['student_id'],
                    (int) $validated['subject_id']
                );

                $isAbsent = ! empty($mark['is_absent']);
                $theory = (! $isAbsent && isset($mark['theory_marks']) && $mark['theory_marks'] !== '') ? (float) $mark['theory_marks'] : null;
                $practical = (! $isAbsent && isset($mark['practical_marks']) && $mark['practical_marks'] !== '') ? (float) $mark['practical_marks'] : null;
                $obtained = $isAbsent
                    ? 0.0
                    : (isset($mark['obtained_marks'])
                        ? (float) $mark['obtained_marks']
                        : (($theory ?? 0) + ($practical ?? 0)));

                if (! $isAbsent && $obtained == 0 && isset($mark['total_marks']) && $mark['total_marks'] > 0 && $theory === null && $practical === null) {
                    $obtained = (float) $mark['total_marks'];
                }

                if ($obtained > $subjectFullMarks) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'marks' => "Obtained marks ({$obtained}) cannot exceed subject full marks ({$subjectFullMarks}).",
                    ]);
                }

                $existing = Mark::where('exam_id', $validated['exam_id'])
                    ->where('student_id', $mark['student_id'])
                    ->where('subject_id', $validated['subject_id'])
                    ->first();
                $before = $this->guard->snapshot($existing);
                $wasRecheck = (bool) ($existing?->recheck_open);

                $saved = Mark::updateOrCreate(
                    [
                        'exam_id' => $validated['exam_id'],
                        'student_id' => $mark['student_id'],
                        'subject_id' => $validated['subject_id'],
                    ],
                    [
                        'class_id' => $validated['class_id'],
                        'theory_marks' => $theory,
                        'practical_marks' => $practical,
                        'obtained_marks' => $obtained,
                        'total_marks' => $subjectFullMarks,
                        'is_absent' => $isAbsent,
                        'grade' => $isAbsent ? 'AB' : ($mark['grade'] ?? null),
                        'remarks' => $mark['remarks'] ?? null,
                        'entered_by' => auth()->id(),
                        'verified_by' => auth()->id(),
                        'verified_at' => now(),
                        'recheck_open' => false,
                    ]
                );

                $this->guard->audit(
                    $saved,
                    (int) $validated['exam_id'],
                    (int) $mark['student_id'],
                    (int) $validated['subject_id'],
                    $existing ? 'update' : 'create',
                    $before,
                    $this->guard->snapshot($saved)
                );

                if ($wasRecheck) {
                    Result::where('exam_id', $validated['exam_id'])
                        ->where('student_id', $mark['student_id'])
                        ->update(['is_published' => false]);
                }
            }

            DB::commit();

            logActivity('create', "Entered marks for " . count($validated['marks']) . " students", Mark::class);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Marks saved successfully.',
                    'saved_count' => count($validated['marks']),
                ]);
            }

            return redirect()->route('marks.index')
                ->with('success', 'Marks entered successfully');

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Failed to enter marks: ' . $e->getMessage());
        }
    }

    public function edit(Request $request)
    {
        $this->authorize('manage_exams');

        $marks = Mark::with('student.user')
            ->where('exam_id', $request->exam_id)
            ->where('class_id', $request->class_id)
            ->where('subject_id', $request->subject_id)
            ->get();

        return Inertia::render('Exams/Marks/Edit', [
            'marks' => $marks,
            'exam' => Exam::find($request->exam_id),
            'class' => SchoolClass::find($request->class_id),
            'subject' => Subject::find($request->subject_id),
        ]);
    }

    public function verify(Request $request)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'class_id' => 'required|string',
            'subject_id' => 'nullable|exists:subjects,id',
        ]);

        if ($validated['class_id'] !== 'all' && ! SchoolClass::where('id', $validated['class_id'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'class_id' => 'The selected class is invalid.',
            ]);
        }

        $query = Mark::query()
            ->where('exam_id', $validated['exam_id'])
            ->when($validated['class_id'] !== 'all', fn ($q) => $q->where('class_id', $validated['class_id']))
            ->whereNull('verified_by')
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $validated['subject_id']));

        $count = $query->update([
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);

        logActivity('update', "Verified {$count} marks for exam {$validated['exam_id']}", Mark::class);

        return back()->with('success', $count > 0
            ? "Verified {$count} mark rows."
            : 'Those marks were already verified.');
    }

    public function destroy(Mark $mark)
    {
        $this->authorize('manage_exams');

        $this->guard->assertEditable($mark->exam_id, $mark->student_id, $mark->subject_id);
        $before = $this->guard->snapshot($mark);
        $this->guard->audit($mark, $mark->exam_id, $mark->student_id, $mark->subject_id, 'delete', $before, null);

        $mark->delete();

        logActivity('delete', "Deleted mark", Mark::class, $mark->id);

        return back()->with('success', 'Mark deleted successfully');
    }

    public function reassignSubject(Request $request)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'class_id' => 'required|exists:classes,id',
            'from_subject_id' => 'required|exists:subjects,id',
            'to_subject_id' => 'required|exists:subjects,id|different:from_subject_id',
        ]);

        $examId = (int) $validated['exam_id'];
        $classId = (int) $validated['class_id'];
        $fromSubjectId = (int) $validated['from_subject_id'];
        $toSubjectId = (int) $validated['to_subject_id'];

        $targetSubject = Subject::where('id', $toSubjectId)->where('status', 'active')->first();
        if (! $targetSubject) {
            return back()->with('error', 'Target subject must be an active subject.');
        }

        $sourceStudentIds = Mark::where('exam_id', $examId)
            ->where('class_id', $classId)
            ->where('subject_id', $fromSubjectId)
            ->pluck('student_id');

        if ($sourceStudentIds->isEmpty()) {
            return back()->with('error', 'No marks found for the selected source subject.');
        }

        $conflictCount = Mark::where('exam_id', $examId)
            ->where('class_id', $classId)
            ->where('subject_id', $toSubjectId)
            ->whereIn('student_id', $sourceStudentIds)
            ->count();

        if ($conflictCount > 0) {
            return back()->with('error', "Cannot reassign: {$conflictCount} student(s) already have marks for {$targetSubject->name}.");
        }

        $updated = DB::transaction(function () use ($examId, $classId, $fromSubjectId, $toSubjectId) {
            $count = Mark::where('exam_id', $examId)
                ->where('class_id', $classId)
                ->where('subject_id', $fromSubjectId)
                ->update(['subject_id' => $toSubjectId]);

            if (Result::where('exam_id', $examId)->where('class_id', $classId)->exists()) {
                $this->calculations->generate($examId, $classId);
            }

            return $count;
        });

        logActivity('update', "Reassigned {$updated} marks from subject {$fromSubjectId} to {$toSubjectId} in exam {$examId}", Mark::class);

        return back()->with('success', "Reassigned {$updated} mark(s) to {$targetSubject->name} and updated results.");
    }

    public function purgeSubjectMarks(Request $request)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'class_id' => 'required|exists:classes,id',
            'subject_id' => 'required|exists:subjects,id',
        ]);

        $examId = (int) $validated['exam_id'];
        $classId = (int) $validated['class_id'];
        $subjectId = (int) $validated['subject_id'];

        $deleted = DB::transaction(function () use ($examId, $classId, $subjectId) {
            $count = Mark::where('exam_id', $examId)
                ->where('class_id', $classId)
                ->where('subject_id', $subjectId)
                ->delete();

            if ($count > 0 && Result::where('exam_id', $examId)->where('class_id', $classId)->exists()) {
                if (Mark::where('exam_id', $examId)->where('class_id', $classId)->exists()) {
                    $this->calculations->generate($examId, $classId);
                } else {
                    Result::where('exam_id', $examId)->where('class_id', $classId)->delete();
                }
            }

            return $count;
        });

        if ($deleted === 0) {
            return back()->with('error', 'No marks found to delete for this subject.');
        }

        logActivity('delete', "Deleted {$deleted} marks for subject {$subjectId} in exam {$examId}", Mark::class);

        return back()->with('success', "Deleted {$deleted} mark(s) and updated results.");
    }
}
