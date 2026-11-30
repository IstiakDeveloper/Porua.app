<?php

namespace Tests\Unit;

use App\Services\ExamStatusService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class ExamStatusServiceTest extends TestCase
{
    public function test_resolves_status_from_dates_relative_to_reference_date(): void
    {
        $service = new ExamStatusService();
        $today = Carbon::parse('2026-11-30');

        $this->assertSame('upcoming', $service->resolveStatus('2026-12-05', '2026-12-15', null, $today));
        $this->assertSame('ongoing', $service->resolveStatus('2026-11-30', '2026-12-10', null, $today));
        $this->assertSame('ongoing', $service->resolveStatus('2026-11-25', '2026-11-30', null, $today));
        $this->assertSame('completed', $service->resolveStatus('2026-11-10', '2026-11-20', null, $today));
    }

    public function test_cancelled_status_is_preserved_regardless_of_dates(): void
    {
        $service = new ExamStatusService();
        $today = Carbon::parse('2026-11-30');

        $this->assertSame('cancelled', $service->resolveStatus('2026-12-05', '2026-12-15', 'cancelled', $today));
        $this->assertSame('cancelled', $service->resolveStatus('2026-11-25', '2026-12-05', 'cancelled', $today));
    }
}
