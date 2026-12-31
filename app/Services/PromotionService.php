<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\FeeCollection;
use App\Models\FeeStructure;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentPromotion;
use App\Models\StudentSession;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PromotionService
{
    public function preview(array $filters): array
    {
        $yearId = (int) $filters['academic_year_id'];
        $classId = ! empty($filters['class_id']) ? (int) $filters['class_id'] : null;
        $sectionId = ! empty($filters['section_id']) ? (int) $filters['section_id'] : null;
        $toYearId = (int) $filters['to_academic_year_id'];

        $activeClasses = SchoolClass::with('sections')->where('status', 'active')->get();
        $sourceClass = $classId ? $activeClasses->firstWhere('id', $classId) : null;

        if ($classId && ! $sourceClass) {
            throw ValidationException::withMessages([
                'class_id' => 'The selected class is not active.',
            ]);
        }

        if ($sourceClass && $sectionId && ! $sourceClass->sections->contains('id', $sectionId)) {
            throw ValidationException::withMessages([
                'section_id' => 'The selected section does not belong to this class.',
            ]);
        }

        $students = Student::query()
            ->with(['schoolClass.sections', 'section'])
            ->where('academic_year_id', $yearId)
            ->where('status', 'active')
            ->when($classId, fn ($query) => $query->where('class_id', $classId))
            ->when($sectionId, fn ($query) => $query->where('section_id', $sectionId))
            ->get()
            ->sortBy(fn (Student $student) => sprintf(
                '%05d-%s-%s-%s',
                $student->schoolClass?->numeric_value ?? 0,
                $student->section?->name ?? '',
                $student->first_name,
                $student->last_name
            ))
            ->values();

        $studentIds = $students->pluck('id');
        $alreadyPromoted = StudentPromotion::query()
            ->where('from_academic_year_id', $yearId)
            ->whereIn('student_id', $studentIds)
            ->pluck('student_id')
            ->flip();

        $results = $this->latestResults($yearId, $studentIds);
        $nextClasses = [];

        $payload = $students->map(function (Student $student) use ($alreadyPromoted, $results, $activeClasses, &$nextClasses) {
            $source = $activeClasses->firstWhere('id', $student->class_id) ?? $student->schoolClass;
            $nextClass = $source ? $this->nextClassFrom($activeClasses, $source) : null;
            $defaultSection = $this->defaultTargetSection($nextClass, $student->section?->name);
            $result = $results->get($student->id);

            if ($nextClass) {
                $nextClasses[$nextClass->id] = $nextClass;
            }

            return [
                'id' => $student->id,
                'admission_number' => $student->admission_number,
                'roll_number' => $student->roll_number,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'photo_url' => $student->photo_url,
                'class_id' => $student->class_id,
                'class_name' => $student->schoolClass?->name,
                'section_id' => $student->section_id,
                'section_name' => $student->section?->name,
                'next_class_id' => $nextClass?->id,
                'next_class_name' => $nextClass?->name,
                'default_section_id' => $defaultSection?->id,
                'result_status' => $result?->result_status,
                'result_summary' => $this->resultSummary($result),
                'gpa' => $result ? (float) $result->gpa : null,
                'obtained_marks' => $result ? (float) $result->obtained_marks : null,
                'already_promoted' => $alreadyPromoted->has($student->id),
            ];
        })->values();

        $sectionIds = $activeClasses->flatMap(fn (SchoolClass $class) => $class->sections->pluck('id'))->all();
        $takenForPreview = $this->takenRolls($toYearId, $sectionIds);
        $payload = $this->attachSuggestedRolls($payload, $takenForPreview);

        $feeClassIds = FeeStructure::query()
            ->where('academic_year_id', $toYearId)
            ->whereIn('class_id', $activeClasses->modelKeys())
            ->distinct()
            ->pluck('class_id')
            ->all();

        $singleNext = count($nextClasses) === 1 ? array_values($nextClasses)[0] : null;

        return [
            'students' => $payload,
            'next_class' => $this->classPayload($singleNext),
            'source_class' => $this->classPayload($sourceClass),
            'fee_structure_class_ids' => $feeClassIds,
            'taken_rolls' => $takenForPreview,
            'source_year_is_current' => (bool) AcademicYear::where('id', $yearId)->value('is_current'),
        ];
    }

    public function promote(array $validated, int $userId): array
    {
        $fromYearId = (int) $validated['from_academic_year_id'];
        $toYearId = (int) $validated['to_academic_year_id'];
        $fromClassId = ! empty($validated['from_class_id']) ? (int) $validated['from_class_id'] : null;
        $fromSectionId = ! empty($validated['from_section_id']) ? (int) $validated['from_section_id'] : null;
        $decisions = collect($validated['decisions']);

        if ($decisions->pluck('student_id')->unique()->count() !== $decisions->count()) {
            throw ValidationException::withMessages([
                'decisions' => 'Each student can only be included once.',
            ]);
        }

        $activeClasses = SchoolClass::with('sections')->where('status', 'active')->get();
        $students = Student::with(['user', 'section', 'schoolClass'])
            ->whereIn('id', $decisions->pluck('student_id'))
            ->get()
            ->keyBy('id');

        $existingIds = StudentPromotion::query()
            ->where('from_academic_year_id', $fromYearId)
            ->whereIn('student_id', $students->keys())
            ->pluck('student_id');

        if ($existingIds->isNotEmpty()) {
            $names = $existingIds
                ->map(fn ($id) => $students->get($id)?->full_name ?? 'Student')
                ->implode(', ');

            throw ValidationException::withMessages([
                'decisions' => "Already promoted from this academic year: {$names}.",
            ]);
        }

        $rows = $decisions->map(function (array $decision) use ($students, $fromYearId, $fromClassId, $fromSectionId, $activeClasses) {
            $student = $students->get($decision['student_id']);
            if (
                ! $student
                || (int) $student->academic_year_id !== $fromYearId
                || $student->status !== 'active'
                || ($fromClassId && (int) $student->class_id !== $fromClassId)
                || ($fromSectionId && (int) $student->section_id !== $fromSectionId)
            ) {
                throw ValidationException::withMessages([
                    'decisions' => 'Every selected student must still be active in the chosen session.',
                ]);
            }

            $sourceClass = $activeClasses->firstWhere('id', $student->class_id) ?? $student->schoolClass;
            if (! $sourceClass) {
                throw ValidationException::withMessages([
                    'decisions' => "{$student->full_name} has no class to promote from.",
                ]);
            }

            $targetClass = $this->nextClassFrom($activeClasses, $sourceClass);
            if ($decision['status'] === 'promoted' && isset($decision['to_class_id'])) {
                $targetClass = $activeClasses->find((int) $decision['to_class_id']);
                if (! $targetClass || $targetClass->is($sourceClass)) {
                    throw ValidationException::withMessages([
                        'decisions' => "Choose a different active class for {$student->full_name}.",
                    ]);
                }
            }

            [$toClassId, $toSectionId] = $this->resolveDestination(
                $student,
                $decision['status'],
                isset($decision['to_section_id']) ? (int) $decision['to_section_id'] : null,
                $sourceClass,
                $targetClass
            );

            return [
                'student' => $student,
                'student_id' => $student->id,
                'status' => $decision['status'],
                'to_class_id' => $toClassId,
                'to_section_id' => $toSectionId,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
            ];
        });

        $annual = $this->latestResults($fromYearId, $rows->pluck('student_id'));
        $rows = $rows->map(function (array $row) use ($annual) {
            $result = $annual->get($row['student_id']);
            $row['result_status'] = $result?->result_status;
            $row['gpa'] = $result?->gpa;
            $row['obtained_marks'] = $result?->obtained_marks;

            return $row;
        });

        $rolls = $this->assignRolls($rows, $toYearId);
        $classIds = $rows->pluck('to_class_id')->filter()->unique();
        $missingFeeClasses = $this->missingFeeClassNames($toYearId, $classIds->all());
        $admissionFees = $this->admissionFeeStructures($toYearId, $classIds);
        $missingAdmissionClasses = SchoolClass::whereIn('id', $classIds->diff($admissionFees->keys()))->pluck('name');
        $sessionStart = AcademicYear::findOrFail($toYearId)->start_date;

        $admissionFeeCount = DB::transaction(function () use ($rows, $rolls, $validated, $fromYearId, $toYearId, $userId, $admissionFees, $sessionStart) {
            $admissionFeeCount = 0;

            foreach ($rows as $row) {
                /** @var Student $student */
                $student = $row['student'];
                $fromSession = StudentSession::firstOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_year_id' => $fromYearId,
                    ],
                    [
                        'class_id' => $student->class_id,
                        'section_id' => $student->section_id,
                        'roll_number' => $student->roll_number,
                        'status' => 'enrolled',
                    ]
                );

                if ($fromSession->roll_number === null && $student->roll_number) {
                    $fromSession->roll_number = $student->roll_number;
                }

                $fromSession->class_id = $student->class_id;
                $fromSession->section_id = $student->section_id;
                $fromSession->status = $row['status'];
                $fromSession->save();

                $toRoll = $rolls[$student->id] ?? null;

                $promotion = StudentPromotion::create([
                    'student_id' => $student->id,
                    'from_academic_year_id' => $fromYearId,
                    'to_academic_year_id' => $toYearId,
                    'from_class_id' => $student->class_id,
                    'to_class_id' => $row['to_class_id'],
                    'from_section_id' => $student->section_id,
                    'to_section_id' => $row['to_section_id'],
                    'promotion_date' => $validated['promotion_date'],
                    'from_roll' => $fromSession->roll_number,
                    'to_roll' => $toRoll,
                    'status' => $row['status'],
                    'remarks' => $validated['remarks'] ?? null,
                    'promoted_by' => $userId,
                ]);

                if ($row['status'] === 'passed_out') {
                    $student->update([
                        'status' => 'passed',
                        'status_changed_at' => $validated['promotion_date'],
                        'status_reason' => ($validated['remarks'] ?? null) ?: 'Passed out',
                    ]);
                } else {
                    $student->update([
                        'monthly_fee' => $student->monthlyFeeAfterMove($row['to_class_id'], $toYearId),
                        'academic_year_id' => $toYearId,
                        'class_id' => $row['to_class_id'],
                        'section_id' => $row['to_section_id'],
                        'roll_number' => $toRoll,
                        'status' => 'active',
                    ]);
                }

                StudentSession::syncPlacement($student->fresh());

                $admissionFeeCount += $this->createAdmissionFees($promotion, $admissionFees, $sessionStart, $userId);

                $name = $student->user->name ?? $student->full_name;
                logActivity('create', "Recorded session decision for {$name}: {$row['status']}", StudentPromotion::class, $promotion->id);
            }

            return $admissionFeeCount;
        });

        return [
            'count' => $rows->count(),
            'missing_fee_classes' => $missingFeeClasses,
            'admission_fee_count' => $admissionFeeCount,
            'missing_admission_classes' => $missingAdmissionClasses->all(),
        ];
    }

    public function generateRepeatAdmissionFees(AcademicYear $year, int $userId): array
    {
        return DB::transaction(function () use ($year, $userId) {
            $promotions = StudentPromotion::where('to_academic_year_id', $year->id)
                ->whereIn('status', ['detained', 'repeat_parent_request'])
                ->whereColumn('from_class_id', 'to_class_id')
                ->whereHas('student')
                ->orderBy('student_id')
                ->lockForUpdate()
                ->get();
            $classIds = $promotions->pluck('to_class_id')->unique();
            $structures = $this->admissionFeeStructures($year->id, $classIds);
            $count = 0;
            foreach ($promotions as $promotion) {
                $count += $this->createAdmissionFees($promotion, $structures, $year->start_date, $userId, preserveVoidedFees: true);
            }

            return [
                'count' => $count,
                'missing_classes' => SchoolClass::whereIn('id', $classIds->diff($structures->keys()))->pluck('name')->all(),
            ];
        }, 3);
    }

    private function admissionFeeStructures(int $yearId, Collection $classIds): Collection
    {
        return FeeStructure::where('academic_year_id', $yearId)
            ->whereIn('class_id', $classIds)
            ->whereHas('feeType', fn ($query) => $query->active()
                ->where('frequency', '!=', 'monthly')
                ->whereRaw('LOWER(name) LIKE ?', ['%admission%']))
            ->orderBy('id')->get()->groupBy('class_id');
    }

    private function createAdmissionFees(StudentPromotion $promotion, Collection $structures, Carbon $sessionStart, int $userId, bool $preserveVoidedFees = false): int
    {
        $count = 0;
        foreach ($structures->get($promotion->to_class_id, []) as $structure) {
            $created = FeeCollection::createPendingForSessionIfAbsent([
                'receipt_number' => 'FEE-PROMOTION-'.$promotion->id.'-'.$structure->fee_type_id,
                'student_id' => $promotion->student_id,
                'fee_type_id' => $structure->fee_type_id,
                'academic_year_id' => $promotion->to_academic_year_id,
                'class_id' => $promotion->to_class_id,
                'section_id' => $promotion->to_section_id,
                'roll_number' => $promotion->to_roll,
                'student_promotion_id' => $promotion->id,
                'amount' => $structure->amount,
                'total_amount' => $structure->amount,
                'paid_amount' => 0,
                'payment_date' => $structure->due_date ?? $promotion->promotion_date->max($sessionStart),
                'status' => 'pending',
                'remarks' => 'Admission fee for the new academic session',
                'collected_by' => $userId,
            ], $preserveVoidedFees);
            $count += (int) $created;
        }

        return $count;
    }

    public function revert(StudentPromotion $promotion): void
    {
        $student = $promotion->student()->withTrashed()->first();
        if (! $student) {
            throw ValidationException::withMessages([
                'promotion' => 'This student record no longer exists.',
            ]);
        }

        DB::transaction(function () use ($promotion, $student) {
            $student = Student::withTrashed()->lockForUpdate()->findOrFail($student->id);
            $targetFees = FeeCollection::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $promotion->to_academic_year_id)
                ->excludeCancelled()
                ->lockForUpdate()
                ->get();
            $canCancel = fn (FeeCollection $fee) => (int) $fee->student_promotion_id === $promotion->id
                && in_array($fee->status, ['pending', 'overdue'], true)
                && (float) $fee->paid_amount === 0.0
                && $fee->accounting_transaction_id === null;
            $hasAttendance = StudentAttendance::withoutGlobalScope('visible')
                ->where('student_id', $student->id)
                ->where('academic_year_id', $promotion->to_academic_year_id)
                ->exists();

            if ($hasAttendance || $targetFees->reject($canCancel)->isNotEmpty()) {
                $yearName = AcademicYear::where('id', $promotion->to_academic_year_id)->value('name') ?? 'the target year';

                throw ValidationException::withMessages([
                    'promotion' => "Cannot revert {$student->full_name}. Attendance or fees already exist in {$yearName}.",
                ]);
            }

            $fromSession = StudentSession::query()
                ->where('student_id', $student->id)
                ->where('academic_year_id', $promotion->from_academic_year_id)
                ->first();

            $sectionId = $promotion->from_section_id ?: $fromSession?->section_id ?: $student->section_id;
            if (! $sectionId) {
                throw ValidationException::withMessages([
                    'promotion' => 'Cannot revert because the previous section is missing.',
                ]);
            }

            $student->update([
                'monthly_fee' => $student->monthlyFeeAfterMove($promotion->from_class_id, $promotion->from_academic_year_id),
                'academic_year_id' => $promotion->from_academic_year_id,
                'class_id' => $promotion->from_class_id,
                'section_id' => $sectionId,
                'roll_number' => $promotion->from_roll ?? $fromSession?->roll_number ?? $student->roll_number,
                'status' => 'active',
                'status_changed_at' => $promotion->status === 'passed_out' ? now() : $student->status_changed_at,
                'status_reason' => $promotion->status === 'passed_out' ? null : $student->status_reason,
            ]);

            if (
                $promotion->status !== 'passed_out'
                && (int) $promotion->to_academic_year_id !== (int) $promotion->from_academic_year_id
            ) {
                StudentSession::query()
                    ->where('student_id', $student->id)
                    ->where('academic_year_id', $promotion->to_academic_year_id)
                    ->delete();
            }

            StudentSession::syncPlacement($student->fresh());

            foreach ($targetFees as $fee) {
                $fee->update(['status' => 'cancelled']);
            }

            $name = $student->user->name ?? $student->full_name;
            $promotionId = $promotion->id;
            $promotion->delete();

            logActivity('delete', "Reverted promotion for student: {$name}", StudentPromotion::class, $promotionId);
        });
    }

    /**
     * @param  Collection<int, array{student_id: int, status: string, to_section_id: int|null, first_name: string, last_name: string}>  $rows
     * @return array<int, string>
     */
    public function assignRolls(Collection $rows, int $toYearId): array
    {
        $moving = $rows->filter(fn (array $row) => $row['status'] !== 'passed_out' && $row['to_section_id']);
        $taken = $this->takenRolls($toYearId, $moving->pluck('to_section_id')->unique()->filter()->all());
        $rolls = [];

        foreach ($moving->groupBy('to_section_id') as $sectionId => $group) {
            $used = array_fill_keys($taken[(int) $sectionId] ?? [], true);
            $sorted = $group->sort($this->meritComparator())->values();

            $number = 1;
            foreach ($sorted as $row) {
                while (isset($used[$number])) {
                    $number++;
                }
                $rolls[$row['student_id']] = (string) $number;
                $used[$number] = true;
                $number++;
            }
        }

        return $rolls;
    }

    /**
     * @param  array<int, array<int, int>>  $taken
     */
    private function attachSuggestedRolls(Collection $students, array $taken): Collection
    {
        $withRoll = [];

        foreach ($students->groupBy(fn (array $student) => $student['default_section_id'] ?: 0) as $sectionId => $group) {
            if (! $sectionId) {
                foreach ($group as $student) {
                    $student['suggested_roll'] = null;
                    $withRoll[$student['id']] = $student;
                }
                continue;
            }

            $used = array_fill_keys($taken[(int) $sectionId] ?? [], true);
            $number = 1;
            $sorted = $group
                ->reject(fn (array $student) => (bool) ($student['already_promoted'] ?? false))
                ->sort($this->meritComparator())
                ->values();

            foreach ($group as $student) {
                if ($student['already_promoted'] ?? false) {
                    $student['suggested_roll'] = null;
                    $withRoll[$student['id']] = $student;
                }
            }

            foreach ($sorted as $student) {
                while (isset($used[$number])) {
                    $number++;
                }
                $student['suggested_roll'] = (string) $number;
                $used[$number] = true;
                $number++;
                $withRoll[$student['id']] = $student;
            }
        }

        return $students->map(fn (array $student) => $withRoll[$student['id']] ?? $student)->values();
    }

    private function meritComparator(): \Closure
    {
        return function (array $a, array $b) {
            $weight = ['pass' => 3, 'fail' => 2, 'absent' => 1];
            $left = $weight[$a['result_status'] ?? ''] ?? 0;
            $right = $weight[$b['result_status'] ?? ''] ?? 0;

            if ($left !== $right) {
                return $right <=> $left;
            }

            if (($a['result_status'] ?? '') === 'pass' && (float) ($a['gpa'] ?? 0) !== (float) ($b['gpa'] ?? 0)) {
                return ((float) $b['gpa']) <=> ((float) $a['gpa']);
            }

            if ((float) ($a['obtained_marks'] ?? 0) !== (float) ($b['obtained_marks'] ?? 0)) {
                return ((float) $b['obtained_marks']) <=> ((float) $a['obtained_marks']);
            }

            $nameA = mb_strtolower(trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')), 'UTF-8');
            $nameB = mb_strtolower(trim(($b['first_name'] ?? '').' '.($b['last_name'] ?? '')), 'UTF-8');

            return $nameA <=> $nameB;
        };
    }

    private function suggestStatus(?string $resultStatus, bool $hasNextClass): ?string
    {
        if ($resultStatus === 'fail') {
            return 'detained';
        }

        if ($resultStatus === 'pass' && $hasNextClass) {
            return 'promoted';
        }

        if ($resultStatus === 'pass') {
            return 'passed_out';
        }

        return null;
    }

    private function resultSummary(?Result $result): ?string
    {
        if (! $result) {
            return null;
        }

        $parts = array_filter([
            $result->result_status ? ucfirst($result->result_status) : null,
            $result->grade,
            $result->gpa !== null ? 'GPA '.number_format((float) $result->gpa, 2) : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private function latestResults(int $yearId, Collection $studentIds): Collection
    {
        if ($studentIds->isEmpty()) {
            return collect();
        }

        return Result::query()
            ->select('results.*')
            ->join('exams', 'exams.id', '=', 'results.exam_id')
            ->where('exams.academic_year_id', $yearId)
            ->where('exams.exam_kind', 'annual')
            ->whereNull('exams.deleted_at')
            ->where('results.is_published', true)
            ->whereIn('results.student_id', $studentIds)
            ->orderByDesc('results.id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');
    }

    private function nextClassFrom(Collection $classes, SchoolClass $class): ?SchoolClass
    {
        $classKey = fn (SchoolClass $schoolClass) => str_replace('nursary', 'nursery', Str::slug($schoolClass->name));
        $target = config('student_promotions.next_classes')[$classKey($class)] ?? null;
        if ($target !== null) {
            $matches = $classes->filter(fn (SchoolClass $candidate) => $classKey($candidate) === $target);

            return $matches->count() === 1 ? $matches->first() : null;
        }

        return $classes
            ->where('status', 'active')
            ->where('numeric_value', $class->numeric_value + 1)
            ->sortBy([
                ['order', 'asc'],
                ['id', 'asc'],
            ])
            ->first();
    }

    private function defaultTargetSection(?SchoolClass $nextClass, ?string $currentSectionName): ?Section
    {
        if (! $nextClass || $nextClass->sections->isEmpty()) {
            return null;
        }

        $matched = $currentSectionName
            ? $this->matchingSection($nextClass, $currentSectionName)
            : null;

        return $matched ?? $nextClass->sections->sortBy('id')->first();
    }

    private function matchingSection(?SchoolClass $class, string $sectionName): ?Section
    {
        if (! $class) {
            return null;
        }

        $needle = mb_strtolower(trim($sectionName), 'UTF-8');

        return $class->sections->first(
            fn (Section $section) => mb_strtolower(trim($section->name), 'UTF-8') === $needle
        );
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function resolveDestination(Student $student, string $status, ?int $sectionId, SchoolClass $sourceClass, ?SchoolClass $nextClass): array
    {
        if ($status === 'passed_out') {
            return [null, null];
        }

        if ($status === 'promoted') {
            if (! $nextClass) {
                throw ValidationException::withMessages([
                    'decisions' => "Choose a target class for {$student->full_name}.",
                ]);
            }

            $section = $nextClass->sections->firstWhere('id', $sectionId);
            if (! $section) {
                throw ValidationException::withMessages([
                    'decisions' => "Select a {$nextClass->name} section for {$student->full_name}.",
                ]);
            }

            return [$nextClass->id, $section->id];
        }

        $section = $sourceClass->sections->firstWhere('id', $sectionId);
        if (! $section) {
            throw ValidationException::withMessages([
                'decisions' => "Select a {$sourceClass->name} section for {$student->full_name}.",
            ]);
        }

        return [$sourceClass->id, $section->id];
    }

    private function classPayload(?SchoolClass $class): ?array
    {
        if (! $class) {
            return null;
        }

        return [
            'id' => $class->id,
            'name' => $class->name,
            'sections' => $class->sections->map(fn (Section $section) => [
                'id' => $section->id,
                'name' => $section->name,
            ])->values(),
        ];
    }

    /**
     * @param  array<int, int>  $sectionIds
     * @return array<int, array<int, int>>
     */
    private function takenRolls(int $yearId, array $sectionIds): array
    {
        $sectionIds = array_values(array_unique(array_map('intval', $sectionIds)));
        $map = [];
        foreach ($sectionIds as $sectionId) {
            $map[$sectionId] = [];
        }

        if ($sectionIds === []) {
            return $map;
        }

        $sessionRolls = StudentSession::query()
            ->where('academic_year_id', $yearId)
            ->whereIn('section_id', $sectionIds)
            ->whereNotNull('roll_number')
            ->get(['section_id', 'roll_number']);

        $studentRolls = Student::query()
            ->where('academic_year_id', $yearId)
            ->whereIn('section_id', $sectionIds)
            ->where('status', 'active')
            ->whereNotNull('roll_number')
            ->get(['section_id', 'roll_number']);

        foreach ($sessionRolls->concat($studentRolls) as $row) {
            $number = $this->numericRoll($row->roll_number);
            if ($number !== null) {
                $map[(int) $row->section_id][$number] = $number;
            }
        }

        foreach ($map as $sectionId => $rolls) {
            $values = array_values($rolls);
            sort($values);
            $map[$sectionId] = $values;
        }

        return $map;
    }

    private function numericRoll(?string $roll): ?int
    {
        $roll = trim((string) $roll);
        if ($roll === '' || ! ctype_digit($roll)) {
            return null;
        }

        return (int) $roll;
    }

    /**
     * @param  array<int, int>  $classIds
     * @return array<int, string>
     */
    private function missingFeeClassNames(int $yearId, array $classIds): array
    {
        if ($classIds === []) {
            return [];
        }

        $present = FeeStructure::query()
            ->where('academic_year_id', $yearId)
            ->whereIn('class_id', $classIds)
            ->pluck('class_id');

        $missingIds = collect($classIds)->diff($present);

        if ($missingIds->isEmpty()) {
            return [];
        }

        return SchoolClass::whereIn('id', $missingIds)->orderBy('numeric_value')->pluck('name')->all();
    }
}
