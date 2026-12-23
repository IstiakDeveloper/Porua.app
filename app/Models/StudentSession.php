<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class StudentSession extends Model
{
    protected $fillable = [
        'student_id',
        'academic_year_id',
        'class_id',
        'section_id',
        'roll_number',
        'status',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public static function syncPlacement(Student $student): void
    {
        if (! $student->academic_year_id || ! $student->class_id) {
            return;
        }

        static::updateOrCreate(
            [
                'student_id' => $student->id,
                'academic_year_id' => $student->academic_year_id,
            ],
            [
                'class_id' => $student->class_id,
                'section_id' => $student->section_id,
                'roll_number' => $student->roll_number,
                'status' => $student->status === 'passed' ? 'passed_out' : 'enrolled',
            ]
        );
    }

    /**
     * Resolve students enrolled in a class (and optional section) for an exam's academic year.
     * Preserves historical section and roll_number from student_sessions after promotion.
     *
     * @param  array<int|string, mixed>  $with
     * @return \Illuminate\Support\Collection<int, \App\Models\Student>
     */
    public static function resolveForExamClass(Exam $exam, int $classId, ?int $sectionId = null, array $with = []): Collection
    {
        $yearId = $exam->academic_year_id ? (int) $exam->academic_year_id : null;
        $examDate = $exam->end_date ?? $exam->start_date;

        $promotionsFromExam = collect();
        $promotedIntoClassIds = collect();
        $promotedFromThisClassIds = collect();

        if (Schema::hasTable('student_promotions')) {
            $promotionsQuery = StudentPromotion::query()
                ->with('fromSection')
                ->whereIn('status', ['promoted', 'passed_out']);

            if ($yearId || $examDate) {
                $promotionsQuery->where(function ($q) use ($yearId, $examDate) {
                    if ($yearId) {
                        $q->where('from_academic_year_id', $yearId);
                    }
                    if ($examDate) {
                        $method = $yearId ? 'orWhereDate' : 'whereDate';
                        $q->{$method}('promotion_date', '>=', $examDate->toDateString());
                    }
                });

                $promotionsFromExam = $promotionsQuery->get()->keyBy('student_id');
            } else {
                // When exam has neither academic_year_id nor dates, exclude students promoted into $classId
                // unless they already have marks/results recorded in $classId for this exam.
                $promotedIntoClassIds = StudentPromotion::query()
                    ->whereIn('status', ['promoted', 'passed_out'])
                    ->where('to_class_id', $classId)
                    ->where('from_class_id', '!=', $classId)
                    ->pluck('student_id');
            }

            if ($promotionsFromExam->isNotEmpty()) {
                $promotedIntoClassIds = $promotionsFromExam
                    ->filter(fn (StudentPromotion $p) => (int) $p->to_class_id === $classId && (int) $p->from_class_id !== $classId)
                    ->keys();

                $promotedFromThisClassIds = $promotionsFromExam
                    ->filter(function (StudentPromotion $p) use ($classId, $sectionId) {
                        if ((int) $p->from_class_id !== $classId) {
                            return false;
                        }
                        if ($sectionId && $p->from_section_id !== null && (int) $p->from_section_id !== $sectionId) {
                            return false;
                        }
                        return true;
                    })
                    ->keys();
            }
        }

        $sessionMap = collect();
        if ($yearId) {
            $sessionMap = static::query()
                ->where('academic_year_id', $yearId)
                ->where('class_id', $classId)
                ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                ->with('section')
                ->get()
                ->keyBy('student_id');
        }

        $currentIds = Student::query()
            ->where('class_id', $classId)
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->where('status', 'active')
            ->pluck('id');

        $recordedMarkIds = Mark::query()
            ->where('exam_id', $exam->id)
            ->where('class_id', $classId)
            ->distinct()
            ->pluck('student_id');

        $recordedResultIds = Result::query()
            ->where('exam_id', $exam->id)
            ->where('class_id', $classId)
            ->distinct()
            ->pluck('student_id');

        $recordedIds = $recordedMarkIds->merge($recordedResultIds)->unique()->values();
        if ($sectionId && $recordedIds->isNotEmpty()) {
            $sessionOtherSectionIds = $yearId
                ? static::query()
                    ->where('academic_year_id', $yearId)
                    ->where('class_id', $classId)
                    ->whereIn('student_id', $recordedIds)
                    ->where('section_id', '!=', $sectionId)
                    ->pluck('student_id')
                : collect();

            $matchingSectionIds = Student::query()
                ->whereIn('id', $recordedIds->diff($sessionOtherSectionIds))
                ->where('section_id', $sectionId)
                ->pluck('id');
            $recordedIds = $recordedIds->intersect($matchingSectionIds)->values();
        }

        // Exclude students whose marks/results for this exam belong to another class (e.g. promoted students).
        $otherClassIds = Mark::query()
            ->where('exam_id', $exam->id)
            ->where('class_id', '!=', $classId)
            ->distinct()
            ->pluck('student_id')
            ->merge(
                Result::query()
                    ->where('exam_id', $exam->id)
                    ->where('class_id', '!=', $classId)
                    ->distinct()
                    ->pluck('student_id')
            )
            ->unique();

        $excludePromoted = $promotionsFromExam->isNotEmpty()
            ? $promotedIntoClassIds
            : $promotedIntoClassIds->diff($recordedIds);

        $studentIds = $sessionMap->keys()
            ->merge($promotedFromThisClassIds)
            ->merge($recordedIds)
            ->merge($currentIds->diff($otherClassIds))
            ->diff($excludePromoted)
            ->unique()
            ->values();

        if ($studentIds->isEmpty()) {
            return collect();
        }

        $students = Student::with($with)
            ->whereIn('id', $studentIds)
            ->get();

        foreach ($students as $student) {
            $promotion = $promotionsFromExam->get($student->id);
            if ($promotion && (int) $promotion->from_class_id === $classId) {
                $student->setAttribute('class_id', $promotion->from_class_id);
                if ($promotion->from_section_id !== null) {
                    $student->setAttribute('section_id', $promotion->from_section_id);
                }
                if ($promotion->from_roll !== null) {
                    $student->setAttribute('roll_number', $promotion->from_roll);
                }
                if ($promotion->relationLoaded('fromSection') && $promotion->fromSection) {
                    $student->setRelation('section', $promotion->fromSection);
                }
            }

            $session = $sessionMap->get($student->id);
            if (! $session) {
                continue;
            }

            $student->setAttribute('class_id', $session->class_id);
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

        return $students->sortBy(function (Student $student) {
            $roll = $student->roll_number;

            return [is_numeric($roll) ? (int) $roll : PHP_INT_MAX, (string) $roll, $student->id];
        })->values();
    }
}
