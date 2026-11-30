<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\MarkAudit;
use App\Models\Result;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class MarkGuard
{
    public function __construct(private ?ExamStatusService $statuses = null)
    {
        $this->statuses ??= new ExamStatusService();
    }

    /**
     * Ensure marks can only be entered once the exam (and subject paper) has started.
     */
    public function assertEntryWindowOpen(
        int $examId,
        int $classId,
        int $subjectId,
        ?CarbonInterface $referenceDate = null
    ): void {
        $exam = Exam::findOrFail($examId);
        $today = $referenceDate ?? today();

        $effectiveStatus = $exam->start_date && $exam->end_date
            ? $this->statuses->resolveStatus($exam->start_date, $exam->end_date, $exam->status, $today)
            : $exam->status;

        if ($effectiveStatus === 'cancelled') {
            throw ValidationException::withMessages([
                'exam_id' => 'Marks cannot be entered for a cancelled exam.',
            ]);
        }

        if ($effectiveStatus === 'upcoming') {
            throw ValidationException::withMessages([
                'exam_id' => 'Marks cannot be entered before the exam starts.',
            ]);
        }

        $schedule = ExamSchedule::query()
            ->where('exam_id', $examId)
            ->where('class_id', $classId)
            ->where('subject_id', $subjectId)
            ->first();

        if ($schedule && $schedule->exam_date && $schedule->exam_date->toDateString() > $today->toDateString()) {
            throw ValidationException::withMessages([
                'subject_id' => 'Marks for this subject can only be entered on or after its scheduled date (' . $schedule->exam_date->format('d M Y') . ').',
            ]);
        }
    }
    public function assertEditable(int $examId, int $studentId, int $subjectId): void
    {
        $published = Result::query()
            ->where('exam_id', $examId)
            ->where('student_id', $studentId)
            ->where('is_published', true)
            ->exists();

        if (! $published) {
            return;
        }

        $open = Mark::query()
            ->where('exam_id', $examId)
            ->where('student_id', $studentId)
            ->where('subject_id', $subjectId)
            ->where('recheck_open', true)
            ->exists();

        if ($open) {
            return;
        }

        throw ValidationException::withMessages([
            'marks' => 'Published marks stay locked. Approve a recheck before editing this subject.',
        ]);
    }

    public function audit(?Mark $mark, int $examId, int $studentId, ?int $subjectId, string $action, ?array $before, ?array $after): void
    {
        MarkAudit::create([
            'mark_id' => $mark?->id,
            'exam_id' => $examId,
            'student_id' => $studentId,
            'subject_id' => $subjectId,
            'user_id' => auth()->id(),
            'action' => $action,
            'before' => $before,
            'after' => $after,
        ]);
    }

    public function snapshot(?Mark $mark): ?array
    {
        if (! $mark) {
            return null;
        }

        return $mark->only([
            'theory_marks',
            'practical_marks',
            'obtained_marks',
            'total_marks',
            'grade',
            'grade_point',
            'is_absent',
            'verified_by',
            'recheck_open',
        ]);
    }
}
