<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class InstituteController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();

        $settings = Setting::whereIn('key', [
            'institute_name',
            'school_name',
            'school_code',
            'school_email',
            'school_phone',
            'school_address',
            'school_website',
            'school_logo',
            'currency_symbol',
            'institute_type',
        ])->pluck('value', 'key')->toArray();

        $name = ! empty($settings['institute_name'])
            ? $settings['institute_name']
            : (! empty($settings['school_name']) ? $settings['school_name'] : config('app.name', 'Porua.app'));

        $logo = $settings['school_logo'] ?? null;
        $logoUrl = $logo
            ? (str_starts_with($logo, 'http') ? $logo : asset('storage/'.$logo))
            : url('/logo.png');

        $mode = $settings['institute_type'] ?? 'school';
        if (! in_array($mode, ['school', 'coaching', 'hybrid'], true)) {
            $mode = 'school';
        }

        $enabledModules = [
            'attendance' => true,
            'exams' => true,
            'results' => true,
            'fees' => true,
            'notices' => true,
            'batches' => in_array($mode, ['coaching', 'hybrid'], true),
        ];

        return response()->json([
            'data' => [
                'code' => $settings['school_code'] ?? 'PORUA',
                'name' => $name,
                'logo_url' => $logoUrl,
                'institute_mode' => $mode,
                'timezone' => config('mobile.timezone', 'Asia/Dhaka'),
                'currency_code' => config('mobile.currency_code', 'BDT'),
                'currency_symbol' => $settings['currency_symbol'] ?? '৳',
                'support_contact' => [
                    'phone' => $settings['school_phone'] ?? '',
                    'email' => $settings['school_email'] ?? '',
                    'address' => $settings['school_address'] ?? '',
                    'website' => $settings['school_website'] ?? '',
                ],
                'enabled_modules' => $enabledModules,
                'maintenance_mode' => (bool) config('mobile.maintenance_mode', false),
                'supported_versions' => [
                    'android' => [
                        'min_version' => config('mobile.min_supported_version.android', '1.0.0'),
                        'latest_version' => config('mobile.latest_version.android', '1.0.0'),
                    ],
                    'ios' => [
                        'min_version' => config('mobile.min_supported_version.ios', '1.0.0'),
                        'latest_version' => config('mobile.latest_version.ios', '1.0.0'),
                    ],
                ],
            ],
            'meta' => [
                'api_version' => config('mobile.api_version', 'v1'),
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $requestId,
            ],
        ])->header('X-Request-Id', $requestId);
    }
}
