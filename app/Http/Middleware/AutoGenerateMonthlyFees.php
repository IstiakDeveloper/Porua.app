<?php

namespace App\Http\Middleware;

use App\Services\Fee\MonthlyBilling;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AutoGenerateMonthlyFees
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only trigger once per hour, and run AFTER the HTTP response is sent
        // so user navigation is never blocked by fee generation.
        $cacheKey = 'fee_generation_check_' . now()->format('Y-m-d-H');

        if (Cache::add($cacheKey, true, now()->addHour())) {
            dispatch(function () {
                try {
                    $billing = app(MonthlyBilling::class);
                    $billing->generate(now()->year, now()->month);
                    $billing->updateOverdue();
                } catch (\Throwable $e) {
                    Log::error('Auto fee generation failed: ' . $e->getMessage());
                }
            })->afterResponse();
        }

        return $next($request);
    }
}
