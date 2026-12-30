<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\SmsMessage;
use App\Models\SmsSetting;
use App\Services\Sms\SmsService;
use App\Support\BdPhone;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class SmsController extends Controller
{
    private const TIME = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

    public function __construct()
    {
        $this->middleware('permission:manage_device_settings');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'gateway_url' => 'required_if:enabled,true|nullable|url:http,https|max:500',
            'method' => 'required|in:get,post',
            'body_type' => 'required|in:form,json',
            'params' => 'array|max:20',
            'params.*.name' => 'required|string|max:100',
            'params.*.value' => 'nullable|string|max:500',
            'headers' => 'array|max:10',
            'headers.*.name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9-]+$/'],
            'headers.*.value' => ['nullable', 'string', 'max:500', 'not_regex:/[\r\n]/'],
            'success_text' => 'nullable|string|max:190',
            'api_key' => 'nullable|string|max:1000',
            'clear_api_key' => 'boolean',
            'sender_id' => 'nullable|string|max:100',
            'school_label' => 'nullable|string|max:60',
            'daily_limit' => 'required|integer|between:1,20000',
            'send_from' => self::TIME,
            'send_until' => [...self::TIME, 'after:send_from'],
            'on_absent' => 'required|boolean',
            'on_late' => 'required|boolean',
            'on_in' => 'required|boolean',
            'on_out' => 'required|boolean',
            'templates' => 'array',
            'templates.*' => 'nullable|string|max:300',
            'alert_phones' => ['nullable', 'string', 'max:190', function ($attribute, $value, $fail) {
                foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $phone) {
                    if (! BdPhone::normalize($phone)) {
                        $fail("{$phone} is not a mobile number.");
                    }
                }
            }],
        ]);

        $changes = Arr::except($data, ['api_key', 'clear_api_key']);
        $changes['templates'] = Arr::only($data['templates'] ?? [], array_keys(SmsSetting::TEMPLATES));
        // An empty key field means "keep the saved key"; the key itself is never sent to the browser.
        if (filled($data['api_key'] ?? null)) {
            $changes['api_key'] = $data['api_key'];
        } elseif ($data['clear_api_key'] ?? false) {
            $changes['api_key'] = null;
        }
        SmsSetting::current()->update($changes);
        logActivity('update', 'Changed SMS settings', SmsSetting::class);

        return back()->with('success', 'SMS settings saved.');
    }

    public function test(Request $request, SmsService $sms)
    {
        $phone = BdPhone::normalize($request->validate(['phone' => 'required|string|max:20'])['phone']);
        if (! $phone) {
            return back()->withErrors(['phone' => 'Enter a mobile number like 01712345678.']);
        }
        if (blank(SmsSetting::current()->gateway_url)) {
            return back()->withErrors(['phone' => 'Save the gateway address first.']);
        }
        $message = $sms->sendTest($phone);

        return $message->status === 'sent'
            ? back()->with('success', 'The gateway accepted the test SMS. Check that it reached the phone.')
            : back()->with('error', 'Test SMS failed: '.$message->note);
    }

    public function retry(SmsMessage $message)
    {
        if ($message->status !== 'failed' || $message->type === 'test' || ($message->type !== 'fee' && ! $message->event_date->isToday())) {
            return back()->with('error', 'This SMS is too old to send again.');
        }
        $message->update(['status' => 'pending', 'note' => null, 'available_at' => now(), 'expires_at' => now()->endOfDay()]);

        return back()->with('success', 'The SMS will be tried again.');
    }
}
