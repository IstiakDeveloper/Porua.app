<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\GradeSetting;
use App\Models\Mark;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentSession;
use Illuminate\Support\Facades\DB;

class ResultCalculationService
{
    /**
     * Generate or re-generate results for a given exam and class.
     *
     * @param int $examId
     * @param int $classId
     * @return array
     */
    public function generate(int $examId, int $classId): array
    {
        $exam = Exam::findOrFail($examId);
        $schoolClass = SchoolClass::findOrFail($classId);

        $unverified = Mark::where('exam_id', $examId)
            ->where('class_id', $classId)
            ->whereNull('verified_by')
            ->count();

        if ($unverified > 0) {
            return [
                'success' => false,
                'message' => $unverified.' mark rows are still unverified. Verify marks, then generate results.',
                'count' => 0,
            ];
        }

        $attendance = app(ExamYearSheetService::class);
        $minimumAttendance = ($exam->isAnnual() && (int) ($exam->min_attendance_percent ?? 0) > 0)
            ? (int) $exam->min_attendance_percent
            : null;

        // Fetch students enrolled in this class for the exam's academic year (including promoted students)
        $students = StudentSession::resolveForExamClass($exam, $classId);

        if ($students->isEmpty()) {
            return [
                'success' => false,
                'message' => 'No active students found in this class.',
                'count' => 0,
            ];
        }

        // Fetch exam schedules to know scheduled subjects and pass criteria
        $schedules = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $classId)
            ->with('subject')
            ->get()
            ->keyBy('subject_id');

        // Fetch all grade settings ordered by min_marks desc
        $gradeSettings = GradeSetting::scaleForYear($exam->academic_year_id ? (int) $exam->academic_year_id : null);

        $compiledStudents = [];

        foreach ($students as $student) {
            // Get marks for this student in this exam & class
            $marks = Mark::where('exam_id', $examId)
                ->where('class_id', $classId)
                ->where('student_id', $student->id)
                ->with('subject')
                ->get();

            if ($marks->isEmpty()) {
                continue;
            }

            $totalFullMarks = 0;
            $totalObtainedMarks = 0;
            $totalGradePoints = 0;
            $hasFailed = false;
            $allAbsent = true;
            $evaluatedCount = 0;

            foreach ($marks as $mark) {
                $subject = $mark->subject;
                $fullMarks = (float) ($mark->total_marks > 0 ? $mark->total_marks : ($subject->total_marks ?? 100));
                
                // If marked absent
                if ($mark->is_absent) {
                    $obtainedMarks = 0.0;
                    $gp = 0.0;
                    $grade = 'F';
                    $hasFailed = true;
                } else {
                    $allAbsent = false;
                    $theory = (float) ($mark->theory_marks ?? 0);
                    $practical = (float) ($mark->practical_marks ?? 0);
                    
                    // If obtained_marks is already recorded, use it; otherwise compute from theory + practical
                    $obtainedMarks = $mark->obtained_marks !== null 
                        ? (float) $mark->obtained_marks 
                        : ($theory + $practical);

                    // Pass marks: from subject pass_marks or 33% of full marks
                    $passMarks = (float) ($subject->pass_marks ?? round($fullMarks * 0.33, 2));

                    // Subject percentage
                    $subjectPercentage = $fullMarks > 0 ? ($obtainedMarks / $fullMarks) * 100 : 0;

                    if ($obtainedMarks < $passMarks) {
                        $gp = 0.0;
                        $grade = 'F';
                        $hasFailed = true;
                    } else {
                        $gradeInfo = $this->getGradeForPercentage($subjectPercentage, $gradeSettings);
                        $gp = $gradeInfo['gpa'];
                        $grade = $gradeInfo['grade'];
                    }
                }

                // Synchronize the mark record so subject-wise view is always accurate
                $mark->update([
                    'total_marks' => $fullMarks,
                    'obtained_marks' => $obtainedMarks,
                    'grade' => $grade,
                    'grade_point' => $gp,
                ]);

                $totalFullMarks += $fullMarks;
                $totalObtainedMarks += $obtainedMarks;
                $totalGradePoints += $gp;
                $evaluatedCount++;
            }

            if ($evaluatedCount === 0) {
                continue;
            }

            $overallPercentage = $totalFullMarks > 0 ? round(($totalObtainedMarks / $totalFullMarks) * 100, 2) : 0.0;

            if ($allAbsent) {
                $status = 'absent';
                $gpa = 0.00;
                $finalGrade = 'F';
                $remarks = 'Absent in all subjects';
            } elseif ($hasFailed) {
                $status = 'fail';
                $gpa = 0.00;
                $finalGrade = 'F';
                $remarks = 'Failed in one or more subjects';
            } else {
                $status = 'pass';
                $gpa = round($totalGradePoints / $evaluatedCount, 2);
                $finalGrade = $this->getGradeForGpa($gpa);
                $remarks = $this->getRemarksForGpa($gpa);
            }

            if ($minimumAttendance !== null && $exam->academic_year_id) {
                $percent = $attendance->attendancePercent($student->id, (int) $exam->academic_year_id);
                if ($percent !== null && $percent < $minimumAttendance) {
                    $status = 'fail';
                    $gpa = 0.00;
                    $finalGrade = 'F';
                    $remarks = 'Attendance '.$percent.'% is below the '.$minimumAttendance.'% annual requirement';
                }
            }

            $compiledStudents[] = [
                'student_id' => $student->id,
                'section_id' => $student->section_id,
                'roll_number' => (int) ($student->roll_number ?? 999999),
                'total_marks' => $totalFullMarks,
                'obtained_marks' => $totalObtainedMarks,
                'percentage' => $overallPercentage,
                'gpa' => $gpa,
                'grade' => $finalGrade,
                'status' => $status,
                'remarks' => $remarks,
            ];
        }

        if (empty($compiledStudents)) {
            Result::where('exam_id', $examId)
                ->where('class_id', $classId)
                ->delete();

            return [
                'success' => false,
                'message' => 'No student marks found to generate results.',
                'count' => 0,
            ];
        }

        // ==========================================
        // 1. Calculate Class Positions (Merit Order)
        // Passed students first by Obtained Marks DESC -> GPA DESC -> Roll ASC
        // Then failed/absent students by Obtained Marks DESC -> Roll ASC
        // ==========================================
        usort($compiledStudents, function ($a, $b) {
            $statusWeight = ['pass' => 3, 'fail' => 2, 'absent' => 1];
            $weightA = $statusWeight[$a['status']] ?? 0;
            $weightB = $statusWeight[$b['status']] ?? 0;

            if ($weightA !== $weightB) {
                return $weightB <=> $weightA;
            }

            if ((float) $a['obtained_marks'] !== (float) $b['obtained_marks']) {
                return (float) $b['obtained_marks'] <=> (float) $a['obtained_marks'];
            }

            if ($a['status'] === 'pass' && (float) $a['gpa'] !== (float) $b['gpa']) {
                return (float) $b['gpa'] <=> (float) $a['gpa'];
            }

            return $a['roll_number'] <=> $b['roll_number'];
        });

        foreach ($compiledStudents as $index => &$item) {
            $item['class_position'] = $index + 1;
        }
        unset($item);

        // ==========================================
        // 2. Calculate Section Positions
        // ==========================================
        $sectionGroups = [];
        foreach ($compiledStudents as $item) {
            $secId = $item['section_id'] ?? 0;
            $sectionGroups[$secId][] = $item;
        }

        $finalStudentResults = [];
        foreach ($sectionGroups as $secId => $groupStudents) {
            // Already sorted according to the merit criteria, just assign section position
            foreach ($groupStudents as $secIndex => $st) {
                $st['section_position'] = $secIndex + 1;
                $finalStudentResults[$st['student_id']] = $st;
            }
        }

        // ==========================================
        // 3. Save to Database in Transaction
        // ==========================================
        DB::beginTransaction();
        try {
            // Remove stale results in this exam/class for students who no longer belong to this class
            // (e.g. promoted students previously generated under their new class).
            Result::where('exam_id', $examId)
                ->where('class_id', $classId)
                ->whereNotIn('student_id', array_keys($finalStudentResults))
                ->delete();

            foreach ($finalStudentResults as $studentId => $res) {
                Result::updateOrCreate(
                    [
                        'exam_id' => $examId,
                        'student_id' => $studentId,
                    ],
                    [
                        'class_id' => $classId,
                        'total_marks' => $res['total_marks'],
                        'obtained_marks' => $res['obtained_marks'],
                        'percentage' => $res['percentage'],
                        'gpa' => $res['gpa'],
                        'grade' => $res['grade'],
                        'class_position' => $res['class_position'],
                        'section_position' => $res['section_position'],
                        'result_status' => $res['status'],
                        'remarks' => $res['remarks'],
                    ]
                );
            }

            DB::commit();

            return [
                'success' => true,
                'message' => 'Results generated successfully for ' . count($finalStudentResults) . ' students.',
                'count' => count($finalStudentResults),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Get Tabulation Sheet data for an exam and class.
     */
    public function getTabulationData(int $examId, int $classId, ?int $sectionId = null, string $sortBy = 'rank'): array
    {
        $exam = Exam::with('academicYear')->findOrFail($examId);
        $schoolClass = SchoolClass::with('sections')->findOrFail($classId);

        $students = StudentSession::resolveForExamClass($exam, $classId, $sectionId, [
            'user',
            'section',
            'results' => fn ($q) => $q->where('exam_id', $examId)->where('class_id', $classId),
            'marks' => fn ($q) => $q->where('exam_id', $examId)->where('class_id', $classId)->with('subject'),
        ]);

        // Merge subjects from exam schedules, active class subjects, and actual marks
        // so partial schedules or unlinked class/mark subjects are never hidden.
        $scheduledSubjects = ExamSchedule::where('exam_id', $examId)
            ->where('class_id', $classId)
            ->with('subject')
            ->orderBy('id')
            ->get()
            ->pluck('subject');

        $classSubjects = $schoolClass->subjects()
            ->where('subjects.status', 'active')
            ->get();

        $markedSubjects = $students->flatMap(
            fn ($student) => $student->marks->pluck('subject')
        );

        // Deduplicate by ID and normalized name so duplicate subject records never create duplicate columns.
        $finalSubjects = collect();
        $seenIds = [];
        $canonicalByName = [];
        $subjectIdToCanonicalId = [];

        foreach ($scheduledSubjects->concat($classSubjects)->concat($markedSubjects) as $sub) {
            if (! $sub || (method_exists($sub, 'trashed') && $sub->trashed())) {
                continue;
            }

            if (isset($seenIds[$sub->id])) {
                continue;
            }
            $seenIds[$sub->id] = true;

            $normName = mb_strtolower(trim((string) $sub->name));
            if ($normName !== '' && isset($canonicalByName[$normName])) {
                $subjectIdToCanonicalId[$sub->id] = $canonicalByName[$normName]->id;
                continue;
            }

            if ($normName !== '') {
                $canonicalByName[$normName] = $sub;
            }
            $subjectIdToCanonicalId[$sub->id] = $sub->id;
            $finalSubjects->push($sub);
        }

        $scheduledSubjects = $finalSubjects->values();

        $rows = [];
        foreach ($students as $student) {
            $result = $student->results->first();
            $marksKeyed = [];
            foreach ($student->marks as $mark) {
                $canonicalId = $subjectIdToCanonicalId[$mark->subject_id] ?? $mark->subject_id;
                if (! isset($marksKeyed[$canonicalId])) {
                    $marksKeyed[$canonicalId] = $mark;
                }
            }

            $subjectMarks = [];
            foreach ($scheduledSubjects as $sub) {
                $m = $marksKeyed[$sub->id] ?? null;
                $obtainedMarks = null;
                if ($m) {
                    if ($m->obtained_marks !== null) {
                        $obtainedMarks = $m->obtained_marks;
                    } elseif ($m->theory_marks !== null || $m->practical_marks !== null) {
                        $obtainedMarks = (float) ($m->theory_marks ?? 0) + (float) ($m->practical_marks ?? 0);
                    }
                }

                $subjectMarks[$sub->id] = [
                    'subject_name' => $sub->name,
                    'theory_marks' => $m ? $m->theory_marks : null,
                    'practical_marks' => $m ? $m->practical_marks : null,
                    'obtained_marks' => $obtainedMarks,
                    'full_marks' => $m ? $m->total_marks : ($sub->total_marks ?? 100),
                    'grade' => $m ? ($m->grade ?? '-') : '-',
                    'grade_point' => $m ? ($m->grade_point ?? '-') : '-',
                    'is_absent' => $m ? (bool)$m->is_absent : false,
                ];
            }

            $rows[] = [
                'student_id' => $student->id,
                'roll_number' => $student->roll_number,
                'student_name' => $student->full_name,
                'section_name' => $student->section->name ?? 'N/A',
                'subject_marks' => $subjectMarks,
                'total_marks' => $result ? $result->total_marks : null,
                'obtained_marks' => $result ? $result->obtained_marks : null,
                'percentage' => $result ? $result->percentage : null,
                'gpa' => $result ? $result->gpa : null,
                'grade' => $result ? $result->grade : null,
                'class_position' => $result ? $result->class_position : null,
                'section_position' => $result ? $result->section_position : null,
                'result_status' => $result ? $result->result_status : null,
            ];
        }

        $sortBy = $sortBy === 'roll' ? 'roll' : 'rank';

        // Sort rows by rank (default: ranked first, unranked at bottom) or by roll number.
        usort($rows, function ($a, $b) use ($sortBy) {
            if ($sortBy === 'rank') {
                $posA = $a['class_position'];
                $posB = $b['class_position'];
                $hasA = $posA !== null && (int) $posA > 0;
                $hasB = $posB !== null && (int) $posB > 0;

                if ($hasA && $hasB) {
                    if ((int) $posA !== (int) $posB) {
                        return (int) $posA <=> (int) $posB;
                    }
                } elseif ($hasA !== $hasB) {
                    return $hasA ? -1 : 1;
                }
            }

            $rollA = is_numeric($a['roll_number']) ? (int) $a['roll_number'] : PHP_INT_MAX;
            $rollB = is_numeric($b['roll_number']) ? (int) $b['roll_number'] : PHP_INT_MAX;
            if ($rollA !== $rollB) {
                return $rollA <=> $rollB;
            }

            return $a['student_id'] <=> $b['student_id'];
        });

        return [
            'exam' => $exam,
            'schoolClass' => $schoolClass,
            'subjects' => $scheduledSubjects,
            'rows' => $rows,
            'section_id' => $sectionId,
            'sort_by' => $sortBy,
        ];
    }

    /**
     * Helper to get grade & GP from percentage.
     */
    private function getGradeForPercentage(float $percentage, $gradeSettings): array
    {
        $rounded = round($percentage, 2);

        if ($gradeSettings && $gradeSettings->isNotEmpty()) {
            foreach ($gradeSettings->sortByDesc('min_marks') as $setting) {
                if ($rounded >= (float) $setting->min_marks) {
                    return [
                        'grade' => $setting->grade_name,
                        'gpa' => (float) $setting->grade_point,
                        'remarks' => $setting->remarks,
                    ];
                }
            }

            return ['grade' => 'F', 'gpa' => 0.0, 'remarks' => 'Fail'];
        }

        // Standard Default Scale (NCTB)
        if ($rounded >= 80) return ['grade' => 'A+', 'gpa' => 5.0, 'remarks' => 'Outstanding'];
        if ($rounded >= 70) return ['grade' => 'A',  'gpa' => 4.0, 'remarks' => 'Excellent'];
        if ($rounded >= 60) return ['grade' => 'A-', 'gpa' => 3.5, 'remarks' => 'Very Good'];
        if ($rounded >= 50) return ['grade' => 'B',  'gpa' => 3.0, 'remarks' => 'Good'];
        if ($rounded >= 40) return ['grade' => 'C',  'gpa' => 2.0, 'remarks' => 'Satisfactory'];
        if ($rounded >= 33) return ['grade' => 'D',  'gpa' => 1.0, 'remarks' => 'Pass'];
        return ['grade' => 'F', 'gpa' => 0.0, 'remarks' => 'Fail'];
    }

    /**
     * Helper to get overall letter grade from average GPA.
     */
    private function getGradeForGpa(float $gpa): string
    {
        if ($gpa >= 5.0) return 'A+';
        if ($gpa >= 4.0) return 'A';
        if ($gpa >= 3.5) return 'A-';
        if ($gpa >= 3.0) return 'B';
        if ($gpa >= 2.0) return 'C';
        if ($gpa >= 1.0) return 'D';
        return 'F';
    }

    /**
     * Helper to get remarks from GPA.
     */
    private function getRemarksForGpa(float $gpa): string
    {
        if ($gpa >= 5.0) return 'Outstanding';
        if ($gpa >= 4.0) return 'Excellent';
        if ($gpa >= 3.5) return 'Very Good';
        if ($gpa >= 3.0) return 'Good';
        if ($gpa >= 2.0) return 'Satisfactory';
        if ($gpa >= 1.0) return 'Passed';
        return 'Failed';
    }
}
