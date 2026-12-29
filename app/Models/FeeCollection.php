<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FeeCollection extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'receipt_number',
        'student_id',
        'fee_type_id',
        'academic_year_id',
        'class_id',
        'section_id',
        'roll_number',
        'student_promotion_id',
        'exam_id',
        'account_id',
        'accounting_transaction_id',
        'batch_id',
        'batch_enrollment_id',
        'installment_title',
        'month',
        'year',
        'amount',
        'late_fee',
        'discount',
        'total_amount',
        'paid_amount',
        'payment_date',
        'payment_method',
        'transaction_id',
        'remarks',
        'status',
        'collected_by',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'year' => 'integer',
            'amount' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'payment_date' => 'date:Y-m-d',
        ];
    }

    protected $appends = ['short_receipt_number'];

    public function getShortReceiptNumberAttribute(): string
    {
        if (empty($this->receipt_number)) {
            return '';
        }

        if (preg_match('/(\d+)$/', $this->receipt_number, $matches)) {
            return str_pad($matches[1], 4, '0', STR_PAD_LEFT);
        }

        return $this->receipt_number;
    }

    /**
     * Next paid collection voucher: 4-digit running number after the last RCP voucher.
     * Does not reset each day. Auto-generated FEE- dues are ignored.
     */
    public static function nextPaidReceiptNumber(): string
    {
        $liveMax = static::currentPaidReceiptSequence();
        $last = 0;

        if (Schema::hasTable('receipt_sequences')) {
            $sequence = DB::table('receipt_sequences')
                ->where('date_prefix', 'RCP')
                ->lockForUpdate()
                ->first();

            $last = $sequence ? (int) $sequence->last_number : 0;
            $next = max($last, $liveMax) + 1;

            if ($sequence) {
                DB::table('receipt_sequences')
                    ->where('id', $sequence->id)
                    ->update([
                        'last_number' => $next,
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('receipt_sequences')->insert([
                    'date_prefix' => 'RCP',
                    'last_number' => $next,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } else {
            $next = $liveMax + 1;
        }

        return 'RCP-'.now()->format('Ymd').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public static function currentPaidReceiptSequence(): int
    {
        $maxSuffix = (int) (static::withTrashed()
            ->where('receipt_number', 'like', 'RCP-%')
            ->max(DB::raw('CAST(RIGHT(receipt_number, 4) AS UNSIGNED)')) ?? 0);

        $distinct = (int) static::withTrashed()
            ->where('receipt_number', 'like', 'RCP-%')
            ->distinct()
            ->count('receipt_number');

        return max($maxSuffix, $distinct);
    }

    protected static function booted(): void
    {
        static::creating(function (FeeCollection $feeCollection): void {
            if ($feeCollection->class_id !== null || ! $feeCollection->student_id) {
                return;
            }

            $snapshot = static::resolvePlacementSnapshot(
                (int) $feeCollection->student_id,
                $feeCollection->academic_year_id ? (int) $feeCollection->academic_year_id : null
            );

            $feeCollection->class_id = $snapshot['class_id'];
            $feeCollection->section_id = $snapshot['section_id'];
            $feeCollection->roll_number = $snapshot['roll_number'];
        });
    }

    /**
     * Resolve class/section/roll snapshot for a student and academic year.
     */
    public static function resolvePlacementSnapshot(int $studentId, ?int $academicYearId = null): array
    {
        if ($academicYearId) {
            $session = StudentSession::query()
                ->where('student_id', $studentId)
                ->where('academic_year_id', $academicYearId)
                ->first(['class_id', 'section_id', 'roll_number']);

            if ($session && $session->class_id) {
                return [
                    'class_id' => $session->class_id,
                    'section_id' => $session->section_id,
                    'roll_number' => $session->roll_number,
                ];
            }
        }

        $student = Student::query()
            ->whereKey($studentId)
            ->first(['class_id', 'section_id', 'roll_number']);

        return [
            'class_id' => $student?->class_id,
            'section_id' => $student?->section_id,
            'roll_number' => $student?->roll_number,
        ];
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function section()
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function feeType()
    {
        return $this->belongsTo(FeeType::class);
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function batchEnrollment()
    {
        return $this->belongsTo(BatchEnrollment::class);
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function collector()
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function accountingTransaction()
    {
        return $this->belongsTo(Transaction::class, 'accounting_transaction_id');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'partial', 'overdue']);
    }

    /**
     * Hide unpaid rows when the same student/fee/month/year is already paid.
     */
    public function scopeWithoutPaidDuplicate(Builder $query): Builder
    {
        return $query->whereNotExists(function ($sub) {
            $sub->from('fee_collections as paid_fees')
                ->whereColumn('paid_fees.student_id', 'fee_collections.student_id')
                ->whereColumn('paid_fees.fee_type_id', 'fee_collections.fee_type_id')
                ->whereColumn('paid_fees.month', 'fee_collections.month')
                ->whereColumn('paid_fees.year', 'fee_collections.year')
                ->where('paid_fees.status', 'paid')
                ->whereNull('paid_fees.deleted_at');
        });
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->unpaid()->withoutPaidDuplicate();
    }

    /**
     * Paid rows plus genuine unpaid rows (hides cancelled and paid duplicates).
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', 'paid')
                ->orWhere(fn (Builder $inner) => $inner->outstanding());
        });
    }

    public function scopeExcludeCancelled(Builder $query): Builder
    {
        return $query->where('status', '!=', 'cancelled');
    }

    public function scopeForClass(Builder $query, int $classId): Builder
    {
        return $query->where(function (Builder $q) use ($classId) {
            $q->where('class_id', $classId)
                ->orWhere(function (Builder $fallback) use ($classId) {
                    $fallback->whereNull('class_id')
                        ->whereHas('student', fn (Builder $sq) => $sq->where('class_id', $classId));
                });
        });
    }

    public function scopeForSection(Builder $query, int $sectionId): Builder
    {
        return $query->where(function (Builder $q) use ($sectionId) {
            $q->where('section_id', $sectionId)
                ->orWhere(function (Builder $fallback) use ($sectionId) {
                    $fallback->whereNull('class_id')
                        ->whereHas('student', fn (Builder $sq) => $sq->where('section_id', $sectionId));
                });
        });
    }

    /**
     * Resolve the historical placement (class, section, roll) for this fee record.
     * Priority: FeeCollection snapshot -> StudentSession for academic_year_id -> current Student.
     */
    public function resolvedPlacement(): array
    {
        if ($this->class_id !== null) {
            return [
                'class_id' => $this->class_id,
                'class_name' => $this->schoolClass?->name ?? 'N/A',
                'section_id' => $this->section_id,
                'section_name' => $this->section?->name ?? '',
                'roll_number' => $this->roll_number ?? $this->student?->roll_number,
            ];
        }

        if ($this->student_id && $this->academic_year_id) {
            $session = $this->student?->relationLoaded('sessions')
                ? $this->student->sessions->firstWhere('academic_year_id', $this->academic_year_id)
                : StudentSession::with(['schoolClass', 'section'])
                    ->where('student_id', $this->student_id)
                    ->where('academic_year_id', $this->academic_year_id)
                    ->first();

            if ($session && $session->class_id) {
                return [
                    'class_id' => $session->class_id,
                    'class_name' => $session->schoolClass?->name ?? 'N/A',
                    'section_id' => $session->section_id,
                    'section_name' => $session->section?->name ?? '',
                    'roll_number' => $session->roll_number,
                ];
            }
        }

        return [
            'class_id' => $this->student?->class_id,
            'class_name' => $this->student?->schoolClass?->name ?? 'N/A',
            'section_id' => $this->student?->section_id,
            'section_name' => $this->student?->section?->name ?? '',
            'roll_number' => $this->student?->roll_number,
        ];
    }

    public function getRemainingAttribute(): float
    {
        if (in_array($this->status, ['paid', 'cancelled'], true)) {
            return 0.0;
        }

        return max((float) $this->total_amount - (float) $this->paid_amount, 0);
    }

    public function getIsOverdueAttribute(): bool
    {
        if (in_array($this->status, ['paid', 'cancelled'], true)) {
            return false;
        }

        if ($this->status === 'overdue') {
            return true;
        }

        return $this->payment_date?->isPast() ?? false;
    }

    public function getDueDateAttribute()
    {
        return $this->payment_date;
    }

    public static function periodQuery(int $studentId, int $feeTypeId, ?int $month = null, ?int $year = null, ?int $academicYearId = null): Builder
    {
        return static::query()
            ->where('student_id', $studentId)
            ->where('fee_type_id', $feeTypeId)
            ->when($month !== null, fn ($q) => $q->where('month', $month), fn ($q) => $q->whereNull('month'))
            ->when($year !== null, fn ($q) => $q->where('year', $year), fn ($q) => $q->whereNull('year'))
            ->when($academicYearId !== null && $month === null && $year === null, fn ($q) => $q->where('academic_year_id', $academicYearId));
    }

    public static function activeExistsForPeriod(int $studentId, int $feeTypeId, ?int $month = null, ?int $year = null, ?int $academicYearId = null): bool
    {
        return static::periodQuery($studentId, $feeTypeId, $month, $year, $academicYearId)
            ->where('status', '!=', 'cancelled')
            ->exists();
    }

    /**
     * Create a pending fee only if this student/type/month/year does not already have an active row.
     * Locks the student row so concurrent generators cannot insert twice.
     */
    public static function createPendingIfAbsent(array $attributes): ?self
    {
        $studentId = (int) $attributes['student_id'];
        $feeTypeId = (int) $attributes['fee_type_id'];
        $month = array_key_exists('month', $attributes) ? ($attributes['month'] !== null ? (int) $attributes['month'] : null) : null;
        $year = array_key_exists('year', $attributes) ? ($attributes['year'] !== null ? (int) $attributes['year'] : null) : null;
        $academicYearId = array_key_exists('academic_year_id', $attributes) && $attributes['academic_year_id'] !== null
            ? (int) $attributes['academic_year_id']
            : null;

        return DB::transaction(function () use ($attributes, $studentId, $feeTypeId, $month, $year, $academicYearId) {
            Student::query()->whereKey($studentId)->lockForUpdate()->first();

            if (static::activeExistsForPeriod($studentId, $feeTypeId, $month, $year, $academicYearId)) {
                return null;
            }

            try {
                return static::create($attributes);
            } catch (UniqueConstraintViolationException $e) {
                return null;
            } catch (QueryException $e) {
                if ((string) $e->getCode() === '23000') {
                    return null;
                }

                throw $e;
            }
        });
    }

    public static function createPendingForSessionIfAbsent(array $attributes, bool $preserveVoidedFees = false): bool
    {
        return DB::transaction(function () use ($attributes, $preserveVoidedFees) {
            Student::query()->lockForUpdate()->findOrFail($attributes['student_id']);

            $existingFee = static::query()
                ->where('student_id', $attributes['student_id'])
                ->where('fee_type_id', $attributes['fee_type_id'])
                ->where('academic_year_id', $attributes['academic_year_id'])
                ->when($preserveVoidedFees, fn ($query) => $query->withTrashed(), fn ($query) => $query->excludeCancelled())
                ->lockForUpdate()
                ->first(['id']);

            if ($existingFee) {
                return false;
            }

            static::create($attributes);

            return true;
        });
    }

    public static function paidExistsForPeriod(int $studentId, int $feeTypeId, ?int $month = null, ?int $year = null, ?int $academicYearId = null): bool
    {
        return static::periodQuery($studentId, $feeTypeId, $month, $year, $academicYearId)
            ->where('status', 'paid')
            ->exists();
    }

    public static function findUnpaidForPeriod(int $studentId, int $feeTypeId, ?int $month = null, ?int $year = null, ?int $academicYearId = null): ?self
    {
        return static::periodQuery($studentId, $feeTypeId, $month, $year, $academicYearId)
            ->unpaid()
            ->orderBy('id')
            ->first();
    }

    public static function cancelUnpaidDuplicatesForPeriod(
        int $studentId,
        int $feeTypeId,
        ?int $month = null,
        ?int $year = null,
        ?int $exceptId = null,
        ?int $academicYearId = null
    ): int {
        return static::periodQuery($studentId, $feeTypeId, $month, $year, $academicYearId)
            ->unpaid()
            ->when($exceptId, fn (Builder $q) => $q->where('id', '!=', $exceptId))
            ->update(['status' => 'cancelled']);
    }

    public static function unpaidPeriodDuplicateGroups(): Collection
    {
        $inner = DB::table('fee_collections')
            ->whereNull('deleted_at')
            ->whereIn('status', ['pending', 'partial', 'overdue'])
            ->select('id', 'student_id', 'fee_type_id', 'month', 'year')
            ->selectRaw('CASE WHEN month IS NULL AND year IS NULL THEN academic_year_id END AS session_id');

        return DB::query()
            ->fromSub($inner, 'unpaid_fees')
            ->select('student_id', 'fee_type_id', 'month', 'year', 'session_id')
            ->selectRaw('MIN(id) AS keep_id')
            ->groupBy('student_id', 'fee_type_id', 'month', 'year', 'session_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();
    }

    /**
     * Keep the oldest unpaid row per fee period and cancel the rest.
     */
    public static function cancelAllUnpaidPeriodDuplicates(): int
    {
        $cancelled = 0;

        foreach (static::unpaidPeriodDuplicateGroups() as $group) {
            $cancelled += static::cancelUnpaidDuplicatesForPeriod(
                (int) $group->student_id,
                (int) $group->fee_type_id,
                $group->month !== null ? (int) $group->month : null,
                $group->year !== null ? (int) $group->year : null,
                (int) $group->keep_id,
                $group->session_id !== null ? (int) $group->session_id : null
            );
        }

        return $cancelled;
    }

    public static function cancelAllOrphanUnpaidDuplicates(): int
    {
        $orphanIds = static::query()
            ->unpaid()
            ->whereExists(function ($sub) {
                $sub->from('fee_collections as paid_fees')
                    ->whereColumn('paid_fees.student_id', 'fee_collections.student_id')
                    ->whereColumn('paid_fees.fee_type_id', 'fee_collections.fee_type_id')
                    ->whereColumn('paid_fees.month', 'fee_collections.month')
                    ->whereColumn('paid_fees.year', 'fee_collections.year')
                    ->where('paid_fees.status', 'paid')
                    ->whereNull('paid_fees.deleted_at');
            })
            ->pluck('id');

        $cancelled = 0;

        if ($orphanIds->isNotEmpty()) {
            $cancelled += static::query()
                ->whereIn('id', $orphanIds)
                ->update(['status' => 'cancelled']);
        }

        return $cancelled + static::cancelAllUnpaidPeriodDuplicates();
    }
}
