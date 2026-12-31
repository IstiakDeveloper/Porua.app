<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeCollection;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\StatusHistory;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('view_students');

        [$yearId, $yearFilterValue] = $this->resolveAcademicYearFilter($request);

        $students = $this->buildFilteredStudentsQuery($request, $yearId)
            ->latest('admission_date')
            ->paginate(20)->withQueryString();

        $this->hydrateSessionPlacements($students->getCollection(), $yearId);

        $countRow = Student::query()
            ->when($yearId, fn ($q) => $q->whereHas('sessions', fn ($sq) => $sq->where('academic_year_id', $yearId)))
            ->selectRaw("
                COUNT(*) as all_count,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status != 'active' THEN 1 ELSE 0 END) as inactive_count
            ")
            ->first();

        $statusCounts = [
            'all' => (int) ($countRow->all_count ?? 0),
            'active' => (int) ($countRow->active_count ?? 0),
            'inactive' => (int) ($countRow->inactive_count ?? 0),
        ];

        $filters = $request->only(['search', 'class_id', 'section_id', 'status']);
        $filters['academic_year_id'] = $yearFilterValue;

        return Inertia::render('Students/Index', [
            'students' => $students,
            'filters' => $filters,
            'classes' => SchoolClass::where('status', 'active')->orderBy('numeric_value')->get(),
            'academicYears' => AcademicYear::orderByDesc('is_current')->orderByDesc('start_date')->get(),
            'statusCounts' => $statusCounts,
            'canToggleStatus' => $request->user()->hasAnyRole(['Super Admin', 'Admin', 'Principal']) || $request->user()->can('edit_students'),
        ]);
    }

    public function exportPrint(Request $request)
    {
        $this->authorize('view_students');

        [$yearId] = $this->resolveAcademicYearFilter($request);
        [$groups, $totalCount] = $this->groupedStudentsForExport($request, $yearId);

        $academicYearName = $yearId
            ? (AcademicYear::where('id', $yearId)->value('name') ?? 'Selected Session')
            : 'All Sessions';

        $selectedClassName = $request->class_id
            ? SchoolClass::where('id', $request->class_id)->value('name')
            : null;

        return response()->view('students.directory-print', array_merge($this->instituteProfile(), [
            'groups' => $groups,
            'totalCount' => $totalCount,
            'academicYearName' => $academicYearName,
            'selectedClassName' => $selectedClassName,
            'statusFilter' => $request->status ? ucfirst($request->status) : 'All',
            'searchFilter' => $request->search,
            'generatedAt' => now()->format('d M Y, h:i A'),
        ]))->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function exportExcel(Request $request)
    {
        $this->authorize('view_students');

        [$yearId] = $this->resolveAcademicYearFilter($request);
        [$groups, $totalCount] = $this->groupedStudentsForExport($request, $yearId);
        $profile = $this->instituteProfile();

        $academicYearName = $yearId
            ? (AcademicYear::where('id', $yearId)->value('name') ?? 'Selected Session')
            : 'All Sessions';

        $slugYear = preg_replace('/[^A-Za-z0-9_-]+/', '_', $academicYearName);
        $filename = "students_{$slugYear}_".now()->format('Y_m_d_His').'.csv';

        return response()->streamDownload(function () use ($groups, $totalCount, $profile, $academicYearName, $request) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for proper Bengali/Unicode rendering in Microsoft Excel
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [$profile['schoolName']]);
            if ($profile['schoolAddress']) {
                fputcsv($handle, [$profile['schoolAddress']]);
            }
            fputcsv($handle, ['Student Directory', "Academic Year: {$academicYearName}", "Total Students: {$totalCount}", 'Generated: '.now()->format('d M Y, h:i A')]);
            if ($request->status) {
                fputcsv($handle, ['Status Filter: '.ucfirst($request->status)]);
            }
            fputcsv($handle, []);

            foreach ($groups as $group) {
                fputcsv($handle, [
                    "Class: {$group['class_name']} | Section: {$group['section_name']} | Total: {$group['students']->count()}",
                ]);

                fputcsv($handle, [
                    'Sl.',
                    'Admission No',
                    'Roll No',
                    'Student Name',
                    'Class',
                    'Section',
                    'Gender',
                    'Date of Birth',
                    "Father's Name",
                    "Mother's Name",
                    'Phone',
                    'Status',
                ]);

                $sl = 1;
                foreach ($group['students'] as $student) {
                    $name = trim(($student->first_name ?? '').' '.($student->last_name ?? '')) ?: ($student->user->name ?? 'N/A');
                    $dob = $student->date_of_birth ? Carbon::parse($student->date_of_birth)->format('d/m/Y') : '';
                    $father = $student->father_name ?: ($student->father_name_en ?? '');
                    $mother = $student->mother_name ?: ($student->mother_name_en ?? '');
                    $phone = $student->phone ?: ($student->guardian_phone ?: ($student->father_phone ?? ''));

                    fputcsv($handle, [
                        $sl++,
                        $student->admission_number ?? '',
                        $student->roll_number ?? '',
                        $name,
                        $group['class_name'],
                        $group['section_name'],
                        $student->gender ? ucfirst($student->gender) : '',
                        $dob,
                        $father,
                        $mother,
                        $phone,
                        ucfirst($student->status ?? ''),
                    ]);
                }

                fputcsv($handle, []);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function resolveAcademicYearFilter(Request $request): array
    {
        $raw = $request->input('academic_year_id');

        if ($raw === 'all') {
            return [null, 'all'];
        }

        if ($raw !== null && $raw !== '') {
            $yearId = (int) $raw;

            return [$yearId, (string) $yearId];
        }

        $currentId = AcademicYear::where('is_current', true)->value('id');
        if ($currentId) {
            return [(int) $currentId, (string) $currentId];
        }

        return [null, 'all'];
    }

    private function buildFilteredStudentsQuery(Request $request, ?int $yearId)
    {
        return Student::with(['user', 'academicYear', 'schoolClass', 'section'])
            ->when($request->search, function ($q) use ($request, $yearId) {
                $term = "%{$request->search}%";
                $q->where(function ($q) use ($term, $yearId) {
                    $q->where('admission_number', 'like', $term)
                        ->orWhere('roll_number', 'like', $term)
                        ->orWhereHas('user', fn ($q) => $q->where('name', 'like', $term));

                    if ($yearId) {
                        $q->orWhereHas('sessions', function ($q) use ($term, $yearId) {
                            $q->where('academic_year_id', $yearId)
                                ->where('roll_number', 'like', $term);
                        });
                    }
                });
            })
            ->when($yearId, function ($q) use ($request, $yearId) {
                $q->whereHas('sessions', function ($q) use ($request, $yearId) {
                    $q->where('academic_year_id', $yearId)
                        ->when($request->class_id, fn ($q) => $q->where('class_id', $request->class_id))
                        ->when($request->section_id, fn ($q) => $q->where('section_id', $request->section_id));
                });
            }, function ($q) use ($request) {
                $q->when($request->class_id, fn ($q) => $q->where('class_id', $request->class_id))
                    ->when($request->section_id, fn ($q) => $q->where('section_id', $request->section_id));
            })
            ->when($request->status, fn ($q) => $q->where('status', $request->status));
    }

    private function hydrateSessionPlacements(Collection $students, ?int $yearId): void
    {
        if (! $yearId || $students->isEmpty()) {
            return;
        }

        $students->load([
            'sessions' => fn ($q) => $q->where('academic_year_id', $yearId)->with(['schoolClass', 'section', 'academicYear']),
        ]);

        $students->transform(function (Student $student) {
            $session = $student->sessions->first();
            if ($session) {
                $student->setRelation('schoolClass', $session->schoolClass);
                $student->setRelation('section', $session->section);
                $student->setRelation('academicYear', $session->academicYear);
                $student->roll_number = $session->roll_number;
                $student->setAttribute('session_status', $session->status);
            }
            $student->unsetRelation('sessions');

            return $student;
        });
    }

    private function groupedStudentsForExport(Request $request, ?int $yearId): array
    {
        $students = $this->buildFilteredStudentsQuery($request, $yearId)->get();
        $this->hydrateSessionPlacements($students, $yearId);

        $sorted = $students->sort(function (Student $a, Student $b) {
            $classOrder = ($a->schoolClass?->numeric_value ?? 9999) <=> ($b->schoolClass?->numeric_value ?? 9999);
            if ($classOrder !== 0) {
                return $classOrder;
            }

            $classNameOrder = strcmp($a->schoolClass?->name ?? 'Unassigned', $b->schoolClass?->name ?? 'Unassigned');
            if ($classNameOrder !== 0) {
                return $classNameOrder;
            }

            $sectionOrder = strcmp($a->section?->name ?? 'Unassigned', $b->section?->name ?? 'Unassigned');
            if ($sectionOrder !== 0) {
                return $sectionOrder;
            }

            $rollA = is_numeric($a->roll_number) ? (int) $a->roll_number : PHP_INT_MAX;
            $rollB = is_numeric($b->roll_number) ? (int) $b->roll_number : PHP_INT_MAX;
            if ($rollA !== $rollB) {
                return $rollA <=> $rollB;
            }

            $rollStrOrder = strnatcmp((string) ($a->roll_number ?? ''), (string) ($b->roll_number ?? ''));
            if ($rollStrOrder !== 0) {
                return $rollStrOrder;
            }

            return strcmp(
                trim(($a->first_name ?? '').' '.($a->last_name ?? '')),
                trim(($b->first_name ?? '').' '.($b->last_name ?? ''))
            );
        })->values();

        $groups = $sorted->groupBy(function (Student $student) {
            $classId = $student->schoolClass?->id ?? 0;
            $sectionId = $student->section?->id ?? 0;

            return "{$classId}-{$sectionId}";
        })->map(function (Collection $items) {
            $first = $items->first();

            return [
                'class_name' => $first?->schoolClass?->name ?? 'Unassigned Class',
                'section_name' => $first?->section?->name ?? 'No Section',
                'students' => $items->values(),
            ];
        })->values();

        return [$groups, $sorted->count()];
    }

    private function instituteProfile(): array
    {
        $schoolName = Setting::get('institute_name')
            ?: Setting::get('school_name', config('app.name', 'Porua School'));

        $logo = Setting::get('school_logo', '');
        $logoUrl = '';
        if ($logo) {
            if (str_starts_with($logo, 'http')) {
                $logoUrl = $logo;
            } elseif (file_exists(public_path('storage/'.ltrim($logo, '/')))) {
                $logoUrl = '/storage/'.ltrim($logo, '/');
            } elseif (file_exists(storage_path('app/public/'.ltrim($logo, '/')))) {
                $fullLogoPath = storage_path('app/public/'.ltrim($logo, '/'));
                $mime = mime_content_type($fullLogoPath) ?: 'image/png';
                $logoUrl = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($fullLogoPath));
            }
        } elseif (file_exists(public_path('logo.png'))) {
            $logoUrl = '/logo.png';
        }

        return [
            'schoolName' => $schoolName,
            'schoolAddress' => Setting::get('school_address', ''),
            'schoolPhone' => Setting::get('school_phone', ''),
            'schoolEmail' => Setting::get('school_email', ''),
            'schoolCode' => Setting::get('school_code', ''),
            'establishedYear' => Setting::get('established_year', ''),
            'schoolLogo' => $logoUrl,
        ];
    }

    public function create()
    {
        $this->authorize('create_students');

        // Get classes with fee structures tagged by academic year
        $classes = SchoolClass::where('status', 'active')
            ->with(['feeStructures.feeType'])
            ->get()
            ->map(function ($class) {
                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'fee_structures' => $class->feeStructures->map(function ($fee) {
                        return [
                            'id' => $fee->id,
                            'fee_type_id' => $fee->fee_type_id,
                            'academic_year_id' => $fee->academic_year_id,
                            'fee_type_name' => $fee->feeType->name,
                            'frequency' => $fee->feeType->frequency,
                            'amount' => (float) $fee->amount,
                        ];
                    }),
                ];
            });

        // Include upcoming years so next-session (e.g. 2027) admissions are possible now
        return Inertia::render('Students/Create', [
            'academicYears' => AcademicYear::whereIn('status', ['active', 'upcoming'])
                ->orderByDesc('is_current')
                ->orderByDesc('start_date')
                ->get(),
            'classes' => $classes,
            'nextAdmissionNumber' => Student::nextAdmissionNumber(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create_students');

        $validated = $request->validate([
            // Academic Info
            'academic_year_id' => 'required|exists:academic_years,id',
            'class_id' => 'required|exists:classes,id',
            'section_id' => 'required|exists:sections,id',
            'parent_id' => 'nullable|exists:users,id',
            'admission_number' => 'nullable|string|max:20',
            'student_id' => 'nullable|string|unique:students,student_id',
            'form_number' => 'nullable|string|unique:students,form_number',
            'monthly_fee' => 'nullable|numeric',
            'roll_number' => 'nullable|string',
            'class_role' => 'nullable|string|max:255',
            'admission_date' => 'required|date',

            // Basic Info
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'first_name_bengali' => 'nullable|string|max:100',
            'last_name_bengali' => 'nullable|string|max:100',
            'name_bn' => 'nullable|string|max:255',
            'name_en' => 'nullable|string|max:255',
            'date_of_birth' => 'required|date',
            'birth_place_district' => 'nullable|string|max:255',
            'gender' => 'required|in:male,female,other,Male,Female,Other',
            'blood_group' => 'nullable|string|max:10',
            'birth_certificate_no' => 'nullable|string|max:100',
            'birth_certificate_number' => 'nullable|string|max:255',
            'religion' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:255',
            'minorities' => 'nullable|boolean',
            'minority_name' => 'nullable|string|max:255',
            'handicap' => 'nullable|string|max:255',

            // Contact Info
            'email' => 'nullable|email|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'nullable|string|min:4',
            'present_address' => 'nullable|string',
            'permanent_address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',

            // Present Address Detailed
            'present_address_division' => 'nullable|string|max:255',
            'present_address_district' => 'nullable|string|max:255',
            'present_address_upazila' => 'nullable|string|max:255',
            'present_address_city' => 'nullable|string|max:255',
            'present_address_ward' => 'nullable|string|max:255',
            'present_address_village' => 'nullable|string|max:255',
            'present_address_house_number' => 'nullable|string|max:255',
            'present_address_post' => 'nullable|string|max:255',
            'present_address_post_code' => 'nullable|string|max:255',

            // Permanent Address Detailed
            'permanent_address_division' => 'nullable|string|max:255',
            'permanent_address_district' => 'nullable|string|max:255',
            'permanent_address_upazila' => 'nullable|string|max:255',
            'permanent_address_city' => 'nullable|string|max:255',
            'permanent_address_ward' => 'nullable|string|max:255',
            'permanent_address_village' => 'nullable|string|max:255',
            'permanent_address_house_number' => 'nullable|string|max:255',
            'permanent_address_post' => 'nullable|string|max:255',
            'permanent_address_post_code' => 'nullable|string|max:255',

            // Parent/Guardian Info - Father
            'father_name' => 'nullable|string|max:100',
            'father_name_bn' => 'nullable|string|max:255',
            'father_name_en' => 'nullable|string|max:255',
            'father_phone' => 'nullable|string|max:20',
            'father_mobile' => 'nullable|string|max:255',
            'father_nid' => 'nullable|string|max:255',
            'father_dob' => 'nullable|date',
            'father_occupation' => 'nullable|string|max:255',
            'father_dead' => 'nullable|boolean',

            // Parent/Guardian Info - Mother
            'mother_name' => 'nullable|string|max:100',
            'mother_name_bn' => 'nullable|string|max:255',
            'mother_name_en' => 'nullable|string|max:255',
            'mother_phone' => 'nullable|string|max:20',
            'mother_mobile' => 'nullable|string|max:255',
            'mother_nid' => 'nullable|string|max:255',
            'mother_dob' => 'nullable|date',
            'mother_occupation' => 'nullable|string|max:255',
            'mother_dead' => 'nullable|boolean',

            // Guardian Info
            'guardian_name' => 'nullable|string|max:100',
            'guardian_phone' => 'nullable|string|max:20',
            'guardian_relation' => 'nullable|in:father,mother,uncle,aunt,grandfather,grandmother,other',

            // Previous Academic Info
            'previous_school' => 'nullable|string|max:255',
            'previous_class' => 'nullable|string|max:50',
            'previous_exam_result' => 'nullable|string',

            // Medical & Special Info
            'medical_conditions' => 'nullable|string',
            'allergies' => 'nullable|string',
            'special_notes' => 'nullable|string',
            'information_correct' => 'nullable|boolean',

            // Status
            'status' => 'required|in:active,passed,transferred,dropped,suspended',

            // Photo
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        DB::beginTransaction();
        try {
            // Create full name from first and last name
            $fullName = $validated['first_name'].' '.$validated['last_name'];

            $rawAdmission = trim($validated['admission_number'] ?? '');
            if ($rawAdmission === '' || Student::withTrashed()->where('admission_number', $rawAdmission)->exists()) {
                $rawAdmission = Student::nextAdmissionNumber(
                    $validated['admission_date'] ?? null,
                    (int) ($validated['academic_year_id'] ?? 0)
                );
            }
            $cleanAdmission = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($rawAdmission));

            // Auto-generate unique email if not provided
            $email = !empty($validated['email']) ? trim($validated['email']) : null;
            if (empty($email)) {
                $baseEmail = "student_{$cleanAdmission}@porua.app";
                $email = $baseEmail;
                $c = 1;
                while (User::where('email', $email)->exists()) {
                    $email = "student_{$cleanAdmission}_{$c}@porua.app";
                    $c++;
                }
            }

            // Generate unique username from admission_number if available
            $username = !empty($rawAdmission) ? $rawAdmission : null;
            if ($username && User::where('username', $username)->exists()) {
                $baseUsername = $username;
                $c = 1;
                while (User::where('username', $username)->exists()) {
                    $username = "{$baseUsername}_{$c}";
                    $c++;
                }
            }

            // Password fallback: default to '1234' if empty
            $password = !empty($validated['password']) ? $validated['password'] : '1234';

            // Create user
            $user = User::create([
                'name' => $fullName,
                'username' => $username,
                'email' => $email,
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($password),
                'status' => 'active',
            ]);

            $user->assignRole('Student');

            // Handle photo upload
            $photoPath = null;
            if ($request->hasFile('photo')) {
                $photoPath = $request->file('photo')->store('students/photos', 'public');
            }

            // Normalize gender to lowercase
            $gender = strtolower($validated['gender']);

            // Present address fallback for database NOT NULL constraint
            $presentAddress = !empty($validated['present_address'])
                ? $validated['present_address']
                : trim(
                    ($validated['present_address_village'] ?? '').' '.
                    ($validated['present_address_upazila'] ?? '').' '.
                    ($validated['present_address_district'] ?? '')
                );
            if (empty($presentAddress)) {
                $presentAddress = 'Not Provided';
            }

            // Create student with all fields
            $student = Student::create([
                'user_id' => $user->id,
                'academic_year_id' => $validated['academic_year_id'],
                'class_id' => $validated['class_id'],
                'section_id' => $validated['section_id'],
                'parent_id' => $validated['parent_id'] ?? null,
                'admission_number' => $rawAdmission,
                'student_id' => $validated['student_id'] ?? null,
                'form_number' => $validated['form_number'] ?? null,
                'monthly_fee' => $validated['monthly_fee'] ?? null,
                'roll_number' => $validated['roll_number'] ?? null,
                'class_role' => $validated['class_role'] ?? null,
                'admission_date' => $validated['admission_date'],

                // Basic Info
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'first_name_bengali' => $validated['first_name_bengali'] ?? null,
                'last_name_bengali' => $validated['last_name_bengali'] ?? null,
                'name_bn' => $validated['name_bn'] ?? null,
                'name_en' => $validated['name_en'] ?? $fullName,
                'date_of_birth' => $validated['date_of_birth'],
                'birth_place_district' => $validated['birth_place_district'] ?? null,
                'gender' => $gender,
                'blood_group' => $validated['blood_group'] ?? null,
                'birth_certificate_no' => $validated['birth_certificate_no'] ?? null,
                'birth_certificate_number' => $validated['birth_certificate_number'] ?? null,
                'religion' => $validated['religion'] ?? null,
                'nationality' => $validated['nationality'] ?? 'Bangladeshi',
                'minorities' => $validated['minorities'] ?? false,
                'minority_name' => $validated['minority_name'] ?? null,
                'handicap' => $validated['handicap'] ?? null,

                // Contact Info
                'phone' => $validated['phone'] ?? null,
                'email' => $email,
                'present_address' => $presentAddress,
                'permanent_address' => $validated['permanent_address'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'postal_code' => $validated['postal_code'] ?? null,

                // Present Address Detailed
                'present_address_division' => $validated['present_address_division'] ?? null,
                'present_address_district' => $validated['present_address_district'] ?? null,
                'present_address_upazila' => $validated['present_address_upazila'] ?? null,
                'present_address_city' => $validated['present_address_city'] ?? null,
                'present_address_ward' => $validated['present_address_ward'] ?? null,
                'present_address_village' => $validated['present_address_village'] ?? null,
                'present_address_house_number' => $validated['present_address_house_number'] ?? null,
                'present_address_post' => $validated['present_address_post'] ?? null,
                'present_address_post_code' => $validated['present_address_post_code'] ?? null,

                // Permanent Address Detailed
                'permanent_address_division' => $validated['permanent_address_division'] ?? null,
                'permanent_address_district' => $validated['permanent_address_district'] ?? null,
                'permanent_address_upazila' => $validated['permanent_address_upazila'] ?? null,
                'permanent_address_city' => $validated['permanent_address_city'] ?? null,
                'permanent_address_ward' => $validated['permanent_address_ward'] ?? null,
                'permanent_address_village' => $validated['permanent_address_village'] ?? null,
                'permanent_address_house_number' => $validated['permanent_address_house_number'] ?? null,
                'permanent_address_post' => $validated['permanent_address_post'] ?? null,
                'permanent_address_post_code' => $validated['permanent_address_post_code'] ?? null,

                // Parent/Guardian Info - Father
                'father_name' => $validated['father_name'] ?? null,
                'father_name_bn' => $validated['father_name_bn'] ?? null,
                'father_name_en' => $validated['father_name_en'] ?? null,
                'father_phone' => $validated['father_phone'] ?? null,
                'father_mobile' => $validated['father_mobile'] ?? null,
                'father_nid' => $validated['father_nid'] ?? null,
                'father_dob' => $validated['father_dob'] ?? null,
                'father_occupation' => $validated['father_occupation'] ?? null,
                'father_dead' => $validated['father_dead'] ?? false,

                // Parent/Guardian Info - Mother
                'mother_name' => $validated['mother_name'] ?? null,
                'mother_name_bn' => $validated['mother_name_bn'] ?? null,
                'mother_name_en' => $validated['mother_name_en'] ?? null,
                'mother_phone' => $validated['mother_phone'] ?? null,
                'mother_mobile' => $validated['mother_mobile'] ?? null,
                'mother_nid' => $validated['mother_nid'] ?? null,
                'mother_dob' => $validated['mother_dob'] ?? null,
                'mother_occupation' => $validated['mother_occupation'] ?? null,
                'mother_dead' => $validated['mother_dead'] ?? false,

                // Guardian Info
                'guardian_name' => $validated['guardian_name'] ?? null,
                'guardian_phone' => $validated['guardian_phone'] ?? null,
                'guardian_relation' => $validated['guardian_relation'] ?? 'father',

                // Previous Academic Info
                'previous_school' => $validated['previous_school'] ?? null,
                'previous_class' => $validated['previous_class'] ?? null,
                'previous_exam_result' => $validated['previous_exam_result'] ?? null,

                // Medical & Special Info
                'medical_conditions' => $validated['medical_conditions'] ?? null,
                'allergies' => $validated['allergies'] ?? null,
                'special_notes' => $validated['special_notes'] ?? null,
                'information_correct' => $validated['information_correct'] ?? false,

                // Photo & Status
                'photo' => $photoPath,
                'status' => $validated['status'],
            ]);

            StudentSession::syncPlacement($student);

            DB::commit();

            // Auto-generate pending fees for this student based on class fee structures
            $this->autoGenerateStudentFees($student);

            logActivity('create', "Created student: {$fullName}", Student::class, $student->id);

            return redirect()->route('students.index')
                ->with('success', 'Student created successfully');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Failed to create student: '.$e->getMessage());
        }
    }

    /**
     * Auto-generate pending fees for new student (enrollment).
     * Only Admission & Session fee types are auto-created here.
     * Other fee types (monthly, exam, etc.) are added monthly or manually.
     */
    private function autoGenerateStudentFees(Student $student)
    {
        try {
            // Only Admission & Session fee types (by name) — never auto-create monthly on admission
            $feeStructures = FeeStructure::with('feeType')
                ->where('class_id', $student->class_id)
                ->where('academic_year_id', $student->academic_year_id)
                ->whereHas('feeType', function ($q) {
                    $q->where('status', 'active')
                        ->where(function ($q2) {
                            $q2->whereRaw('LOWER(name) LIKE ?', ['%admission%'])
                                ->orWhereRaw('LOWER(name) LIKE ?', ['%session%']);
                        });
                })
                ->get();

            $admissionDate = $student->admission_date
                ? Carbon::parse($student->admission_date)
                : now();

            $academicYear = AcademicYear::find($student->academic_year_id);
            $sessionStart = $academicYear?->start_date
                ? Carbon::parse($academicYear->start_date)
                : null;

            // If admitted before the session starts (e.g. Dec 2026 for 2027 session),
            // align billing month/year to the session start (Jan 2027) so it appears in Jan 2027 Due Report.
            $billingPeriod = ($sessionStart && $admissionDate->lt($sessionStart))
                ? $sessionStart
                : $admissionDate;

            foreach ($feeStructures as $feeStructure) {
                $existingFee = FeeCollection::where('student_id', $student->id)
                    ->where('fee_type_id', $feeStructure->fee_type_id)
                    ->where('academic_year_id', $student->academic_year_id)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($existingFee) {
                    continue;
                }

                $isNonMonthly = in_array($feeStructure->feeType->frequency ?? '', ['yearly', 'one_time'], true);
                $month = $isNonMonthly ? null : $billingPeriod->month;
                $year = $isNonMonthly ? null : $billingPeriod->year;
                $dueDate = $admissionDate;

                FeeCollection::createPendingIfAbsent([
                    'receipt_number' => 'FEE-'.date('Ymd').'-'.str_pad(
                        FeeCollection::whereDate('created_at', today())->count() + 1,
                        6,
                        '0',
                        STR_PAD_LEFT
                    ),
                    'student_id' => $student->id,
                    'fee_type_id' => $feeStructure->fee_type_id,
                    'academic_year_id' => $student->academic_year_id,
                    'month' => $month,
                    'year' => $year,
                    'amount' => $feeStructure->amount,
                    'late_fee' => 0,
                    'discount' => 0,
                    'total_amount' => $feeStructure->amount,
                    'paid_amount' => 0,
                    'payment_date' => $dueDate,
                    'status' => 'pending',
                    'remarks' => 'Auto-generated on student admission',
                    'collected_by' => auth()->id() ?? 1,
                ]);
            }
        } catch (\Exception $e) {
            \Log::error('Failed to auto-generate fees for student: '.$e->getMessage());
        }
    }

    public function show(Request $request, Student $student)
    {
        $this->authorize('view_students');

        $student->load([
            'user',
            'academicYear',
            'schoolClass',
            'section',
            'parents.user',
            'documents',
            'attendance' => fn ($q) => $q->latest()->limit(30),
            'feeCollections',
            'batchEnrollments.batch.course',
            'batchEnrollments.batch.teacher',
            'statusHistories.changedBy:id,name',
            'promotions' => fn ($q) => $q->with([
                'fromAcademicYear:id,name',
                'toAcademicYear:id,name',
                'fromClass:id,name',
                'toClass:id,name',
                'fromSection:id,name',
                'toSection:id,name',
                'promoter:id,name',
            ])->latest('promotion_date')->latest('id'),
            'sessions' => fn ($q) => $q->with([
                'academicYear:id,name',
                'schoolClass:id,name',
                'section:id,name',
            ])->orderByDesc('academic_year_id')->orderByDesc('id'),
        ]);

        // Add photo URL
        if ($student->photo) {
            $student->photo_url = asset('storage/'.$student->photo);
        }

        return Inertia::render('Students/Show', [
            'student' => $student,
            'canToggleStatus' => $request->user()->hasAnyRole(['Super Admin', 'Admin', 'Principal']) || $request->user()->can('edit_students'),
        ]);
    }

    public function printIdCard(Student $student)
    {
        $this->authorize('view_students');

        $student->load([
            'user',
            'academicYear',
            'schoolClass',
            'section',
            'parents.user',
        ]);

        if ($student->photo) {
            $student->photo_url = asset('storage/'.$student->photo);
        }

        return Inertia::render('Students/PrintIDCard', [
            'student' => $student,
        ]);
    }

    public function edit(Student $student)
    {
        $this->authorize('edit_students');

        $student->load(['user', 'schoolClass', 'section']);

        // Get classes with their monthly fee from fee structures
        $classes = SchoolClass::where('status', 'active')
            ->with(['feeStructures.feeType'])
            ->get()
            ->map(function ($class) {
                // Try to find monthly fee - check various naming conventions
                $monthlyFee = $class->feeStructures->first(function ($fee) {
                    $name = strtolower($fee->feeType->name ?? '');

                    return str_contains($name, 'monthly') ||
                           str_contains($name, 'tuition') ||
                           $name === 'monthly fee';
                });

                // If no specific monthly fee found, use first available fee structure
                $feeStructure = $monthlyFee ?? $class->feeStructures->first();

                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'fee_amount' => $feeStructure ? (float) $feeStructure->amount : 0,
                ];
            });

        return Inertia::render('Students/Edit', [
            'student' => $student,
            'academicYears' => AcademicYear::whereIn('status', ['active', 'upcoming'])
                ->orderByDesc('is_current')
                ->orderByDesc('start_date')
                ->get(),
            'classes' => $classes,
            'sections' => Section::where('class_id', $student->class_id)->get(),
        ]);
    }

    public function update(Request $request, Student $student)
    {
        $this->authorize('edit_students');

        \Log::info('=== STUDENT UPDATE START ===');
        \Log::info('Student ID: '.$student->id);
        \Log::info('Request Data:', $request->all());
        \Log::info('Has Photo File: '.($request->hasFile('photo') ? 'YES' : 'NO'));

        $validated = $request->validate([
            // Academic Info
            'academic_year_id' => 'required|exists:academic_years,id',
            'class_id' => 'required|exists:classes,id',
            'section_id' => 'required|exists:sections,id',
            'parent_id' => 'nullable|exists:users,id',
            'admission_number' => 'required|string|unique:students,admission_number,'.$student->id,
            'student_id' => 'nullable|string|unique:students,student_id,'.$student->id,
            'form_number' => 'nullable|string|unique:students,form_number,'.$student->id,
            'monthly_fee' => 'nullable|numeric',
            'roll_number' => 'nullable|string',
            'class_role' => 'nullable|string|max:255',
            'admission_date' => 'required|date',

            // Basic Info
            'name' => 'nullable|string|max:255',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'first_name_bengali' => 'nullable|string|max:100',
            'last_name_bengali' => 'nullable|string|max:100',
            'name_bn' => 'nullable|string|max:255',
            'name_en' => 'nullable|string|max:255',
            'date_of_birth' => 'required|date',
            'birth_place_district' => 'nullable|string|max:255',
            'gender' => 'required|in:male,female,other,Male,Female,Other',
            'blood_group' => 'nullable|string|max:10',
            'birth_certificate_no' => 'nullable|string|max:100',
            'birth_certificate_number' => 'nullable|string|max:255',
            'religion' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:255',
            'minorities' => 'nullable|boolean',
            'minority_name' => 'nullable|string|max:255',
            'handicap' => 'nullable|string|max:255',

            // Contact Info
            'email' => 'nullable|email|unique:users,email,'.$student->user_id,
            'phone' => 'nullable|string|max:20',
            'present_address' => 'nullable|string',
            'permanent_address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',

            // Present Address Detailed
            'present_address_division' => 'nullable|string|max:255',
            'present_address_district' => 'nullable|string|max:255',
            'present_address_upazila' => 'nullable|string|max:255',
            'present_address_city' => 'nullable|string|max:255',
            'present_address_ward' => 'nullable|string|max:255',
            'present_address_village' => 'nullable|string|max:255',
            'present_address_house_number' => 'nullable|string|max:255',
            'present_address_post' => 'nullable|string|max:255',
            'present_address_post_code' => 'nullable|string|max:255',

            // Permanent Address Detailed
            'permanent_address_division' => 'nullable|string|max:255',
            'permanent_address_district' => 'nullable|string|max:255',
            'permanent_address_upazila' => 'nullable|string|max:255',
            'permanent_address_city' => 'nullable|string|max:255',
            'permanent_address_ward' => 'nullable|string|max:255',
            'permanent_address_village' => 'nullable|string|max:255',
            'permanent_address_house_number' => 'nullable|string|max:255',
            'permanent_address_post' => 'nullable|string|max:255',
            'permanent_address_post_code' => 'nullable|string|max:255',

            // Parent/Guardian Info - Father
            'father_name' => 'nullable|string|max:100',
            'father_name_bn' => 'nullable|string|max:255',
            'father_name_en' => 'nullable|string|max:255',
            'father_phone' => 'nullable|string|max:20',
            'father_mobile' => 'nullable|string|max:255',
            'father_nid' => 'nullable|string|max:255',
            'father_dob' => 'nullable|date',
            'father_occupation' => 'nullable|string|max:255',
            'father_dead' => 'nullable|boolean',

            // Parent/Guardian Info - Mother
            'mother_name' => 'nullable|string|max:100',
            'mother_name_bn' => 'nullable|string|max:255',
            'mother_name_en' => 'nullable|string|max:255',
            'mother_phone' => 'nullable|string|max:20',
            'mother_mobile' => 'nullable|string|max:255',
            'mother_nid' => 'nullable|string|max:255',
            'mother_dob' => 'nullable|date',
            'mother_occupation' => 'nullable|string|max:255',
            'mother_dead' => 'nullable|boolean',

            // Guardian Info
            'guardian_name' => 'nullable|string|max:100',
            'guardian_phone' => 'nullable|string|max:20',
            'guardian_relation' => 'nullable|in:father,mother,uncle,aunt,grandfather,grandmother,other',

            // Previous Academic Info
            'previous_school' => 'nullable|string|max:255',
            'previous_class' => 'nullable|string|max:50',
            'previous_exam_result' => 'nullable|string',

            // Medical & Special Info
            'medical_conditions' => 'nullable|string',
            'allergies' => 'nullable|string',
            'special_notes' => 'nullable|string',
            'information_correct' => 'nullable|boolean',

            // Status
            'status' => 'required|in:active,passed,transferred,dropped,suspended',

            // Photo
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        DB::beginTransaction();
        try {
            // Always derive user's display name from first_name + last_name so students and users never drift out of sync
            $oldUserName = $student->user?->name;
            $fullName = trim($validated['first_name'].' '.$validated['last_name']);
            if ($fullName === '' && ! empty($validated['name'])) {
                $fullName = $validated['name'];
            }

            $email = ! empty($validated['email']) ? $validated['email'] : $student->user->email;
            $student->user->update([
                'name' => $fullName,
                'email' => $email,
                'phone' => $validated['phone'] ?? null,
            ]);

            if ($oldUserName && $oldUserName !== $fullName) {
                $receiptNumbers = \App\Models\FeeCollection::where('student_id', $student->id)
                    ->whereNotNull('receipt_number')
                    ->distinct()
                    ->pluck('receipt_number');

                if ($receiptNumbers->isNotEmpty()) {
                    \App\Models\Transaction::whereIn('reference_number', $receiptNumbers)
                        ->where('description', 'like', "%from {$oldUserName}%")
                        ->get()
                        ->each(function ($trx) use ($oldUserName, $fullName) {
                            $trx->update([
                                'description' => str_replace("from {$oldUserName}", "from {$fullName}", $trx->description),
                            ]);
                        });
                }
            }

            \Log::info('User updated successfully');

            // Handle photo upload
            $photoPath = $student->photo; // Keep existing photo
            if ($request->hasFile('photo')) {
                // Delete old photo if exists
                if ($student->photo && \Storage::disk('public')->exists($student->photo)) {
                    \Storage::disk('public')->delete($student->photo);
                }
                $photoPath = $request->file('photo')->store('students/photos', 'public');
                \Log::info('Photo uploaded: '.$photoPath);
            }

            // Update student with all comprehensive fields
            $gender = strtolower($validated['gender']);

            // Present address fallback for database NOT NULL constraint
            $presentAddress = !empty($validated['present_address'])
                ? $validated['present_address']
                : trim(
                    ($validated['present_address_village'] ?? '').' '.
                    ($validated['present_address_upazila'] ?? '').' '.
                    ($validated['present_address_district'] ?? '')
                );
            if (empty($presentAddress)) {
                $presentAddress = $student->present_address ?: 'Not Provided';
            }

            $rawAdmission = trim((string) ($validated['admission_number'] ?? ''));
            if ($rawAdmission === '') {
                $rawAdmission = $student->admission_number;
            }

            // The form keeps the old amount when only the class changes.
            $monthlyFee = $validated['monthly_fee'] ?? null;
            if ((float) $monthlyFee === (float) $student->monthly_fee) {
                $monthlyFee = $student->monthlyFeeAfterMove((int) $validated['class_id'], (int) $validated['academic_year_id']);
            }

            $updated = $student->update([
                'academic_year_id' => $validated['academic_year_id'],
                'class_id' => $validated['class_id'],
                'section_id' => $validated['section_id'],
                'parent_id' => $validated['parent_id'] ?? null,
                'admission_number' => $rawAdmission,
                'student_id' => $validated['student_id'] ?? null,
                'form_number' => $validated['form_number'] ?? null,
                'monthly_fee' => $monthlyFee,
                'roll_number' => $validated['roll_number'] ?? null,
                'class_role' => $validated['class_role'] ?? null,
                'admission_date' => $validated['admission_date'],

                // Basic Info
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'first_name_bengali' => $validated['first_name_bengali'] ?? null,
                'last_name_bengali' => $validated['last_name_bengali'] ?? null,
                'name_bn' => $validated['name_bn'] ?? null,
                'name_en' => $validated['name_en'] ?? null,
                'date_of_birth' => $validated['date_of_birth'],
                'birth_place_district' => $validated['birth_place_district'] ?? null,
                'gender' => $gender,
                'blood_group' => $validated['blood_group'] ?? null,
                'birth_certificate_no' => $validated['birth_certificate_no'] ?? null,
                'birth_certificate_number' => $validated['birth_certificate_number'] ?? null,
                'religion' => $validated['religion'] ?? null,
                'nationality' => $validated['nationality'] ?? 'Bangladeshi',
                'minorities' => $validated['minorities'] ?? false,
                'minority_name' => $validated['minority_name'] ?? null,
                'handicap' => $validated['handicap'] ?? null,

                // Contact Info
                'phone' => $validated['phone'] ?? null,
                'email' => $email,
                'present_address' => $presentAddress,
                'permanent_address' => $validated['permanent_address'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'postal_code' => $validated['postal_code'] ?? null,

                // Present Address Detailed
                'present_address_division' => $validated['present_address_division'] ?? null,
                'present_address_district' => $validated['present_address_district'] ?? null,
                'present_address_upazila' => $validated['present_address_upazila'] ?? null,
                'present_address_city' => $validated['present_address_city'] ?? null,
                'present_address_ward' => $validated['present_address_ward'] ?? null,
                'present_address_village' => $validated['present_address_village'] ?? null,
                'present_address_house_number' => $validated['present_address_house_number'] ?? null,
                'present_address_post' => $validated['present_address_post'] ?? null,
                'present_address_post_code' => $validated['present_address_post_code'] ?? null,

                // Permanent Address Detailed
                'permanent_address_division' => $validated['permanent_address_division'] ?? null,
                'permanent_address_district' => $validated['permanent_address_district'] ?? null,
                'permanent_address_upazila' => $validated['permanent_address_upazila'] ?? null,
                'permanent_address_city' => $validated['permanent_address_city'] ?? null,
                'permanent_address_ward' => $validated['permanent_address_ward'] ?? null,
                'permanent_address_village' => $validated['permanent_address_village'] ?? null,
                'permanent_address_house_number' => $validated['permanent_address_house_number'] ?? null,
                'permanent_address_post' => $validated['permanent_address_post'] ?? null,
                'permanent_address_post_code' => $validated['permanent_address_post_code'] ?? null,

                // Parent/Guardian Info - Father
                'father_name' => $validated['father_name'] ?? null,
                'father_name_bn' => $validated['father_name_bn'] ?? null,
                'father_name_en' => $validated['father_name_en'] ?? null,
                'father_phone' => $validated['father_phone'] ?? null,
                'father_mobile' => $validated['father_mobile'] ?? null,
                'father_nid' => $validated['father_nid'] ?? null,
                'father_dob' => $validated['father_dob'] ?? null,
                'father_occupation' => $validated['father_occupation'] ?? null,
                'father_dead' => $validated['father_dead'] ?? false,

                // Parent/Guardian Info - Mother
                'mother_name' => $validated['mother_name'] ?? null,
                'mother_name_bn' => $validated['mother_name_bn'] ?? null,
                'mother_name_en' => $validated['mother_name_en'] ?? null,
                'mother_phone' => $validated['mother_phone'] ?? null,
                'mother_mobile' => $validated['mother_mobile'] ?? null,
                'mother_nid' => $validated['mother_nid'] ?? null,
                'mother_dob' => $validated['mother_dob'] ?? null,
                'mother_occupation' => $validated['mother_occupation'] ?? null,
                'mother_dead' => $validated['mother_dead'] ?? false,

                // Guardian Info
                'guardian_name' => $validated['guardian_name'] ?? null,
                'guardian_phone' => $validated['guardian_phone'] ?? null,
                'guardian_relation' => $validated['guardian_relation'] ?? 'father',

                // Previous Academic Info
                'previous_school' => $validated['previous_school'] ?? null,
                'previous_class' => $validated['previous_class'] ?? null,
                'previous_exam_result' => $validated['previous_exam_result'] ?? null,

                // Medical & Special Info
                'medical_conditions' => $validated['medical_conditions'] ?? null,
                'allergies' => $validated['allergies'] ?? null,
                'special_notes' => $validated['special_notes'] ?? null,
                'information_correct' => $validated['information_correct'] ?? false,

                // Photo & Status
                'photo' => $photoPath,
                'status' => $validated['status'],
            ]);

            StudentSession::syncPlacement($student);

            \Log::info('Student update result: '.($updated ? 'SUCCESS' : 'FAILED'));
            \Log::info('Updated student data:', $student->fresh()->toArray());

            DB::commit();

            \Log::info('=== STUDENT UPDATE COMPLETED ===');

            logActivity('update', "Updated student: {$student->user->name}", Student::class, $student->id);

            return redirect()->route('students.index')
                ->with('success', 'Student updated successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('=== STUDENT UPDATE FAILED ===');
            \Log::error('Error: '.$e->getMessage());
            \Log::error('Stack trace: '.$e->getTraceAsString());

            return back()->withInput()->with('error', 'Failed to update student: '.$e->getMessage());
        }
    }

    public function toggleStatus(Request $request, Student $student)
    {
        if (! $request->user()->hasAnyRole(['Super Admin', 'Admin', 'Principal'])) {
            $this->authorize('edit_students');
        }

        $validated = $request->validate([
            'status' => 'required|in:active,passed,transferred,dropped,suspended',
            'effective_date' => 'required|date',
            'reason' => 'nullable|required_unless:status,active|string|max:1000',
        ]);

        $previousStatus = $student->status;
        $newStatus = $validated['status'];

        DB::transaction(function () use ($request, $student, $previousStatus, $newStatus, $validated) {
            StatusHistory::create([
                'model_type' => Student::class,
                'model_id' => $student->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'effective_date' => $validated['effective_date'],
                'reason' => $validated['reason'] ?? null,
                'changed_by' => $request->user()->id,
            ]);

            $student->update([
                'status' => $newStatus,
                'status_changed_at' => $validated['effective_date'],
                'status_reason' => $newStatus === 'active' ? null : ($validated['reason'] ?? null),
            ]);

            if ($student->user) {
                $student->user->update([
                    'status' => $newStatus === 'active' ? 'active' : 'inactive',
                ]);
            }
        });

        logActivity('update', "Updated student {$student->full_name} status to {$newStatus}", Student::class, $student->id);

        return back()->with('success', 'Student status updated successfully.');
    }

    public function destroy(Student $student)
    {
        $this->authorize('delete_students');

        DB::beginTransaction();
        try {
            $studentName = $student->user->name;
            $userId = $student->user_id;

            $student->delete();
            User::find($userId)?->delete();

            DB::commit();

            logActivity('delete', "Deleted student: {$studentName}", Student::class, $student->id);

            return redirect()->route('students.index')
                ->with('success', 'Student deleted successfully');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Failed to delete student: '.$e->getMessage());
        }
    }

    public function getSections($classId)
    {
        $sections = Section::where('class_id', $classId)
            ->where('status', 'active')
            ->get();

        return response()->json($sections);
    }
}
