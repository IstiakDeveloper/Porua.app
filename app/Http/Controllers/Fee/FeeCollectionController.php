<?php

namespace App\Http\Controllers\Fee;

use App\Rules\FinancialPostingDate;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Account;
use App\Models\FeeCollection;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Transaction;
use App\Traits\CreatesAccountingTransactions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class FeeCollectionController extends Controller
{
    use CreatesAccountingTransactions;

    /**
     * Display fee collections list
     */
    public function index(Request $request)
    {
        $this->authorize('manage_fees');

        $activeTab = $request->get('tab', 'paid');
        if (in_array($request->status, ['pending', 'overdue'], true)) {
            $activeTab = 'dues';
        }

        // Date range: support date_from/date_to or month+year (monthly filter)
        $dateFrom = $request->date_from;
        $dateTo = $request->date_to;
        if ($request->filled('month') && $request->filled('year')) {
            $dateFrom = Carbon::create($request->year, $request->month, 1)->format('Y-m-d');
            $dateTo = Carbon::create($request->year, $request->month, 1)->endOfMonth()->format('Y-m-d');
        }

        [$yearId, $yearFilterValue] = $this->resolveAcademicYearFilter($request);

        // Calculate statistics in 3 consolidated queries instead of 8 separate queries
        $todayStr = Carbon::today()->toDateString();
        $monthStart = Carbon::now()->startOfMonth()->toDateString();
        $monthEnd = Carbon::now()->endOfMonth()->toDateString();

        $totalCollected = (float) FeeCollection::where('status', 'paid')
            ->whereHas('student')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($request->fee_type_id, fn ($q, $id) => $q->where('fee_type_id', $id))
            ->when($dateFrom, fn ($q) => $q->whereDate('payment_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('payment_date', '<=', $dateTo))
            ->sum('paid_amount');

        $periodStats = FeeCollection::where('status', 'paid')
            ->whereHas('student')
            ->selectRaw('
                COALESCE(SUM(CASE WHEN DATE(payment_date) = ? THEN paid_amount ELSE 0 END), 0) as today_collected,
                COUNT(DISTINCT CASE WHEN DATE(payment_date) = ? THEN receipt_number ELSE NULL END) as today_receipts_count,
                COALESCE(SUM(CASE WHEN DATE(payment_date) >= ? AND DATE(payment_date) <= ? THEN paid_amount ELSE 0 END), 0) as this_month_collected
            ', [$todayStr, $todayStr, $monthStart, $monthEnd])
            ->first();

        $outstandingStats = FeeCollection::outstanding()
            ->whereHas('student')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($request->fee_type_id, fn ($q, $id) => $q->where('fee_type_id', $id))
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'pending' THEN total_amount ELSE 0 END), 0) as pending_fees,
                COALESCE(SUM(CASE WHEN status = 'overdue' THEN total_amount ELSE 0 END), 0) as overdue_fees,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue_count
            ")
            ->first();

        $stats = [
            'total_collected' => $totalCollected,
            'today_collected' => (float) ($periodStats->today_collected ?? 0),
            'today_receipts_count' => (int) ($periodStats->today_receipts_count ?? 0),
            'this_month_collected' => (float) ($periodStats->this_month_collected ?? 0),
            'pending_fees' => (float) ($outstandingStats->pending_fees ?? 0),
            'overdue_fees' => (float) ($outstandingStats->overdue_fees ?? 0),
            'pending_count' => (int) ($outstandingStats->pending_count ?? 0),
            'overdue_count' => (int) ($outstandingStats->overdue_count ?? 0),
        ];

        if ($activeTab === 'dues') {
            // UNPAID DUES TAB: Real student fee demands (pending / overdue)
            $duesQuery = FeeCollection::with([
                'student.user',
                'student.schoolClass',
                'student.section',
                'student.sessions.schoolClass',
                'student.sessions.section',
                'schoolClass',
                'section',
                'feeType',
                'academicYear:id,name',
            ])
                ->whereHas('student')
                ->outstanding()
                ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
                ->when($request->status && in_array($request->status, ['pending', 'overdue'], true), function ($q) use ($request) {
                    $q->where('status', $request->status);
                })
                ->when($request->fee_type_id, fn ($q, $id) => $q->where('fee_type_id', $id))
                ->when($request->class_id, fn ($q, $cid) => $q->forClass((int) $cid))
                ->when($request->section_id, fn ($q, $sid) => $q->forSection((int) $sid))
                ->when($request->search, function ($q, $search) {
                    $q->where(function ($sq) use ($search) {
                        $sq->whereHas('student.user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('student', fn ($s) => $s->where('admission_number', 'like', "%{$search}%")->orWhere('roll_number', 'like', "%{$search}%"));
                    });
                })
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc');

            $collections = $duesQuery->paginate(20)->withQueryString()->through(function ($fee) {
                $period = ($fee->month && $fee->year)
                    ? Carbon::create($fee->year, $fee->month, 1)->format('M Y')
                    : 'One-time';
                $placement = $fee->resolvedPlacement();

                return [
                    'id' => $fee->id,
                    'student_id' => $fee->student_id,
                    'student_name' => $fee->student->user->name ?? 'N/A',
                    'admission_number' => $fee->student->admission_number ?? 'N/A',
                    'roll_number' => $placement['roll_number'] ?? 'N/A',
                    'class_name' => $placement['class_name'],
                    'section_name' => $placement['section_name'],
                    'fee_type_name' => $fee->feeType->name ?? 'Fee',
                    'academic_year_name' => $fee->academicYear?->name ?? ($fee->year ? (string) $fee->year : null),
                    'period' => $period,
                    'month' => $fee->month,
                    'year' => $fee->year,
                    'amount' => (float) $fee->amount,
                    'late_fee' => (float) $fee->late_fee,
                    'discount' => (float) $fee->discount,
                    'total_amount' => (float) $fee->total_amount,
                    'due_date' => $fee->due_date ? Carbon::parse($fee->due_date)->format('d M Y') : null,
                    'created_at' => $fee->created_at ? Carbon::parse($fee->created_at)->format('d M Y h:i A') : null,
                    'status' => $fee->status,
                ];
            });
        } else {
            // PAID MONEY RECEIPTS TAB: SQL-level receipt pagination (only hydrate 20 receipts per page)
            $paidBaseQuery = FeeCollection::query()
                ->where('status', 'paid')
                ->whereNotNull('receipt_number')
                ->whereHas('student')
                ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
                ->when($request->fee_type_id, fn ($q, $id) => $q->where('fee_type_id', $id))
                ->when($dateFrom, fn ($q) => $q->whereDate('payment_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('payment_date', '<=', $dateTo))
                ->when($request->class_id, fn ($q, $cid) => $q->forClass((int) $cid))
                ->when($request->section_id, fn ($q, $sid) => $q->forSection((int) $sid))
                ->when($request->search, function ($q, $search) {
                    $q->where(function ($sq) use ($search) {
                        $sq->whereHas('student.user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('student', fn ($s) => $s->where('admission_number', 'like', "%{$search}%")->orWhere('roll_number', 'like', "%{$search}%"))
                            ->orWhere('receipt_number', 'like', "%{$search}%");
                    });
                });

            $receiptPaginator = (clone $paidBaseQuery)
                ->selectRaw('receipt_number, MAX(created_at) as max_created_at, MAX(id) as max_id')
                ->groupBy('receipt_number')
                ->orderByDesc('max_created_at')
                ->orderByDesc('max_id')
                ->paginate(20)
                ->withQueryString();

            $pageReceiptNumbers = $receiptPaginator->getCollection()->pluck('receipt_number')->all();

            $paidRows = empty($pageReceiptNumbers)
                ? collect()
                : FeeCollection::with([
                    'student.user',
                    'student.schoolClass',
                    'student.section',
                    'student.sessions.schoolClass',
                    'student.sessions.section',
                    'schoolClass',
                    'section',
                    'feeType',
                    'academicYear:id,name',
                    'account',
                    'collector',
                ])
                    ->where('status', 'paid')
                    ->whereIn('receipt_number', $pageReceiptNumbers)
                    ->orderBy('created_at', 'desc')
                    ->orderBy('id', 'desc')
                    ->get();

            $groupedByReceipt = $paidRows->groupBy('receipt_number');

            $mappedReceipts = collect($pageReceiptNumbers)->map(function ($receiptNumber) use ($groupedByReceipt) {
                $group = $groupedByReceipt->get($receiptNumber);
                if (! $group || $group->isEmpty()) {
                    return null;
                }

                $sortedGroup = $group->sortByDesc('created_at')->sortByDesc('id');
                $first = $sortedGroup->first();
                $placement = $first->resolvedPlacement();
                $itemsCount = $group->count();
                $maxId = $group->max('id');
                $maxCreatedAt = $group->max('created_at');

                $feeNames = $group->map(function ($f) {
                    $period = ($f->month && $f->year) ? Carbon::create($f->year, $f->month, 1)->format('M y') : null;
                    return ($f->feeType->name ?? 'Fee') . ($period ? " ($period)" : '');
                })->unique()->join(', ');

                return [
                    'id' => $first->id,
                    'max_id' => $maxId,
                    'created_at_raw' => $maxCreatedAt ? Carbon::parse($maxCreatedAt)->timestamp : 0,
                    'created_at' => $first->created_at ? Carbon::parse($first->created_at)->format('d M Y h:i A') : null,
                    'created_date' => $first->created_at ? Carbon::parse($first->created_at)->format('d M Y') : null,
                    'created_time' => $first->created_at ? Carbon::parse($first->created_at)->format('h:i A') : null,
                    'receipt_number' => $first->receipt_number,
                    'student_name' => $first->student->user->name ?? 'N/A',
                    'admission_number' => $first->student->admission_number ?? 'N/A',
                    'roll_number' => $placement['roll_number'] ?? 'N/A',
                    'class_name' => $placement['class_name'],
                    'section_name' => $placement['section_name'],
                    'fee_items_summary' => $feeNames,
                    'academic_year_name' => $first->academicYear?->name ?? ($first->year ? (string) $first->year : null),
                    'items_count' => $itemsCount,
                    'amount' => (float) $group->sum('amount'),
                    'late_fee' => (float) $group->sum('late_fee'),
                    'discount' => (float) $group->sum('discount'),
                    'paid_amount' => (float) $group->sum('paid_amount'),
                    'payment_date' => $first->payment_date ? Carbon::parse($first->payment_date)->format('d M Y') : 'N/A',
                    'payment_method' => $first->payment_method ?? 'cash',
                    'account_name' => $first->account?->account_name ?? ((float) $group->sum('paid_amount') === 0.0 && (float) $group->sum('discount') > 0 ? 'Discount Waiver (No Account)' : 'Cash Account'),
                    'collector_name' => $first->collector->name ?? 'Cashier',
                    'status' => 'paid',
                ];
            })->filter()->values();

            $receiptPaginator->setCollection($mappedReceipts);
            $collections = $receiptPaginator;
        }

        $duesByAcademicYear = FeeCollection::query()
            ->whereIn('status', ['pending', 'overdue', 'partial'])
            ->selectRaw('academic_year_id, COUNT(*) as dues_count, SUM(CASE WHEN amount + late_fee - paid_amount > 0 THEN amount + late_fee - paid_amount ELSE 0 END) as dues_amount')
            ->groupBy('academic_year_id')
            ->get()
            ->keyBy('academic_year_id');

        $academicYears = \App\Models\AcademicYear::query()
            ->orderByDesc('is_current')
            ->orderBy('start_date')
            ->get(['id', 'name', 'is_current', 'status'])
            ->map(function ($ay) use ($duesByAcademicYear) {
                $summary = $duesByAcademicYear->get($ay->id);

                return [
                    'id' => $ay->id,
                    'name' => $ay->name,
                    'is_current' => (bool) $ay->is_current,
                    'status' => $ay->status,
                    'dues_count' => (int) ($summary->dues_count ?? 0),
                    'dues_amount' => (float) ($summary->dues_amount ?? 0),
                ];
            })
            ->values();

        return Inertia::render('Fees/Collections/Index', [
            'collections' => $collections,
            'accounts' => $this->getActiveAccounts(),
            'defaultAccountId' => $this->getDefaultFeeAccountId(),
            'classes' => \App\Models\SchoolClass::where('status', 'active')
                ->orderBy('order')
                ->get(['id', 'name']),
            'sections' => \App\Models\Section::with('schoolClass:id,name')
                ->where('status', 'active')
                ->get(['id', 'name', 'class_id']),
            'feeTypes' => FeeType::active()->orderBy('name')->get(['id', 'name']),
            'academicYears' => $academicYears,
            'activeTab' => $activeTab,
            'stats' => $stats,
            'filters' => array_merge($request->only([
                'status', 'search', 'class_id', 'section_id',
                'fee_type_id', 'date_from', 'date_to', 'month', 'year',
            ]), [
                'tab' => $activeTab,
                'academic_year_id' => $yearFilterValue,
            ]),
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

        $currentId = \App\Models\AcademicYear::where('is_current', true)->value('id');
        if ($currentId) {
            return [(int) $currentId, (string) $currentId];
        }

        return [null, 'all'];
    }

    /**
     * Display the modern POS-style fee collection counter
     */
    public function create(Request $request)
    {
        $this->authorize('manage_fees');

        FeeCollection::cancelAllOrphanUnpaidDuplicates();

        $students = Student::with(['user:id,name', 'schoolClass:id,name', 'section:id,name'])
            ->where('status', 'active')
            ->orderBy('admission_number')
            ->get([
                'id',
                'user_id',
                'class_id',
                'section_id',
                'admission_number',
                'roll_number',
                'father_name',
                'phone',
                'guardian_phone',
                'photo',
                'monthly_fee',
            ])
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->user->name ?? '',
                    'admission_number' => $s->admission_number ?? '',
                    'roll_number' => $s->roll_number ?? '',
                    'class_id' => $s->class_id,
                    'section_id' => $s->section_id,
                    'class_name' => $s->schoolClass->name ?? '',
                    'section_name' => $s->section->name ?? '',
                    'phone' => $s->phone ?? $s->guardian_phone ?? '',
                    'father_name' => $s->father_name ?? '',
                    'photo' => $s->photo ? asset('storage/'.$s->photo) : null,
                    'monthly_fee' => $s->monthly_fee ? (float) $s->monthly_fee : null,
                ];
            });

        $classes = SchoolClass::where('status', 'active')
            ->orderBy('order')
            ->get(['id', 'name']);

        $sections = Section::where('status', 'active')
            ->get(['id', 'name', 'class_id']);

        $accounts = $this->getActiveAccounts();
        $defaultAccountId = $this->getDefaultFeeAccountId();

        return Inertia::render('Fees/Collections/Create', [
            'students' => $students,
            'classes' => $classes,
            'sections' => $sections,
            'accounts' => $accounts,
            'defaultAccountId' => $defaultAccountId,
            'preselectedStudentId' => $request->query('student_id') ? (int) $request->query('student_id') : null,
            'preselectedMonth' => $request->query('month') ? (int) $request->query('month') : null,
            'preselectedFeeId' => $request->query('fee_id') ? (int) $request->query('fee_id') : null,
        ]);
    }

    /**
     * Display student fees page (alias to create)
     */
    public function studentFeesPage(Request $request)
    {
        return $this->create($request);
    }

    /**
     * Store fee collection (supports both new and old formats)
     */
    public function store(Request $request)
    {
        $this->authorize('manage_fees');

        // Check if it's paying pending fees or creating new fees
        $hasPendingFees = ($request->has('pending_fees') && count($request->pending_fees) > 0)
            || ($request->has('fee_collection_ids') && count($request->fee_collection_ids) > 0);
        $hasNewFees = $request->has('fee_structures') && count($request->fee_structures) > 0;

        if (! $hasPendingFees && ! $hasNewFees) {
            return redirect()->back()
                ->with('error', 'Please select at least one fee to collect');
        }

        // Validate common fields
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'pending_fees' => 'nullable|array',
            'pending_fees.*.id' => 'required|exists:fee_collections,id',
            'pending_fees.*.discount' => 'nullable|numeric|min:0',
            'fee_collection_ids' => 'nullable|array',
            'fee_collection_ids.*' => 'nullable|exists:fee_collections,id',
            'fee_structures' => 'nullable|array',
            'fee_structures.*.fee_structure_id' => 'nullable|exists:fee_structures,id',
            'fee_structures.*.month' => 'nullable|integer|min:1|max:12',
            'fee_structures.*.year' => 'nullable|integer|min:2020|max:2100',
            'fee_structures.*.discount' => 'nullable|numeric|min:0',
            'account_id' => 'required|exists:accounts,id',
            'payment_method' => 'required|in:cash,bank_transfer,cheque,mobile_banking,online',
            'payment_date' => FinancialPostingDate::rules($request->user()),
            'discount' => 'nullable|numeric|min:0',
            'remarks' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $student = Student::with('user')->lockForUpdate()->findOrFail($validated['student_id']);
            $globalDiscount = floatval($validated['discount'] ?? 0);
            $usesPerFeeDiscounts = ! empty($validated['pending_fees'])
                || collect($validated['fee_structures'] ?? [])->contains(fn ($fee) => array_key_exists('discount', $fee));

            // One voucher per payment: 4-digit running number after the last RCP receipt
            $receiptNumber = FeeCollection::nextPaidReceiptNumber();

            $totalAmount = 0;
            $feeDescriptions = [];
            $feeCount = 0;

            // Process pending/overdue fees first
            if ($hasPendingFees) {
                $pendingFeesInput = ! empty($validated['pending_fees'])
                    ? $validated['pending_fees']
                    : array_map(
                        fn ($feeId) => ['id' => $feeId, 'discount' => 0],
                        $validated['fee_collection_ids']
                    );

                $pendingFeeCount = count($pendingFeesInput);
                $pendingDiscountPool = $usesPerFeeDiscounts
                    ? 0
                    : $globalDiscount * ($pendingFeeCount / ($pendingFeeCount + ($hasNewFees ? count($validated['fee_structures']) : 0)));

                foreach ($pendingFeesInput as $pendingFeeInput) {
                    $feeId = $pendingFeeInput['id'];
                    $fee = FeeCollection::with(['student.user', 'feeType'])
                        ->lockForUpdate()
                        ->findOrFail($feeId);

                    if ($fee->status === 'paid') {
                        throw new \Exception("Fee {$fee->feeType->name} has already been paid.");
                    }
                    if ($fee->status === 'cancelled') {
                        throw new \Exception("Fee {$fee->feeType->name} has been cancelled.");
                    }

                    $feeDiscount = $usesPerFeeDiscounts
                        ? floatval($pendingFeeInput['discount'] ?? 0)
                        : ($pendingFeeCount > 0 ? $pendingDiscountPool / $pendingFeeCount : 0);

                    $grossAmount = $fee->amount + $fee->late_fee;
                    if ($feeDiscount > $grossAmount) {
                        throw new \Exception("Discount cannot exceed fee amount for {$fee->feeType->name}.");
                    }

                    $paidAmount = $grossAmount - $feeDiscount;
                    $totalAmount += $paidAmount;
                    $feeCount++;

                    // Update fee collection - SAME receipt number for all
                    $updatePayload = [
                        'receipt_number' => $receiptNumber,
                        'account_id' => $validated['account_id'],
                        'discount' => $feeDiscount,
                        'total_amount' => $paidAmount,
                        'paid_amount' => $paidAmount,
                        'payment_date' => $validated['payment_date'],
                        'payment_method' => $validated['payment_method'],
                        'status' => 'paid',
                        'remarks' => $validated['remarks'] ?? null,
                        'collected_by' => auth()->id(),
                    ];
                    if ($fee->class_id === null) {
                        $updatePayload += FeeCollection::resolvePlacementSnapshot(
                            (int) $fee->student_id,
                            $fee->academic_year_id ? (int) $fee->academic_year_id : null
                        );
                    }
                    $fee->update($updatePayload);

                    FeeCollection::cancelUnpaidDuplicatesForPeriod(
                        $fee->student_id,
                        $fee->fee_type_id,
                        $fee->month,
                        $fee->year,
                        $fee->id,
                        $fee->academic_year_id
                    );

                    $monthName = ($fee->year && $fee->month)
                        ? Carbon::create($fee->year, $fee->month, 1)->format('M Y')
                        : null;
                    $feeDescriptions[] = $monthName
                        ? $fee->feeType->name.' ('.$monthName.')'
                        : $fee->feeType->name;
                }
            }

            // Process new fees
            if ($hasNewFees) {
                $newFeeCount = count($validated['fee_structures']);
                $newDiscountPool = $usesPerFeeDiscounts
                    ? 0
                    : $globalDiscount * ($newFeeCount / (($hasPendingFees ? count($validated['pending_fees'] ?? $validated['fee_collection_ids'] ?? []) : 0) + $newFeeCount));

                foreach ($validated['fee_structures'] as $feeData) {
                    $feeStructure = FeeStructure::with(['feeType', 'academicYear'])
                        ->findOrFail($feeData['fee_structure_id']);

                    $frequency = $feeStructure->feeType->frequency ?? '';
                    $isNonMonthly = in_array($frequency, ['yearly', 'one_time'], true);
                    $month = $isNonMonthly ? null : intval($feeData['month']);
                    $year = $isNonMonthly ? null : intval($feeData['year']);

                    $isMonthly = $frequency === 'monthly';
                    $feeAmount = ($isMonthly && $student->monthly_fee !== null && (float) $student->monthly_fee > 0)
                        ? floatval($student->monthly_fee)
                        : floatval($feeStructure->amount);

                    $feeDiscount = $usesPerFeeDiscounts
                        ? floatval($feeData['discount'] ?? 0)
                        : ($newFeeCount > 0 ? $newDiscountPool / $newFeeCount : 0);

                    if ($feeDiscount > $feeAmount) {
                        $periodLabel = $isNonMonthly
                            ? ($feeStructure->academicYear->name ?? 'Session')
                            : Carbon::create($year, $month, 1)->format('F Y');
                        throw new \Exception("Discount cannot exceed fee amount for '{$feeStructure->feeType->name}' ({$periodLabel}).");
                    }

                    $paidAmount = $feeAmount - $feeDiscount;
                    $totalAmount += $paidAmount;
                    $feeCount++;

                    $this->settleAdvanceFee(
                        studentId: (int) $validated['student_id'],
                        feeStructure: $feeStructure,
                        month: $month,
                        year: $year,
                        receiptNumber: $receiptNumber,
                        validated: $validated,
                        feeDiscount: $feeDiscount,
                        feeAmount: $feeAmount
                    );

                    $periodShort = $isNonMonthly
                        ? ($feeStructure->academicYear->name ?? 'Session')
                        : Carbon::create($year, $month, 1)->format('M Y');
                    $feeDescriptions[] = $feeStructure->feeType->name.' ('.$periodShort.')';
                }
            }

            // Create accounting transactions - ONE FOR EACH FEE TYPE
            if ($totalAmount > 0) {
                // Group fees by type to create separate transactions
                $feesByType = [];
                $allProcessedFees = [];

                // Collect all processed fees
                if ($hasPendingFees) {
                    $processedPendingIds = ! empty($validated['pending_fees'])
                        ? collect($validated['pending_fees'])->pluck('id')
                        : collect($validated['fee_collection_ids'] ?? []);

                    foreach ($processedPendingIds as $feeId) {
                        $fee = FeeCollection::with(['feeType'])->find($feeId);
                        if ($fee) {
                            $allProcessedFees[] = [
                                'fee_type_id' => $fee->fee_type_id,
                                'fee_type_name' => $fee->feeType->name,
                                'amount' => $fee->paid_amount,
                                'month' => $fee->month,
                                'year' => $fee->year,
                            ];
                        }
                    }
                }

                if ($hasNewFees) {
                    // Retrieve newly created fees by receipt number
                    $newFees = FeeCollection::with(['feeType'])
                        ->where('receipt_number', $receiptNumber)
                        ->whereIn('status', ['paid'])
                        ->get();

                    foreach ($newFees as $fee) {
                        // Skip if already added from pending fees
                        $alreadyAdded = false;
                        foreach ($allProcessedFees as $processed) {
                            if ($processed['fee_type_id'] === $fee->fee_type_id &&
                                $processed['month'] === $fee->month &&
                                $processed['year'] === $fee->year) {
                                $alreadyAdded = true;
                                break;
                            }
                        }

                        if (! $alreadyAdded) {
                            $allProcessedFees[] = [
                                'fee_type_id' => $fee->fee_type_id,
                                'fee_type_name' => $fee->feeType->name,
                                'amount' => $fee->paid_amount,
                                'month' => $fee->month,
                                'year' => $fee->year,
                            ];
                        }
                    }
                }

                // Group by fee type
                foreach ($allProcessedFees as $feeData) {
                    $feeTypeKey = $feeData['fee_type_id'];
                    if (! isset($feesByType[$feeTypeKey])) {
                        $feesByType[$feeTypeKey] = [
                            'fee_type_id' => $feeData['fee_type_id'],
                            'fee_type_name' => $feeData['fee_type_name'],
                            'amount' => 0,
                            'descriptions' => [],
                        ];
                    }
                    $feesByType[$feeTypeKey]['amount'] += $feeData['amount'];
                    if ($feeData['month'] && $feeData['year']) {
                        $feesByType[$feeTypeKey]['descriptions'][] = Carbon::create($feeData['year'], $feeData['month'], 1)->format('M Y');
                    }
                }

                // Create separate transaction for each fee type
                foreach ($feesByType as $feeTypeData) {
                    $description = "{$feeTypeData['fee_type_name']} from {$student->user->name}";
                    if ($feeTypeData['descriptions'] !== []) {
                        $description .= ' - '.implode(', ', $feeTypeData['descriptions']);
                    }
                    if (! empty($validated['remarks'])) {
                        $description .= " | {$validated['remarks']}";
                    }

                    $this->createFeeIncomeTransactionByType(
                        accountId: $validated['account_id'],
                        feeTypeId: $feeTypeData['fee_type_id'],
                        feeTypeName: $feeTypeData['fee_type_name'],
                        amount: $feeTypeData['amount'],
                        date: $validated['payment_date'],
                        paymentMethod: $validated['payment_method'],
                        referenceNumber: $receiptNumber,
                        description: $description
                    );
                }

                // Update account balance ONCE with total amount
                Account::find($validated['account_id'])->increment('current_balance', $totalAmount);
            }

            DB::commit();

            logActivity(
                'create',
                "Collected {$feeCount} fees from {$student->user->name} (Receipt: {$receiptNumber})",
                FeeCollection::class
            );

            $firstFee = FeeCollection::where('receipt_number', $receiptNumber)->first();

            if ($request->boolean('redirect_to_receipt', true) && $firstFee) {
                return redirect()->route('fee-collections.receipt', $firstFee->id)
                    ->with('success', "Fees collected successfully! Receipt: {$receiptNumber} ({$feeCount} items)");
            }

            return redirect()->back()
                ->with('success', "Fees collected successfully! Receipt: {$receiptNumber} ({$feeCount} months)");

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()
                ->withInput()
                ->with('error', 'Failed to collect fees: '.$e->getMessage());
        }
    }

    /**
     * Super Admin only: Clear all pending/overdue/partial dues via 100% discount
     * without creating accounting transactions or adding balance to any account.
     */
    public function clearAllDuesWithDiscount(Request $request)
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Only Super Admin can clear all dues.');
        }

        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'pin' => ['required', 'string'],
        ]);

        if (! hash_equals('8934', (string) $validated['pin'])) {
            return redirect()->back()->withErrors([
                'pin' => 'Invalid security PIN. Please enter the correct PIN.',
            ]);
        }

        $academicYear = \App\Models\AcademicYear::findOrFail($validated['academic_year_id']);
        $today = Carbon::today(config('app.timezone'))->toDateString();
        $userId = $request->user()->id;
        $clearedCount = 0;
        $totalDiscountAmount = 0.0;

        DB::transaction(function () use ($academicYear, $today, $userId, &$clearedCount, &$totalDiscountAmount) {
            FeeCollection::cancelAllOrphanUnpaidDuplicates();

            FeeCollection::query()
                ->where('academic_year_id', $academicYear->id)
                ->whereIn('status', ['pending', 'overdue', 'partial'])
                ->orderBy('id')
                ->chunkById(200, function ($fees) use ($academicYear, $today, $userId, &$clearedCount, &$totalDiscountAmount) {
                    $now = now();

                    foreach ($fees as $fee) {
                        $gross = round((float) $fee->amount + (float) $fee->late_fee, 2);
                        $paid = round((float) $fee->paid_amount, 2);
                        $waiverDiscount = max(0.0, round($gross - $paid, 2));

                        $updateData = [
                            'discount' => $waiverDiscount,
                            'total_amount' => $paid,
                            'status' => 'paid',
                            'account_id' => null,
                            'accounting_transaction_id' => null,
                            'payment_date' => $today,
                            'collected_by' => $userId,
                            'remarks' => trim(($fee->remarks ? $fee->remarks.' | ' : '')."Cleared via 100% discount ({$academicYear->name} - Super Admin)"),
                            'updated_at' => $now,
                        ];

                        if ($fee->class_id === null) {
                            $updateData += FeeCollection::resolvePlacementSnapshot(
                                (int) $fee->student_id,
                                $fee->academic_year_id ? (int) $fee->academic_year_id : null
                            );
                        }

                        DB::table('fee_collections')
                            ->where('id', $fee->id)
                            ->update($updateData);

                        $clearedCount++;
                        $totalDiscountAmount += $waiverDiscount;
                    }
                });
        });

        logActivity(
            'update',
            "Cleared {$clearedCount} dues for Academic Year {$academicYear->name} (total discount: ".number_format($totalDiscountAmount, 2).') without adding amount to any account',
            FeeCollection::class
        );

        return redirect()->back()->with(
            'success',
            $clearedCount > 0
                ? "All {$clearedCount} dues for Academic Year {$academicYear->name} have been cleared with discount (৳".number_format($totalDiscountAmount, 2).'). No amount was added to any account.'
                : "No pending or overdue dues found for Academic Year {$academicYear->name}."
        );
    }

    /**
     * Show form to edit a paid receipt (all rows sharing the same receipt_number).
     */
    public function edit(FeeCollection $feeCollection)
    {
        $this->authorize('manage_fees');

        $feeCollection->load([
            'student.user',
            'student.schoolClass',
            'student.section',
            'student.sessions.schoolClass',
            'student.sessions.section',
            'schoolClass',
            'section',
        ]);
        $placement = $feeCollection->resolvedPlacement();

        $related = FeeCollection::with(['feeType'])
            ->where('receipt_number', $feeCollection->receipt_number)
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('fee_type_id')
            ->get();

        if ($related->contains(fn ($r) => $r->status !== 'paid')) {
            return redirect()->route('fee-collections.index')
                ->with('error', 'Only paid receipts can be edited.');
        }

        $first = $related->first();
        $lines = $related->map(fn ($r) => [
            'id' => $r->id,
            'fee_type' => ['name' => $r->feeType->name ?? 'N/A'],
            'month' => $r->month,
            'year' => $r->year,
            'amount' => (float) $r->amount,
            'late_fee' => (float) $r->late_fee,
            'discount' => (float) $r->discount,
        ]);

        return Inertia::render('Fees/Collections/Edit', [
            'receipt_number' => $feeCollection->receipt_number,
            'student' => [
                'user' => ['name' => $feeCollection->student->user->name ?? 'N/A'],
                'admission_number' => $feeCollection->student->admission_number ?? 'N/A',
                'school_class' => ['name' => $placement['class_name']],
            ],
            'payment_date' => $first->payment_date->format('Y-m-d'),
            'payment_method' => $first->payment_method,
            'account_id' => $first->account_id,
            'academic_year_id' => $first->academic_year_id,
            'remarks' => $first->remarks ?? '',
            'lines' => $lines,
            'accounts' => Account::where('status', 'active')
                ->get(['id', 'account_name', 'current_balance']),
            'academicYears' => \App\Models\AcademicYear::orderByDesc('is_current')
                ->orderBy('start_date')
                ->get(['id', 'name', 'is_current']),
            'fee_collection_id' => $feeCollection->id,
        ]);
    }

    /**
     * Update a paid receipt and sync accounting (reverse old income txs by reference, recreate).
     */
    public function update(Request $request, FeeCollection $feeCollection)
    {
        $this->authorize('manage_fees');

        $receiptNumber = $feeCollection->receipt_number;

        $related = FeeCollection::with(['student.user', 'feeType'])
            ->where('receipt_number', $receiptNumber)
            ->get();

        if ($related->isEmpty()) {
            return redirect()->route('fee-collections.index')
                ->with('error', 'Receipt not found.');
        }

        if ($related->contains(fn ($r) => $r->status !== 'paid')) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Only paid receipts can be edited.');
        }

        $validated = $request->validate([
            'account_id' => 'required|exists:accounts,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'payment_method' => 'required|in:cash,bank_transfer,cheque,mobile_banking,online',
            'payment_date' => FinancialPostingDate::rules($request->user()),
            'remarks' => 'nullable|string|max:500',
            'lines' => 'required|array|min:1',
            'lines.*.id' => 'required|exists:fee_collections,id',
            'lines.*.amount' => 'required|numeric|min:0',
            'lines.*.late_fee' => 'nullable|numeric|min:0',
            'lines.*.discount' => 'nullable|numeric|min:0',
        ]);

        $lineIds = collect($validated['lines'])->pluck('id')->sort()->values();
        $existingIds = $related->pluck('id')->sort()->values();
        if ($lineIds->count() !== $existingIds->count() || $lineIds->diff($existingIds)->isNotEmpty()) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Line items must match this receipt exactly.');
        }

        DB::beginTransaction();
        try {
            $student = $related->first()->student;

            $oldTransactions = Transaction::where('reference_number', $receiptNumber)
                ->where('type', 'income')
                ->get();

            foreach ($oldTransactions as $trx) {
                $this->reverseAccountingTransaction($trx->id);
            }

            $targetAcademicYearId = $validated['academic_year_id'] ?? null;
            $targetYear = null;
            if ($targetAcademicYearId) {
                $targetAcademicYear = AcademicYear::find($targetAcademicYearId);
                if ($targetAcademicYear) {
                    $targetYear = is_numeric($targetAcademicYear->name)
                        ? (int) $targetAcademicYear->name
                        : ($targetAcademicYear->start_date ? (int) Carbon::parse($targetAcademicYear->start_date)->year : null);
                }
            }

            $totalAmount = 0;
            $allProcessedFees = [];

            foreach ($validated['lines'] as $line) {
                $fee = $related->firstWhere('id', $line['id']);
                if (! $fee || $fee->receipt_number !== $receiptNumber) {
                    throw new \Exception('Invalid fee line for this receipt.');
                }

                $amount = floatval($line['amount']);
                $lateFee = floatval($line['late_fee'] ?? 0);
                $discount = floatval($line['discount'] ?? 0);
                $paidAmount = $amount + $lateFee - $discount;

                if ($paidAmount < 0) {
                    throw new \Exception('Discount cannot exceed amount plus late fee.');
                }

                $newAcademicYearId = $targetAcademicYearId ?? $fee->academic_year_id;
                $newYear = $targetYear ?? $fee->year;

                $fee->update([
                    'account_id' => $validated['account_id'],
                    'academic_year_id' => $newAcademicYearId,
                    'year' => $newYear,
                    'amount' => $amount,
                    'late_fee' => $lateFee,
                    'discount' => $discount,
                    'total_amount' => $paidAmount,
                    'paid_amount' => $paidAmount,
                    'payment_date' => $validated['payment_date'],
                    'payment_method' => $validated['payment_method'],
                    'remarks' => $validated['remarks'] ?? null,
                ]);

                // Cancel any duplicate pending/overdue bill in the target academic year/period
                $isNonMonthly = in_array($fee->feeType?->frequency, ['yearly', 'one_time'], true) || $fee->month === null;
                FeeCollection::query()
                    ->where('id', '!=', $fee->id)
                    ->where('student_id', $fee->student_id)
                    ->where('fee_type_id', $fee->fee_type_id)
                    ->whereIn('status', ['pending', 'overdue'])
                    ->where(function ($q) use ($newAcademicYearId, $newYear) {
                        if ($newAcademicYearId) {
                            $q->where('academic_year_id', $newAcademicYearId);
                        }
                        if ($newYear) {
                            $q->orWhere('year', $newYear);
                        }
                    })
                    ->when(! $isNonMonthly && $fee->month !== null, fn ($q) => $q->where('month', $fee->month))
                    ->update(['status' => 'cancelled']);

                $totalAmount += $paidAmount;
                $allProcessedFees[] = [
                    'fee_type_id' => $fee->fee_type_id,
                    'fee_type_name' => $fee->feeType->name,
                    'amount' => $paidAmount,
                    'month' => $fee->month,
                    'year' => $newYear,
                ];
            }

            if ($totalAmount > 0) {
                $feesByType = [];
                foreach ($allProcessedFees as $feeData) {
                    $feeTypeKey = $feeData['fee_type_id'];
                    if (! isset($feesByType[$feeTypeKey])) {
                        $feesByType[$feeTypeKey] = [
                            'fee_type_id' => $feeData['fee_type_id'],
                            'fee_type_name' => $feeData['fee_type_name'],
                            'amount' => 0,
                            'descriptions' => [],
                        ];
                    }
                    $feesByType[$feeTypeKey]['amount'] += $feeData['amount'];
                    $monthName = Carbon::create($feeData['year'], $feeData['month'], 1)->format('M Y');
                    $feesByType[$feeTypeKey]['descriptions'][] = $monthName;
                }

                foreach ($feesByType as $feeTypeData) {
                    $description = "{$feeTypeData['fee_type_name']} from {$student->user->name} - ".implode(', ', $feeTypeData['descriptions']);
                    if (! empty($validated['remarks'])) {
                        $description .= " | {$validated['remarks']}";
                    }

                    $this->createFeeIncomeTransactionByType(
                        accountId: (int) $validated['account_id'],
                        feeTypeId: $feeTypeData['fee_type_id'],
                        feeTypeName: $feeTypeData['fee_type_name'],
                        amount: $feeTypeData['amount'],
                        date: $validated['payment_date'],
                        paymentMethod: $validated['payment_method'],
                        referenceNumber: $receiptNumber,
                        description: $description
                    );
                }

                Account::find($validated['account_id'])->increment('current_balance', $totalAmount);
            }

            DB::commit();

            logActivity(
                'update',
                "Updated fee receipt {$receiptNumber} for {$student->user->name}",
                FeeCollection::class
            );

            return redirect()->route('fee-collections.index')
                ->with('success', "Receipt {$receiptNumber} updated successfully.");

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()
                ->withInput()
                ->with('error', 'Failed to update receipt: '.$e->getMessage());
        }
    }

    /**
     * Display fee collection receipt
     */
    public function receipt(FeeCollection $feeCollection)
    {
        $this->authorize('manage_fees');

        $feeCollection->load([
            'student.user',
            'student.schoolClass',
            'student.section',
            'student.sessions.schoolClass',
            'student.sessions.section',
            'schoolClass',
            'section',
            'feeType',
            'academicYear',
            'collector',
            'batch.course',
        ]);

        // Get all collections with same receipt number
        $relatedCollections = FeeCollection::with(['feeType', 'batch.course'])
            ->where('receipt_number', $feeCollection->receipt_number)
            ->get();

        return Inertia::render('Fees/Collections/Receipt', [
            'collection' => $feeCollection,
            'placement' => $feeCollection->resolvedPlacement(),
            'relatedCollections' => $relatedCollections,
            'totalAmount' => $relatedCollections->sum('total_amount'),
        ]);
    }

    /**
     * Delete fee collection
     */
    public function destroy(FeeCollection $feeCollection)
    {
        $this->authorize('manage_fees');

        DB::beginTransaction();
        try {
            $receiptNumber = $feeCollection->receipt_number;

            // Delete all collections with same receipt number
            $collections = FeeCollection::where('receipt_number', $receiptNumber)->get();

            foreach ($collections as $collection) {
                // Reverse accounting transaction if exists
                if ($collection->accounting_transaction_id) {
                    $this->reverseAccountingTransaction($collection->accounting_transaction_id);
                }
                $collection->delete();
            }

            DB::commit();

            logActivity(
                'delete',
                "Deleted fee collection(s) with receipt: {$receiptNumber}",
                FeeCollection::class
            );

            return redirect()->route('fee-collections.index')
                ->with('success', 'Fee collection deleted and accounting reversed successfully');

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()
                ->with('error', 'Failed to delete fee collection: '.$e->getMessage());
        }
    }

    /**
     * Get fee structures by class (API endpoint)
     */
    public function getFeesByClass(Request $request)
    {
        $classId = $request->query('class_id');

        if (! $classId) {
            return response()->json([]);
        }

        $feeStructures = FeeStructure::with(['feeType', 'academicYear'])
            ->where('class_id', $classId)
            ->whereHas('academicYear', function ($q) {
                $q->where('status', 'active');
            })
            ->get()
            ->map(function ($structure) {
                return [
                    'id' => $structure->id,
                    'fee_type' => [
                        'id' => $structure->feeType->id,
                        'name' => $structure->feeType->name,
                        'frequency' => $structure->feeType->frequency,
                    ],
                    'academic_year' => [
                        'id' => $structure->academicYear->id,
                        'year' => $structure->academicYear->year,
                    ],
                    'amount' => $structure->amount,
                    'due_date' => $structure->due_date?->toDateString(),
                    'status' => $structure->status,
                ];
            });

        return response()->json($feeStructures);
    }

    /**
     * Get student pending/overdue fees and advance collection details (API endpoint)
     */
    public function getStudentDues(Request $request)
    {
        $studentId = $request->query('student_id');

        if (! $studentId) {
            return response()->json([
                'student' => null,
                'dues' => [],
                'advance_months' => [],
                'fee_structures' => [],
                'active_waivers' => [],
                'recent_receipts' => [],
                'next_month' => (int) date('n'),
                'next_year' => (int) date('Y'),
            ]);
        }

        FeeCollection::cancelAllOrphanUnpaidDuplicates();

        $student = Student::with(['user:id,name', 'schoolClass:id,name', 'section:id,name'])
            ->find($studentId);

        if (! $student) {
            return response()->json(['error' => 'Student not found'], 404);
        }

        // Get student pending/overdue/partial dues
        $dues = FeeCollection::with(['feeType', 'academicYear:id,name'])
            ->where('student_id', $studentId)
            ->outstanding()
            ->orderBy('year', 'asc')
            ->orderBy('month', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($fee) {
                $monthName = ($fee->month && $fee->year)
                    ? Carbon::create($fee->year, $fee->month, 1)->format('F Y')
                    : 'N/A';

                return [
                    'id' => $fee->id,
                    'fee_type_id' => $fee->fee_type_id,
                    'fee_type' => $fee->feeType->name ?? 'Fee',
                    'academic_year_name' => $fee->academicYear?->name ?? ($fee->year ? (string) $fee->year : null),
                    'month' => $fee->month,
                    'year' => $fee->year,
                    'month_name' => $monthName,
                    'amount' => (float) $fee->amount,
                    'late_fee' => (float) $fee->late_fee,
                    'discount' => (float) $fee->discount,
                    'total_amount' => (float) $fee->total_amount,
                    'paid_amount' => (float) $fee->paid_amount,
                    'status' => $fee->status,
                    'due_date' => $fee->payment_date ? Carbon::parse($fee->payment_date)->format('Y-m-d') : null,
                ];
            });

        // Find latest recorded month (either paid or pending) so advance months come next
        $latestRecord = FeeCollection::where('student_id', $studentId)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('month')
            ->whereNotNull('year')
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->first();

        $currentM = (int) date('n');
        $currentY = (int) date('Y');

        if ($latestRecord) {
            $nextMonth = $latestRecord->month + 1;
            $nextYear = $latestRecord->year;
            if ($nextMonth > 12) {
                $nextMonth = 1;
                $nextYear++;
            }
        } else {
            $nextMonth = $currentM;
            $nextYear = $currentY;
        }

        // Find class fee structures for THIS student's academic year only
        $feeStructures = FeeStructure::with('feeType')
            ->where('class_id', $student->class_id)
            ->when($student->academic_year_id, fn ($q) => $q->where('academic_year_id', $student->academic_year_id))
            ->get()
            ->map(function ($fs) use ($student) {
                $isMonthly = ($fs->feeType->frequency ?? '') === 'monthly';
                $amount = ($isMonthly && $student->monthly_fee)
                    ? (float) $student->monthly_fee
                    : (float) $fs->amount;

                return [
                    'id' => $fs->id,
                    'fee_type_id' => $fs->fee_type_id,
                    'fee_type_name' => $fs->feeType->name ?? 'Fee',
                    'frequency' => $fs->feeType->frequency ?? 'one_time',
                    'amount' => $amount,
                ];
            });

        $monthlyStructure = $feeStructures->first(fn ($fs) => $fs['frequency'] === 'monthly')
            ?? $feeStructures->first();

        // Generate next 6 advance months
        $advanceMonths = [];
        $tMonth = $nextMonth;
        $tYear = $nextYear;
        for ($i = 0; $i < 6; $i++) {
            $dateObj = Carbon::create($tYear, $tMonth, 1);
            $advanceMonths[] = [
                'month' => $tMonth,
                'year' => $tYear,
                'label' => $dateObj->format('M Y'),
                'full_label' => $dateObj->format('F Y'),
                'fee_structure_id' => $monthlyStructure['id'] ?? null,
                'fee_type_name' => $monthlyStructure['fee_type_name'] ?? 'Tuition Fee',
                'amount' => $monthlyStructure['amount'] ?? 0,
            ];

            $tMonth++;
            if ($tMonth > 12) {
                $tMonth = 1;
                $tYear++;
            }
        }

        // Active waivers for this student
        $activeWaivers = FeeWaiver::where('student_id', $studentId)
            ->active()
            ->with('feeType')
            ->get()
            ->map(fn ($w) => [
                'id' => $w->id,
                'fee_type_id' => $w->fee_type_id,
                'fee_type_name' => $w->feeType->name ?? 'All Fees',
                'waiver_type' => $w->waiver_type,
                'waiver_value' => (float) $w->waiver_value,
                'reason' => $w->reason,
            ]);

        // Recent paid / partially paid bills (last 10 receipts)
        $recentReceipts = FeeCollection::with(['feeType', 'academicYear:id,name'])
            ->where('student_id', $studentId)
            ->where('paid_amount', '>', 0)
            ->where('status', '!=', 'cancelled')
            ->latest('payment_date')
            ->latest('id')
            ->get()
            ->groupBy(fn ($f) => $f->receipt_number ?: 'item-'.$f->id)
            ->take(10)
            ->map(function ($group) {
                $first = $group->first();
                $months = $group
                    ->filter(fn ($f) => $f->month && $f->year)
                    ->map(fn ($f) => Carbon::create($f->year, $f->month, 1)->format('M Y'))
                    ->unique()
                    ->values()
                    ->join(', ');
                $hasPartial = $group->contains(fn ($f) => $f->status === 'partial');

                return [
                    'id' => $first->id,
                    'receipt_number' => $first->receipt_number,
                    'payment_date' => $first->payment_date ? Carbon::parse($first->payment_date)->format('d M Y') : 'N/A',
                    'payment_method' => ucfirst(str_replace('_', ' ', $first->payment_method ?? 'cash')),
                    'total_paid' => (float) $group->sum('paid_amount'),
                    'items_count' => $group->count(),
                    'fee_names' => $group->map(fn ($f) => $f->feeType->name ?? 'Fee')->unique()->join(', '),
                    'academic_year_name' => $first->academicYear?->name ?? ($first->year ? (string) $first->year : null),
                    'months_label' => $months,
                    'status' => $hasPartial ? 'partial' : 'paid',
                ];
            })
            ->values();

        return response()->json([
            'student' => [
                'id' => $student->id,
                'name' => $student->user->name ?? '',
                'admission_number' => $student->admission_number ?? '',
                'roll_number' => $student->roll_number ?? '',
                'class_name' => $student->schoolClass->name ?? '',
                'section_name' => $student->section->name ?? '',
                'phone' => $student->phone ?? $student->guardian_phone ?? '',
                'father_name' => $student->father_name ?? '',
                'photo' => $student->photo ? asset('storage/'.$student->photo) : null,
                'monthly_fee' => $student->monthly_fee ? (float) $student->monthly_fee : null,
            ],
            'dues' => $dues,
            'advance_months' => $advanceMonths,
            'fee_structures' => $feeStructures,
            'active_waivers' => $activeWaivers,
            'recent_receipts' => $recentReceipts,
            'next_month' => $nextMonth,
            'next_year' => $nextYear,
        ]);
    }

    /**
     * Resync unpaid monthly fees and generate missing past months from student admission_date
     */
    public function resyncStudentDues(Request $request)
    {
        $studentId = $request->input('student_id') ?? $request->query('student_id');

        if (! $studentId) {
            return response()->json(['error' => 'Student ID is required'], 422);
        }

        $student = Student::with(['schoolClass', 'academicYear', 'user'])
            ->where(function ($query) use ($studentId) {
                if (is_numeric($studentId)) {
                    $query->where('id', $studentId);
                }
                $query->orWhere('admission_number', $studentId)
                    ->orWhere('student_id', $studentId);
            })
            ->first();

        if (! $student) {
            return response()->json(['error' => 'Student not found'], 404);
        }

        // Expected monthly fee:
        // 1. $student->monthly_fee (if explicitly defined on student)
        // 2. FeeStructure for the student's class
        $expectedMonthlyFee = $student->monthly_fee !== null && (float) $student->monthly_fee > 0
            ? (float) $student->monthly_fee
            : null;

        $academicYearId = $student->academic_year_id;
        if (! $academicYearId) {
            $academicYear = \App\Models\AcademicYear::where('is_current', true)->first()
                ?? \App\Models\AcademicYear::where('status', 'active')->first();
            $academicYearId = $academicYear?->id;
        } else {
            $academicYear = $student->academicYear ?? \App\Models\AcademicYear::find($academicYearId);
        }

        $classStructure = null;
        if ($student->class_id) {
            $classStructure = FeeStructure::where('class_id', $student->class_id)
                ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                ->whereHas('feeType', fn ($q) => $q->where('frequency', 'monthly'))
                ->with('feeType')
                ->first();

            if ($classStructure && $expectedMonthlyFee === null) {
                $expectedMonthlyFee = (float) $classStructure->amount;
            }
        }

        // Determine monthly fee type
        $monthlyFeeTypeId = $classStructure?->fee_type_id;
        if (! $monthlyFeeTypeId) {
            $monthlyFeeType = \App\Models\FeeType::where('frequency', 'monthly')
                ->where('status', 'active')
                ->first()
                ?? \App\Models\FeeType::where('frequency', 'monthly')->first();
            $monthlyFeeTypeId = $monthlyFeeType?->id;
        }

        // Future academic year (e.g. 2027 admission while still in 2026):
        // do NOT backfill monthly bills — only admission/session one-time fees below.
        $academicYearNotStarted = $academicYear
            && $academicYear->start_date
            && Carbon::parse($academicYear->start_date)->startOfDay()->gt(now()->startOfDay());

        $createdMonths = [];
        $createdCount = 0;

        if ($academicYearNotStarted) {
            // Skip monthly generation entirely for not-yet-started sessions.
        } elseif ($expectedMonthlyFee === null || ! $monthlyFeeTypeId) {
            // Still allow one-time fees below; monthly skipped if structure missing.
        } else {
            // 1. Generate missing monthly fees from max(admission, AY start) up to min(now, AY end)
            $startDate = $student->admission_date ? Carbon::parse($student->admission_date) : Carbon::parse($student->created_at);
            if ($academicYear && $academicYear->start_date) {
                $ayStart = Carbon::parse($academicYear->start_date);
                if ($startDate->lt($ayStart)) {
                    $startDate = $ayStart;
                }
            }

            $endDate = now();
            if ($academicYear && $academicYear->end_date) {
                $ayEnd = Carbon::parse($academicYear->end_date);
                if ($endDate->gt($ayEnd)) {
                    $endDate = $ayEnd;
                }
            }

            $currentCursor = Carbon::create($startDate->year, $startDate->month, 1);
            $endCursor = Carbon::create($endDate->year, $endDate->month, 1);

            while ($currentCursor->lte($endCursor)) {
                $m = (int) $currentCursor->month;
                $y = (int) $currentCursor->year;

                $exists = FeeCollection::where('student_id', $student->id)
                    ->where('month', $m)
                    ->where('year', $y)
                    ->whereHas('feeType', fn ($q) => $q->where('frequency', 'monthly'))
                    ->where('status', '!=', 'cancelled')
                    ->exists();

                if (! $exists) {
                    $dueDate = Carbon::create($y, $m, 10);
                    $isOverdue = $dueDate->isPast();

                    $receiptNum = 'FEE-' . date('Ymd') . '-' . str_pad(
                        FeeCollection::whereDate('created_at', today())->count() + 1 + $createdCount,
                        6,
                        '0',
                        STR_PAD_LEFT
                    );

                    $createdFee = FeeCollection::createPendingIfAbsent([
                        'receipt_number' => $receiptNum,
                        'student_id' => $student->id,
                        'fee_type_id' => $monthlyFeeTypeId,
                        'academic_year_id' => $academicYearId,
                        'month' => $m,
                        'year' => $y,
                        'amount' => $expectedMonthlyFee,
                        'late_fee' => 0,
                        'discount' => 0,
                        'total_amount' => $expectedMonthlyFee,
                        'paid_amount' => 0,
                        'payment_date' => $dueDate,
                        'status' => $isOverdue ? 'overdue' : 'pending',
                        'remarks' => 'Auto-generated on dues resync (Admitted: ' . $startDate->format('M Y') . ')',
                        'collected_by' => auth()->id() ?? 1,
                    ]);

                    if ($createdFee) {
                        $createdMonths[] = $currentCursor->format('M Y');
                        $createdCount++;
                    }
                }

                $currentCursor->addMonth();
            }
        }

        // 2. Check for missing One-Time Admission / Session Fees
        $createdOneTimeCount = 0;
        if ($student->class_id) {
            // one_time OR admission/session named fees (often stored as yearly)
            $oneTimeStructures = FeeStructure::where('class_id', $student->class_id)
                ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                ->whereHas('feeType', function ($q) {
                    $q->where('status', 'active')
                        ->where(function ($q2) {
                            $q2->where('frequency', 'one_time')
                                ->orWhereRaw('LOWER(name) LIKE ?', ['%admission%'])
                                ->orWhereRaw('LOWER(name) LIKE ?', ['%session%'])
                                ->orWhere('name', 'like', '%ভর্তি%')
                                ->orWhere('name', 'like', '%সেশন%');
                        });
                })
                ->with('feeType')
                ->get();

            foreach ($oneTimeStructures as $ots) {
                $hasRecord = FeeCollection::where('student_id', $student->id)
                    ->where('fee_type_id', $ots->fee_type_id)
                    ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                    ->where('status', '!=', 'cancelled')
                    ->exists();

                if (! $hasRecord && (float) $ots->amount > 0) {
                    $admissionDate = $student->admission_date ? Carbon::parse($student->admission_date) : now();
                    $receiptNum = 'FEE-' . date('Ymd') . '-' . str_pad(
                        FeeCollection::whereDate('created_at', today())->count() + 1 + $createdCount + $createdOneTimeCount,
                        6,
                        '0',
                        STR_PAD_LEFT
                    );

                    $createdOneTime = FeeCollection::createPendingIfAbsent([
                        'receipt_number' => $receiptNum,
                        'student_id' => $student->id,
                        'fee_type_id' => $ots->fee_type_id,
                        'academic_year_id' => $academicYearId,
                        'month' => null,
                        'year' => null,
                        'amount' => $ots->amount,
                        'late_fee' => 0,
                        'discount' => 0,
                        'total_amount' => $ots->amount,
                        'paid_amount' => 0,
                        'payment_date' => $admissionDate,
                        'status' => 'pending',
                        'remarks' => 'Auto-generated on dues resync (' . ($ots->feeType->name ?? 'One-time fee') . ')',
                        'collected_by' => auth()->id() ?? 1,
                    ]);
                    if ($createdOneTime) {
                        $createdOneTimeCount++;
                    }
                }
            }
        }

        // 3. Align unpaid monthly amounts (skip for future academic years / missing monthly structure)
        $updatedCount = 0;
        if (! $academicYearNotStarted && $expectedMonthlyFee !== null) {
            $unpaidFees = FeeCollection::where('student_id', $student->id)
                ->whereHas('feeType', fn ($q) => $q->where('frequency', 'monthly'))
                ->whereIn('status', ['pending', 'overdue'])
                ->where(function ($q) {
                    $q->whereNull('paid_amount')->orWhere('paid_amount', 0);
                })
                ->get();

            foreach ($unpaidFees as $fee) {
                if ((float) $fee->amount !== (float) $expectedMonthlyFee) {
                    $fee->amount = $expectedMonthlyFee;
                    $fee->total_amount = max(0, $expectedMonthlyFee + (float) ($fee->late_fee ?? 0) - (float) ($fee->discount ?? 0));
                    $fee->save();
                    $updatedCount++;
                }
            }
        }

        $studentName = trim("{$student->first_name} {$student->last_name}");
        if (empty($studentName) && $student->user) {
            $studentName = $student->user->name;
        }

        if (function_exists('logActivity')) {
            logActivity('update', "Resynced dues for student {$studentName}: created {$createdCount} missing monthly fees, {$createdOneTimeCount} one-time fees, updated {$updatedCount} fees to ৳{$expectedMonthlyFee}", Student::class, $student->id);
        }

        $parts = [];
        if ($academicYearNotStarted) {
            $parts[] = 'এই শিক্ষাবর্ষ এখনও শুরু হয়নি — মাসিক বিল তৈরি করা হয়নি (শুধু ভর্তি/সেশন ফি)';
        }
        if ($createdCount > 0) {
            $firstMonth = $createdMonths[0];
            $lastMonth = end($createdMonths);
            $monthRangeText = $createdCount === 1 ? $firstMonth : "{$firstMonth} - {$lastMonth}";
            $parts[] = "ভর্তির তারিখ অনুযায়ী {$createdCount}টি অনুপস্থিত মাসিক বিল ({$monthRangeText}) তৈরি করা হয়েছে";
        }
        if ($createdOneTimeCount > 0) {
            $parts[] = "{$createdOneTimeCount}টি বকেয়া এককালীন ফি যুক্ত করা হয়েছে";
        }
        if ($updatedCount > 0) {
            $parts[] = "{$updatedCount}টি বকেয়া ফির পরিমাণ (৳{$expectedMonthlyFee}) সংশোধন করা হয়েছে";
        }

        $message = ! empty($parts)
            ? implode(' এবং ', $parts) . '।'
            : "সব বকেয়া মাসিক ফি ইতিমধ্যে সঠিক আছে (৳{$expectedMonthlyFee})। কোনো অনুপস্থিত মাস পাওয়া যায়নি।";

        return response()->json([
            'success' => true,
            'created_count' => $createdCount,
            'updated_count' => $updatedCount,
            'created_one_time_count' => $createdOneTimeCount,
            'expected_amount' => $expectedMonthlyFee,
            'message' => $message,
        ]);
    }

    /**
     * Calculate total overdue fees
     */
    private function calculateOverdueFees(): float
    {
        $today = Carbon::today();
        $totalOverdue = 0;

        // Get all active fee structures that are overdue
        $overdueFeeStructures = FeeStructure::where('due_date', '<', $today)
            ->whereHas('academicYear', function ($q) {
                $q->where('status', 'active');
            })
            ->get();

        foreach ($overdueFeeStructures as $feeStructure) {
            // Get students in this class
            $students = Student::where('class_id', $feeStructure->class_id)
                ->where('status', 'active')
                ->get();

            foreach ($students as $student) {
                // Calculate month and year from due date
                $dueDate = Carbon::parse($feeStructure->due_date);

                // Check if not paid
                $paid = FeeCollection::where('student_id', $student->id)
                    ->where('fee_type_id', $feeStructure->fee_type_id)
                    ->where('month', $dueDate->month)
                    ->where('year', $dueDate->year)
                    ->where('status', 'paid')
                    ->exists();

                if (! $paid) {
                    $totalOverdue += floatval($feeStructure->amount);
                }
            }
        }

        return $totalOverdue;
    }

    private function getActiveAccounts()
    {
        return Account::where('status', 'active')
            ->orderBy('id')
            ->get(['id', 'account_name', 'current_balance']);
    }

    private function getDefaultFeeAccountId(): ?int
    {
        $accounts = $this->getActiveAccounts();

        $primeBank = $accounts->first(fn ($account) => stripos($account->account_name, 'prime') !== false);
        if ($primeBank) {
            return $primeBank->id;
        }

        return $accounts->get(1)?->id ?? $accounts->first()?->id;
    }

    /**
     * Settle advance/new fee: update existing unpaid row or create paid record.
     */
    private function settleAdvanceFee(
        int $studentId,
        FeeStructure $feeStructure,
        ?int $month,
        ?int $year,
        string $receiptNumber,
        array $validated,
        float $feeDiscount,
        ?float $feeAmount = null
    ): FeeCollection {
        $academicYearId = $feeStructure->academic_year_id ? (int) $feeStructure->academic_year_id : null;
        $promotionFee = FeeCollection::query()
            ->where('student_id', $studentId)
            ->where('fee_type_id', $feeStructure->fee_type_id)
            ->where('academic_year_id', $feeStructure->academic_year_id)
            ->whereNotNull('student_promotion_id')
            ->excludeCancelled()
            ->first();

        if ($promotionFee) {
            $name = $feeStructure->feeType->name;
            $message = $promotionFee->status === 'paid'
                ? "Fee '{$name}' has already been paid for this session."
                : "Fee '{$name}' already exists for this session. Select it from pending dues.";

            throw new \Exception($message);
        }

        if (FeeCollection::paidExistsForPeriod($studentId, $feeStructure->fee_type_id, $month, $year, $academicYearId)) {
            $periodLabel = ($month !== null && $year !== null)
                ? Carbon::create($year, $month, 1)->format('F Y')
                : ($feeStructure->academicYear->name ?? 'this session');
            throw new \Exception("Fee '{$feeStructure->feeType->name}' for {$periodLabel} has already been paid.");
        }

        if ($feeAmount === null) {
            $isMonthly = ($feeStructure->feeType->frequency ?? '') === 'monthly';
            $student = Student::find($studentId);
            $feeAmount = ($isMonthly && $student && $student->monthly_fee !== null && (float) $student->monthly_fee > 0)
                ? floatval($student->monthly_fee)
                : floatval($feeStructure->amount);
        }

        if ($feeDiscount > $feeAmount) {
            $periodLabel = ($month !== null && $year !== null)
                ? Carbon::create($year, $month, 1)->format('F Y')
                : ($feeStructure->academicYear->name ?? 'this session');
            throw new \Exception("Discount cannot exceed fee amount for '{$feeStructure->feeType->name}' ({$periodLabel}).");
        }

        $paidAmount = $feeAmount - $feeDiscount;

        $payload = [
            'receipt_number' => $receiptNumber,
            'account_id' => $validated['account_id'],
            'amount' => $feeAmount,
            'late_fee' => 0,
            'discount' => $feeDiscount,
            'total_amount' => $paidAmount,
            'paid_amount' => $paidAmount,
            'payment_date' => $validated['payment_date'],
            'payment_method' => $validated['payment_method'],
            'status' => 'paid',
            'remarks' => $validated['remarks'] ?? null,
            'collected_by' => auth()->id(),
        ];

        $existingUnpaid = FeeCollection::findUnpaidForPeriod(
            $studentId,
            $feeStructure->fee_type_id,
            $month,
            $year,
            $academicYearId
        );

        if ($existingUnpaid) {
            $updatePayload = $payload;
            if ($existingUnpaid->class_id === null) {
                $updatePayload += FeeCollection::resolvePlacementSnapshot(
                    $studentId,
                    $existingUnpaid->academic_year_id ? (int) $existingUnpaid->academic_year_id : (int) $feeStructure->academic_year_id
                );
            }
            $existingUnpaid->update($updatePayload);
            FeeCollection::cancelUnpaidDuplicatesForPeriod(
                $studentId,
                $feeStructure->fee_type_id,
                $month,
                $year,
                $existingUnpaid->id,
                $academicYearId
            );

            return $existingUnpaid->fresh();
        }

        return FeeCollection::create([
            ...$payload,
            'student_id' => $studentId,
            'fee_type_id' => $feeStructure->fee_type_id,
            'academic_year_id' => $feeStructure->academic_year_id,
            'month' => $month,
            'year' => $year,
        ]);
    }

    /**
     * Render printable A4 portrait black-and-white Fee Collection Voucher.
     */
    public function voucher(Request $request)
    {
        $this->authorize('manage_fees');

        $data = $this->buildVoucherData($request);

        return Inertia::render('Fees/Collections/Voucher', [
            'rows' => $data['rows'],
            'totals' => $data['totals'],
            'filters' => $data['filters'],
            'classes' => SchoolClass::orderBy('order')->orderBy('name')->get(['id', 'name']),
            'academicYears' => \App\Models\AcademicYear::orderByDesc('is_current')->orderBy('start_date')->get(['id', 'name', 'is_current']),
        ]);
    }

    /**
     * Export Fee Collection Voucher to Excel-compatible UTF-8 BOM CSV.
     */
    public function exportVoucher(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('manage_fees');

        $data = $this->buildVoucherData($request);
        $dateFrom = $data['filters']['date_from'];
        $dateTo = $data['filters']['date_to'];
        $filename = $dateFrom === $dateTo
            ? "collection_voucher_{$dateFrom}.csv"
            : "collection_voucher_{$dateFrom}_to_{$dateTo}.csv";

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Microsoft Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'SL',
                'Date',
                'Receipt No',
                'Student Name',
                'Class',
                'Section',
                'Roll',
                'Session',
                'Fee Particulars',
                'Amount',
                'Discount',
                'Paid Amount',
                'Method',
                'Collected By',
            ]);

            foreach ($data['rows'] as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['payment_date_label'],
                    $row['receipt_number'],
                    $row['student_name'],
                    $row['class_name'],
                    $row['section_name'],
                    $row['roll_number'],
                    $row['session_name'],
                    $row['fee_items'],
                    $row['amount'],
                    $row['discount'],
                    $row['paid_amount'],
                    ucfirst((string) $row['payment_method']),
                    $row['collector_name'],
                ]);
            }

            fputcsv($handle, [
                '',
                '',
                '',
                'GRAND TOTAL',
                '',
                '',
                '',
                '',
                "Receipts: {$data['totals']['total_receipts']}",
                $data['totals']['total_amount'],
                $data['totals']['total_discount'],
                $data['totals']['total_paid'],
                '',
                '',
            ]);

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Build date-ordered collection voucher rows & totals for print/PDF/Excel.
     */
    private function buildVoucherData(Request $request): array
    {
        $today = Carbon::today()->toDateString();
        $mode = $request->input('mode');
        $rawFrom = $request->input('date_from');
        $rawTo = $request->input('date_to');

        if ($mode === 'today' || (! $rawFrom && ! $rawTo)) {
            $mode = 'today';
            $dateFrom = $today;
            $dateTo = $today;
        } else {
            $mode = 'range';
            $dateFrom = Carbon::parse($rawFrom ?: $rawTo)->toDateString();
            $dateTo = Carbon::parse($rawTo ?: $rawFrom)->toDateString();
            if ($dateFrom > $dateTo) {
                [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
            }
        }

        $classId = $request->filled('class_id') && $request->input('class_id') !== 'all'
            ? (int) $request->input('class_id')
            : null;
        $academicYearId = $request->filled('academic_year_id') && $request->input('academic_year_id') !== 'all'
            ? (int) $request->input('academic_year_id')
            : null;

        $records = FeeCollection::with([
            'student.user',
            'student.schoolClass',
            'student.section',
            'student.sessions.schoolClass',
            'student.sessions.section',
            'schoolClass',
            'section',
            'academicYear',
            'feeType',
            'collector',
        ])
            ->where('status', 'paid')
            ->whereNotNull('receipt_number')
            ->whereHas('student')
            ->whereDate('payment_date', '>=', $dateFrom)
            ->whereDate('payment_date', '<=', $dateTo)
            ->when($classId, fn ($q) => $q->forClass($classId))
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderBy('payment_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $rows = $records->groupBy('receipt_number')->map(function ($group) {
            $first = $group->sortBy('id')->first();
            $placement = $first->resolvedPlacement();
            $paymentDate = $first->payment_date ? Carbon::parse($first->payment_date) : null;

            $feeItems = $group->map(function ($item) {
                $period = ($item->month && $item->year)
                    ? Carbon::create($item->year, $item->month, 1)->format('M y')
                    : null;

                return ($item->feeType->name ?? 'Fee').($period ? " ({$period})" : '');
            })->unique()->join(', ');

            $grossAmount = (float) $group->sum('amount') + (float) $group->sum('late_fee');
            $discount = (float) $group->sum('discount');
            $paidAmount = (float) $group->sum('paid_amount');

            return [
                'id' => $first->id,
                'receipt_number' => $first->receipt_number,
                'payment_date' => $paymentDate ? $paymentDate->toDateString() : '',
                'payment_date_label' => $paymentDate ? $paymentDate->format('d M Y') : 'N/A',
                'student_name' => $first->student?->full_name ?: ($first->student?->user?->name ?? 'N/A'),
                'admission_number' => $first->student?->admission_number ?? '',
                'class_name' => $placement['class_name'] ?? 'N/A',
                'section_name' => $placement['section_name'] ?? '',
                'roll_number' => $placement['roll_number'] ?? 'N/A',
                'session_name' => $first->academicYear?->name ?? 'N/A',
                'fee_items' => $feeItems,
                'amount' => round($grossAmount, 2),
                'discount' => round($discount, 2),
                'paid_amount' => round($paidAmount, 2),
                'payment_method' => $first->payment_method ?? 'cash',
                'collector_name' => $first->collector?->name ?? 'Cashier',
            ];
        })
            ->sortBy(fn ($row) => [$row['payment_date'], $row['id']])
            ->values()
            ->all();

        $totals = [
            'total_receipts' => count($rows),
            'total_amount' => round(array_sum(array_column($rows, 'amount')), 2),
            'total_discount' => round(array_sum(array_column($rows, 'discount')), 2),
            'total_paid' => round(array_sum(array_column($rows, 'paid_amount')), 2),
        ];

        return [
            'rows' => $rows,
            'totals' => $totals,
            'filters' => [
                'mode' => $mode,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'class_id' => $classId ? (string) $classId : 'all',
                'academic_year_id' => $academicYearId ? (string) $academicYearId : 'all',
            ],
        ];
    }
}
