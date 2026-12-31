<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FeeStructure extends Model
{
    use HasFactory;

    protected $fillable = [
        'fee_type_id',
        'class_id',
        'academic_year_id',
        'amount',
        'due_date',
        'late_fee',
        'late_fee_days',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'late_fee_days' => 'integer',
            'due_date' => 'date:Y-m-d',
        ];
    }

    /** A student's own monthly fee, when set, replaces the class fee. */
    public function amountFor(Student $student): float
    {
        $own = (float) $student->monthly_fee;

        return $own > 0 && $this->feeType?->frequency === 'monthly' ? $own : (float) $this->amount;
    }

    public static function monthlyAmount(?int $classId, ?int $academicYearId): ?float
    {
        $amount = static::query()->where('class_id', $classId)->where('academic_year_id', $academicYearId)
            ->whereHas('feeType', fn ($q) => $q->where('frequency', 'monthly'))->value('amount');

        return $amount === null ? null : (float) $amount;
    }

    public function feeType()
    {
        return $this->belongsTo(FeeType::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
