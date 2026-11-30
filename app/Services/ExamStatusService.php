<?php

namespace App\Services;

use App\Models\Exam;
use Carbon\CarbonInterface;

class ExamStatusService
{
    /**
     * Resolve the lifecycle status for an exam from its dates relative to today.
     * Cancelled exams remain cancelled unless explicitly restored.
     */
    public function resolveStatus(
        string|CarbonInterface $startDate,
        string|CarbonInterface $endDate,
        ?string $currentStatus = null,
        ?CarbonInterface $referenceDate = null
    ): string {
        if ($currentStatus === 'cancelled') {
            return 'cancelled';
        }

        $today = ($referenceDate ?? today())->toDateString();
        $start = $startDate instanceof CarbonInterface
            ? $startDate->toDateString()
            : substr((string) $startDate, 0, 10);
        $end = $endDate instanceof CarbonInterface
            ? $endDate->toDateString()
            : substr((string) $endDate, 0, 10);

        if ($today < $start) {
            return 'upcoming';
        }

        if ($today <= $end) {
            return 'ongoing';
        }

        return 'completed';
    }

    /**
     * Synchronize all non-cancelled exams whose stored status no longer matches their dates.
     */
    public function syncDueStatuses(?CarbonInterface $referenceDate = null): int
    {
        $today = ($referenceDate ?? today())->toDateString();
        $updated = 0;

        $updated += Exam::query()
            ->where('status', '!=', 'cancelled')
            ->where('status', '!=', 'upcoming')
            ->whereDate('start_date', '>', $today)
            ->update(['status' => 'upcoming']);

        $updated += Exam::query()
            ->where('status', '!=', 'cancelled')
            ->where('status', '!=', 'ongoing')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->update(['status' => 'ongoing']);

        $updated += Exam::query()
            ->where('status', '!=', 'cancelled')
            ->where('status', '!=', 'completed')
            ->whereDate('end_date', '<', $today)
            ->update(['status' => 'completed']);

        return $updated;
    }
}
