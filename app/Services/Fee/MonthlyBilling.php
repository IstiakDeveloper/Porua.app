<?php

namespace App\Services\Fee;

use App\Models\AcademicYear;
use App\Models\FeeCollection;
use App\Models\FeeStructure;
use App\Models\FeeWaiver;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/** The one place that decides the amount, due date and late fee of a bill. */
class MonthlyBilling
{
    public const REMARK = 'Auto-generated monthly fee';

    /** While a bill is unpaid, payment_date holds its due date. */
    public static function dueDate(int $year, int $month): Carbon
    {
        $day = (int) Setting::get('monthly_fee_due_day', 10);

        return Carbon::create($year, $month, min(28, max(1, $day ?: 10)))->startOfDay();
    }

    /** @return array{created: int, skipped: int, errors: int} */
    public function generate(int $year, int $month): array
    {
        $result = ['created' => 0, 'skipped' => 0, 'errors' => 0];
        $academicYear = AcademicYear::where('is_current', true)->first();
        $first = Carbon::create($year, $month, 1)->startOfDay();
        if (! $academicYear
            || $first->lt($academicYear->start_date->copy()->startOfMonth())
            || $first->gt($academicYear->end_date)) {
            return $result;
        }

        FeeCollection::cancelAllUnpaidPeriodDuplicates();

        $dueDate = self::dueDate($year, $month);
        $structures = FeeStructure::query()
            ->where('academic_year_id', $academicYear->id)
            ->whereHas('feeType', fn ($q) => $q->where('frequency', 'monthly'))
            ->get()->groupBy('class_id');
        $students = Student::query()->where('status', 'active')->where('academic_year_id', $academicYear->id)->get();
        $waivers = FeeWaiver::query()->activeOn($dueDate)->get()->groupBy('student_id');
        $collector = User::query()->min('id');
        $number = FeeCollection::withTrashed()->whereDate('created_at', today())->count();

        foreach ($students as $student) {
            foreach ($structures->get($student->class_id, []) as $structure) {
                try {
                    $amount = $structure->amountFor($student);
                    $discount = min($amount, $waivers->get($student->id, collect())
                        ->filter(fn (FeeWaiver $waiver) => $waiver->fee_type_id === null || $waiver->fee_type_id === $structure->fee_type_id)
                        ->map(fn (FeeWaiver $waiver) => $waiver->discountOn($amount))->max() ?? 0);

                    $bill = FeeCollection::createPendingIfAbsent([
                        'receipt_number' => 'FEE-'.date('Ymd').'-'.str_pad((string) ++$number, 6, '0', STR_PAD_LEFT),
                        'student_id' => $student->id,
                        'fee_type_id' => $structure->fee_type_id,
                        'academic_year_id' => $academicYear->id,
                        'month' => $month,
                        'year' => $year,
                        'amount' => $amount,
                        'late_fee' => 0,
                        'discount' => $discount,
                        'total_amount' => $amount - $discount,
                        'paid_amount' => 0,
                        'payment_date' => $dueDate,
                        'status' => 'pending',
                        'remarks' => self::REMARK,
                        'collected_by' => $collector,
                    ]);
                    $result[$bill ? 'created' : 'skipped']++;
                } catch (\Throwable $e) {
                    $result['errors']++;
                    Log::error("Monthly fee failed for student {$student->id}: {$e->getMessage()}");
                }
            }
        }

        return $result;
    }

    /** Marks unpaid bills overdue after their due date and adds the late fee once its grace days are over. */
    public function updateOverdue(): int
    {
        FeeCollection::cancelAllOrphanUnpaidDuplicates();

        $updated = 0;
        $bills = FeeCollection::query()->with('student')->whereHas('student')
            ->whereIn('status', ['pending', 'overdue'])
            ->whereNotNull('month')->whereNotNull('year')
            ->whereDate('payment_date', '<', today())->get();
        $structures = FeeStructure::query()->whereIn('academic_year_id', $bills->pluck('academic_year_id')->unique())->get()
            ->keyBy(fn (FeeStructure $row) => "{$row->academic_year_id}-{$row->class_id}-{$row->fee_type_id}");

        foreach ($bills as $bill) {
            $classId = $bill->class_id ?? $bill->student->class_id;
            $structure = $structures->get("{$bill->academic_year_id}-{$classId}-{$bill->fee_type_id}");
            $daysLate = (int) $bill->payment_date->diffInDays(today());

            $bill->status = 'overdue';
            if ($structure && (float) $structure->late_fee > 0 && (float) $bill->late_fee === 0.0 && $daysLate > (int) $structure->late_fee_days) {
                $bill->late_fee = $structure->late_fee;
                $bill->total_amount = (float) $bill->amount - (float) $bill->discount + (float) $structure->late_fee;
            }
            if ($bill->isDirty()) {
                $bill->save();
                $updated++;
            }
        }

        return $updated;
    }

    /** Corrects untouched automatic bills that were made with the class fee or an old due date. */
    public function repairUnpaid(): int
    {
        $repaired = 0;
        $year = AcademicYear::where('is_current', true)->value('id');
        $bills = FeeCollection::query()->with('student')->whereHas('student')
            ->where('academic_year_id', $year)
            ->whereIn('status', ['pending', 'overdue'])
            ->where('remarks', self::REMARK)
            ->where('paid_amount', 0)->where('discount', 0)->where('late_fee', 0)
            ->whereNotNull('month')->whereNotNull('year')->get();

        foreach ($bills as $bill) {
            $dueDate = self::dueDate($bill->year, $bill->month);
            $own = (float) $bill->student->monthly_fee;
            $amount = $own > 0 ? $own : (float) $bill->amount;
            $bill->fill([
                'payment_date' => $dueDate,
                'status' => $dueDate->lt(today()) ? 'overdue' : 'pending',
                'amount' => $amount,
                'total_amount' => $amount,
            ]);
            if ($bill->isDirty()) {
                $bill->save();
                $repaired++;
            }
        }

        return $repaired;
    }
}
