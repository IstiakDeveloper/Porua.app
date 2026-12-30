<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\GradeSetting;
use App\Models\Mark;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\StudentAttendance;
use App\Models\StudentSession;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicResultController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('q', ''));
        $examId = $request->input('exam_id') ? (int) $request->input('exam_id') : null;
        $classId = $request->input('class_id') ? (int) $request->input('class_id') : null;

        $exams = Exam::query()
            ->with('academicYear:id,name')
            ->whereHas('results', fn ($q) => $q->where('is_published', true))
            ->orderByDesc('id')
            ->get(['id', 'name', 'academic_year_id'])
            ->map(fn (Exam $exam) => [
                'id' => $exam->id,
                'name' => $exam->name,
                'academic_year' => $exam->academicYear?->name,
            ]);

        $classes = SchoolClass::query()
            ->where('status', 'active')
            ->orderBy('numeric_value')
            ->get(['id', 'name']);

        $results = [];

        if ($search !== '') {
            $like = '%' . $search . '%';

            $matchedResults = Result::query()
                ->where('is_published', true)
                ->when($examId, fn ($q) => $q->where('exam_id', $examId))
                ->when($classId, fn ($q) => $q->where('class_id', $classId))
                ->where(function ($query) use ($like) {
                    $query->whereHas('student', function ($sq) use ($like) {
                        $sq->where('admission_number', 'like', $like)
                            ->orWhere('student_id', 'like', $like)
                            ->orWhere('roll_number', 'like', $like)
                            ->orWhere('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('name_en', 'like', $like)
                            ->orWhere('name_bn', 'like', $like)
                            ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", [$like])
                            ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $like));
                    })->orWhereIn('student_id', function ($sub) use ($like) {
                        $sub->select('student_id')
                            ->from('student_sessions')
                            ->where('roll_number', 'like', $like);
                    });
                })
                ->with([
                    'student.user:id,name',
                    'student.section:id,name',
                    'exam:id,name,academic_year_id',
                    'exam.academicYear:id,name',
                    'schoolClass:id,name',
                ])
                ->orderByDesc('exam_id')
                ->orderByRaw('CASE WHEN class_position IS NULL THEN 1 ELSE 0 END, class_position ASC')
                ->limit(20)
                ->get();

            $studentIds = $matchedResults->pluck('student_id')->unique()->values();
            $examIds = $matchedResults->pluck('exam_id')->unique()->values();
            $yearIds = $matchedResults->pluck('exam.academic_year_id')->filter()->unique()->values();

            $sessions = StudentSession::query()
                ->with('section:id,name')
                ->whereIn('student_id', $studentIds)
                ->whereIn('academic_year_id', $yearIds)
                ->get()
                ->keyBy(fn (StudentSession $s) => $s->student_id . ':' . $s->academic_year_id);

            $marksByExamStudent = Mark::query()
                ->with('subject:id,name,code')
                ->whereIn('exam_id', $examIds)
                ->whereIn('student_id', $studentIds)
                ->get()
                ->groupBy(fn (Mark $m) => $m->exam_id . ':' . $m->student_id);

            $results = $matchedResults->map(function (Result $result) use ($sessions, $marksByExamStudent) {
                $student = $result->student;
                $yearId = $result->exam?->academic_year_id;
                $session = $yearId ? $sessions->get($result->student_id . ':' . $yearId) : null;

                $rollNumber = $session?->roll_number ?? $student?->roll_number;
                $sectionName = $session?->section?->name ?? $student?->section?->name;

                $marks = ($marksByExamStudent->get($result->exam_id . ':' . $result->student_id) ?? collect())
                    ->sortBy(fn (Mark $m) => $m->subject?->name ?? '')
                    ->values()
                    ->map(fn (Mark $m) => [
                        'id' => $m->id,
                        'subject_name' => $m->subject?->name ?? 'Subject',
                        'total_marks' => (float) $m->total_marks,
                        'obtained_marks' => (float) $m->obtained_marks,
                        'grade' => $m->grade,
                        'grade_point' => (float) $m->grade_point,
                        'is_absent' => (bool) $m->is_absent,
                    ]);

                return [
                    'id' => $result->id,
                    'student_name' => $student?->full_name ?? $student?->user?->name ?? 'Student',
                    'admission_number' => $student?->admission_number,
                    'student_code' => $student?->student_id,
                    'roll_number' => $rollNumber,
                    'class_name' => $result->schoolClass?->name,
                    'section_name' => $sectionName,
                    'exam_name' => $result->exam?->name,
                    'academic_year' => $result->exam?->academicYear?->name,
                    'total_marks' => (float) $result->total_marks,
                    'obtained_marks' => (float) $result->obtained_marks,
                    'percentage' => (float) $result->percentage,
                    'gpa' => (float) $result->gpa,
                    'grade' => $result->grade,
                    'class_position' => $result->class_position,
                    'section_position' => $result->section_position,
                    'result_status' => $result->result_status,
                    'remarks' => $result->remarks,
                    'marks' => $marks,
                ];
            })->values();
        }

        return Inertia::render('Public/Results', [
            'results' => $results,
            'exams' => $exams,
            'classes' => $classes,
            'filters' => [
                'q' => $search,
                'exam_id' => $examId ? (string) $examId : '',
                'class_id' => $classId ? (string) $classId : '',
            ],
        ]);
    }

    public function marksheet(Result $result)
    {
        abort_unless($result->is_published, 404);

        $result->load([
            'student.user',
            'student.schoolClass',
            'student.section.teacher.user',
            'exam.academicYear',
            'schoolClass',
            'student.marks' => fn ($q) => $q->where('exam_id', $result->exam_id)->with('subject'),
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
}
