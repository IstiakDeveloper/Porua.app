<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\Result;
use App\Models\Exam;
use App\Models\GradeSetting;
use App\Models\Mark;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\StudentAttendance;
use App\Models\StudentSession;
use App\Services\ResultCalculationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ResultController extends Controller
{
    protected ResultCalculationService $calculationService;

    public function __construct(ResultCalculationService $calculationService)
    {
        $this->calculationService = $calculationService;
    }

    public function index(Request $request)
    {
        $this->authorize('manage_exams');

        $selectedExam = $request->exam_id ? Exam::find($request->exam_id) : null;

        $baseQuery = Result::query()
            ->when($request->exam_id, fn($q) => $q->where('exam_id', $request->exam_id))
            ->when($request->class_id, fn($q) => $q->where('class_id', $request->class_id))
            ->when($request->section_id, function ($q, $sectionId) use ($selectedExam) {
                $yearId = $selectedExam?->academic_year_id;
                if (! $yearId) {
                    $q->whereHas('student', fn ($sq) => $sq->where('section_id', $sectionId));

                    return;
                }

                $sessionStudentIds = StudentSession::query()
                    ->where('academic_year_id', $yearId)
                    ->where('section_id', $sectionId)
                    ->pluck('student_id');

                $q->where(function ($inner) use ($sessionStudentIds, $sectionId, $yearId) {
                    $inner->whereIn('student_id', $sessionStudentIds)
                        ->orWhereHas('student', fn ($sq) => $sq
                            ->where('academic_year_id', $yearId)
                            ->where('section_id', $sectionId));
                });
            })
            ->when($request->student_id, fn($q) => $q->where('student_id', $request->student_id))
            ->when($request->search, function ($q, $search) {
                $q->whereHas('student', function ($sq) use ($search) {
                    $sq->where('admission_number', 'like', "%{$search}%")
                        ->orWhere('roll_number', 'like', "%{$search}%")
                        ->orWhereHas('user', fn($uq) => $uq->where('name', 'like', "%{$search}%"));
                });
            });

        $totalCount = (clone $baseQuery)->count();
        $passedCount = (clone $baseQuery)->where('result_status', 'pass')->count();
        $failedCount = (clone $baseQuery)->where('result_status', 'fail')->count();
        $publishedCount = (clone $baseQuery)->where('is_published', true)->count();
        $draftCount = max(0, $totalCount - $publishedCount);
        $avgPercentage = $totalCount > 0 ? round((float) (clone $baseQuery)->avg('percentage'), 1) : 0;

        $statusTab = $request->input('status_tab', 'all');
        $resultsQuery = (clone $baseQuery)
            ->with(['student.user', 'student.section', 'exam', 'schoolClass'])
            ->when($statusTab === 'passed', fn($q) => $q->where('result_status', 'pass'))
            ->when($statusTab === 'failed', fn($q) => $q->where('result_status', 'fail'))
            ->when($statusTab === 'published', fn($q) => $q->where('is_published', true))
            ->when($statusTab === 'draft', fn($q) => $q->where('is_published', false))
            ->orderByRaw('CASE WHEN class_position IS NULL THEN 1 ELSE 0 END, class_position ASC')
            ->latest('id');

        $results = $resultsQuery->paginate(50)->withQueryString();

        $workflow = null;
        if ($request->exam_id && $request->class_id) {
            $marksBase = Mark::where('exam_id', $request->exam_id)->where('class_id', $request->class_id);
            $marksCount = (clone $marksBase)->count();
            $verifiedMarksCount = (clone $marksBase)->whereNotNull('verified_at')->count();
            $generatedCount = Result::where('exam_id', $request->exam_id)->where('class_id', $request->class_id)->count();
            $classPublishedCount = Result::where('exam_id', $request->exam_id)->where('class_id', $request->class_id)->where('is_published', true)->count();

            $workflow = [
                'marks_count' => $marksCount,
                'verified_marks_count' => $verifiedMarksCount,
                'generated_count' => $generatedCount,
                'published_count' => $classPublishedCount,
            ];
        }

        return Inertia::render('Exams/Results/Index', [
            'results' => $results,
            'filters' => $request->only(['exam_id', 'class_id', 'section_id', 'search', 'status_tab', 'student_id']),
            'exams' => Exam::orderByDesc('start_date')->get(),
            'classes' => SchoolClass::where('status', 'active')->get(),
            'sections' => Section::where('status', 'active')->orderBy('name')->get(['id', 'name', 'class_id']),
            'stats' => [
                'total' => $totalCount,
                'passed' => $passedCount,
                'failed' => $failedCount,
                'published' => $publishedCount,
                'draft' => $draftCount,
                'avg_percentage' => $avgPercentage,
            ],
            'workflow' => $workflow,
        ]);
    }

    public function generate(Request $request)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'class_id' => 'required|string',
        ]);

        try {
            if ($validated['class_id'] === 'all') {
                $exam = Exam::with('classes')->findOrFail($validated['exam_id']);
                $classIds = $exam->classes->pluck('id');
                if ($classIds->isEmpty()) {
                    $classIds = SchoolClass::where('status', 'active')->pluck('id');
                }

                $totalGenerated = 0;
                $classesProcessed = 0;
                $errors = [];

                foreach ($classIds as $cid) {
                    $hasMarks = Mark::where('exam_id', $exam->id)->where('class_id', $cid)->exists();
                    if (! $hasMarks) {
                        continue;
                    }
                    $outcome = $this->calculationService->generate((int) $exam->id, (int) $cid);
                    if ($outcome['success']) {
                        $totalGenerated += (int) ($outcome['count'] ?? 0);
                        $classesProcessed++;
                    } else {
                        $errors[] = $outcome['message'];
                    }
                }

                if ($classesProcessed === 0) {
                    return back()->with('error', $errors[0] ?? 'No student marks found across classes for this exam.');
                }

                logActivity('create', "Generated results for all classes ({$classesProcessed} classes, {$totalGenerated} students) in exam ID: {$exam->id}", Result::class);

                $msg = "Results generated for {$totalGenerated} students across {$classesProcessed} class(es).";
                if (! empty($errors)) {
                    $msg .= ' Note: ' . $errors[0];
                }

                return back()->with('success', $msg);
            }

            if (! SchoolClass::where('id', $validated['class_id'])->exists()) {
                return back()->with('error', 'Selected class not found.');
            }

            $outcome = $this->calculationService->generate(
                (int) $validated['exam_id'],
                (int) $validated['class_id']
            );

            if (! $outcome['success']) {
                return back()->with('error', $outcome['message']);
            }

            logActivity('create', "Generated results for exam ID: {$validated['exam_id']} and class ID: {$validated['class_id']}", Result::class);

            return back()->with('success', $outcome['message']);
        } catch (\Exception $e) {
            return back()->with('error', 'Failed to generate results: ' . $e->getMessage());
        }
    }

    public function publish(Request $request)
    {
        $this->authorize('manage_exams');

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'class_id' => 'required|string',
        ]);

        if ($validated['class_id'] !== 'all' && ! SchoolClass::where('id', $validated['class_id'])->exists()) {
            return back()->with('error', 'Selected class not found.');
        }

        Result::where('exam_id', $validated['exam_id'])
            ->when($validated['class_id'] !== 'all', fn ($q) => $q->where('class_id', $validated['class_id']))
            ->update(['is_published' => true]);

        Exam::where('id', $validated['exam_id'])->update(['marks_locked' => true]);

        logActivity('update', "Published exam results for exam ID {$validated['exam_id']} (class: {$validated['class_id']})", Result::class);

        return back()->with('success', 'Results published successfully. Students and parents can now view their marksheet.');
    }

    public function unpublish(Request $request)
    {
        $this->authorize('manage_exams');

        if ($request->filled('result_ids')) {
            $validated = $request->validate([
                'result_ids' => 'required|array|min:1',
                'result_ids.*' => 'integer|exists:results,id',
            ]);

            $affectedExamIds = Result::query()
                ->whereIn('id', $validated['result_ids'])
                ->distinct()
                ->pluck('exam_id');

            $count = Result::query()
                ->whereIn('id', $validated['result_ids'])
                ->where('is_published', true)
                ->update(['is_published' => false]);

            foreach ($affectedExamIds as $affectedExamId) {
                $this->unlockExamIfNoPublishedResults((int) $affectedExamId);
            }

            logActivity('update', "Unpublished {$count} selected result(s)", Result::class);

            return back()->with('success', "{$count} selected result(s) reverted to draft.");
        }

        if ($request->filled('result_id')) {
            $validated = $request->validate([
                'result_id' => 'required|exists:results,id',
            ]);

            $result = Result::findOrFail($validated['result_id']);
            $result->update(['is_published' => false]);

            $this->unlockExamIfNoPublishedResults((int) $result->exam_id);

            logActivity('update', "Unpublished result ID {$result->id} for exam ID {$result->exam_id}", Result::class, $result->id);

            return back()->with('success', 'Result reverted to draft.');
        }

        $validated = $request->validate([
            'exam_id' => 'required|string',
            'class_id' => 'required|string',
        ]);

        if ($validated['exam_id'] !== 'all' && ! Exam::where('id', $validated['exam_id'])->exists()) {
            return back()->with('error', 'Selected examination not found.');
        }

        if ($validated['class_id'] !== 'all' && ! SchoolClass::where('id', $validated['class_id'])->exists()) {
            return back()->with('error', 'Selected class not found.');
        }

        $affectedExamIds = Result::query()
            ->where('is_published', true)
            ->when($validated['exam_id'] !== 'all', fn ($q) => $q->where('exam_id', $validated['exam_id']))
            ->when($validated['class_id'] !== 'all', fn ($q) => $q->where('class_id', $validated['class_id']))
            ->distinct()
            ->pluck('exam_id');

        Result::query()
            ->where('is_published', true)
            ->when($validated['exam_id'] !== 'all', fn ($q) => $q->where('exam_id', $validated['exam_id']))
            ->when($validated['class_id'] !== 'all', fn ($q) => $q->where('class_id', $validated['class_id']))
            ->update(['is_published' => false]);

        if ($validated['exam_id'] !== 'all') {
            $affectedExamIds = $affectedExamIds->push((int) $validated['exam_id'])->unique();
        }

        foreach ($affectedExamIds as $affectedExamId) {
            $this->unlockExamIfNoPublishedResults((int) $affectedExamId);
        }

        logActivity('update', "Unpublished exam results for exam: {$validated['exam_id']} (class: {$validated['class_id']})", Result::class);

        return back()->with('success', 'Results reverted to draft. Marks can now be updated if needed.');
    }

    private function unlockExamIfNoPublishedResults(int $examId): void
    {
        $stillPublished = Result::where('exam_id', $examId)
            ->where('is_published', true)
            ->exists();

        if (! $stillPublished) {
            Exam::where('id', $examId)->update([
                'marks_locked' => false,
                'is_published' => false,
                'published_at' => null,
            ]);
        }
    }

    public function show(Result $result)
    {
        $this->authorize('view_students');

        $result->load([
            'student.user',
            'student.section',
            'exam',
            'schoolClass',
            'student.marks' => fn($q) => $q->where('exam_id', $result->exam_id)->with('subject')
        ]);

        return Inertia::render('Exams/Results/Show', [
            'result' => $result,
        ]);
    }

    public function tabulation(Request $request)
    {
        $this->authorize('manage_exams');

        $examId = $request->input('exam_id');
        $classId = $request->input('class_id');
        $sectionId = $request->input('section_id');
        $sortBy = $request->input('sort_by') === 'roll' ? 'roll' : 'rank';

        $exams = Exam::orderBy('created_at', 'desc')->get();
        $classes = SchoolClass::where('status', 'active')->with('sections')->get();

        // If not specified, default to first available
        if (!$examId && $exams->isNotEmpty()) {
            $examId = $exams->first()->id;
        }
        if (!$classId && $classes->isNotEmpty()) {
            $classId = $classes->first()->id;
        }

        $tabulationData = null;
        if ($examId && $classId) {
            $tabulationData = $this->calculationService->getTabulationData(
                (int) $examId,
                (int) $classId,
                $sectionId ? (int) $sectionId : null,
                $sortBy
            );
        }

        return Inertia::render('Exams/Results/Tabulation', [
            'exams' => $exams,
            'classes' => $classes,
            'filters' => [
                'exam_id' => (string) $examId,
                'class_id' => (string) $classId,
                'section_id' => (string) $sectionId,
                'sort_by' => $sortBy,
            ],
            'tabulation' => $tabulationData,
        ]);
    }

    public function printTabulation(Request $request)
    {
        $this->authorize('manage_exams');

        $examId = (int) $request->input('exam_id');
        $classId = (int) $request->input('class_id');
        $sectionId = $request->input('section_id') ? (int) $request->input('section_id') : null;
        $sortBy = $request->input('sort_by') === 'roll' ? 'roll' : 'rank';

        if (!$examId || !$classId) {
            abort(404, 'Exam and Class must be specified.');
        }

        $tabulationData = $this->calculationService->getTabulationData($examId, $classId, $sectionId, $sortBy);

        $schoolName = Setting::get('school_name', config('app.name', 'Porua School'));
        $schoolAddress = Setting::get('school_address', '');
        $schoolPhone = Setting::get('school_phone', '');
        $schoolEmail = Setting::get('school_email', '');
        $schoolLogo = Setting::get('school_logo', '');

        return view('exams.tabulation-print', array_merge($tabulationData, [
            'schoolName' => $schoolName,
            'schoolAddress' => $schoolAddress,
            'schoolPhone' => $schoolPhone,
            'schoolEmail' => $schoolEmail,
            'schoolLogo' => $schoolLogo,
        ]));
    }

    public function printMarksheet(Result $result)
    {
        // Allow student, parent, or staff with permission to view
        $user = auth()->user();
        if ($user->hasRole('Student')) {
            $student = \App\Models\Student::where('user_id', $user->id)->first();
            if (!$student || $student->id !== $result->student_id || !$result->is_published) {
                abort(403, 'Unauthorized access to marksheet.');
            }
        } elseif ($user->hasRole('Parent')) {
            $parent = \App\Models\StudentParent::where('user_id', $user->id)->first();
            if (!$parent || $result->student->parent_id !== $parent->id || !$result->is_published) {
                abort(403, 'Unauthorized access to marksheet.');
            }
        } else {
            $this->authorize('view_students');
        }

        $result->load([
            'student.user',
            'student.schoolClass',
            'student.section.teacher.user',
            'exam.academicYear',
            'schoolClass',
            'student.marks' => fn($q) => $q->where('exam_id', $result->exam_id)->with('subject')
        ]);

        $student = $result->student;
        $yearId = $result->exam?->academic_year_id ? (int) $result->exam->academic_year_id : null;
        if ($yearId) {
            $session = StudentSession::query()
                ->with('section.teacher.user')
                ->where('student_id', $student->id)
                ->where('academic_year_id', $yearId)
                ->first();

            if ($session) {
                if ($session->section_id !== null) {
                    $student->setAttribute('section_id', $session->section_id);
                }
                if ($session->roll_number !== null) {
                    $student->setAttribute('roll_number', $session->roll_number);
                }
                if ($session->relationLoaded('section') && $session->section) {
                    $student->setRelation('section', $session->section);
                }
            }
        }
        $marks = $student->marks->sortBy(fn ($mark) => $mark->subject->name ?? '')->values();

        $highest = Mark::query()
            ->where('exam_id', $result->exam_id)
            ->where('class_id', $result->class_id)
            ->where('is_absent', false)
            ->selectRaw('subject_id, MAX(obtained_marks) as highest')
            ->groupBy('subject_id')
            ->pluck('highest', 'subject_id');

        $attendance = ['days' => 0, 'attended' => 0, 'percent' => null];
        if ($yearId) {
            $rows = StudentAttendance::query()
                ->where('student_id', $student->id)
                ->whereNotIn('status', ['weekend', 'holiday'])
                ->where('academic_year_id', $yearId);
            $days = (clone $rows)->count();
            $attended = (clone $rows)->whereIn('status', ['present', 'late', 'half_day'])->count();
            $attendance = [
                'days' => $days,
                'attended' => $attended,
                'percent' => $days > 0 ? round(($attended / $days) * 100, 2) : null,
            ];
        }

        $logo = Setting::get('school_logo', '');
        if ($logo) {
            if (str_starts_with($logo, 'http')) {
                $logoUrl = $logo;
            } elseif (file_exists(public_path('storage/' . $logo))) {
                $logoUrl = '/storage/' . ltrim($logo, '/');
            } elseif (file_exists(storage_path('app/public/' . $logo))) {
                $fullLogoPath = storage_path('app/public/' . $logo);
                $mime = mime_content_type($fullLogoPath) ?: 'image/png';
                $logoUrl = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($fullLogoPath));
            } else {
                $logoUrl = '/logo.png';
            }
        } else {
            $logoUrl = '/logo.png';
        }

        $classTeacher = $student->section?->teacher?->user?->name
            ?? $student->section?->teacher?->full_name;

        return view('exams.marksheet-print', [
            'result' => $result,
            'student' => $student,
            'marks' => $marks,
            'highest' => $highest,
            'attendance' => $attendance,
            'classTeacher' => $classTeacher,
            'gradeSettings' => GradeSetting::scaleForYear($yearId),
            'schoolName' => Setting::get('school_name', config('app.name', 'Porua School')),
            'schoolAddress' => Setting::get('school_address', ''),
            'schoolPhone' => Setting::get('school_phone', ''),
            'schoolEmail' => Setting::get('school_email', ''),
            'schoolWebsite' => Setting::get('school_website', ''),
            'schoolCode' => Setting::get('school_code', ''),
            'establishedYear' => Setting::get('established_year', ''),
            'schoolLogo' => $logoUrl,
        ]);
    }

    public function destroy(Result $result)
    {
        $this->authorize('manage_exams');

        $result->delete();

        logActivity('delete', "Deleted result", Result::class, $result->id);

        return back()->with('success', 'Result deleted successfully');
    }
}
