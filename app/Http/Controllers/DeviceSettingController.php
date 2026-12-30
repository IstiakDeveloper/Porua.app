<?php

namespace App\Http\Controllers;

use App\Models\DeviceSetting;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DeviceSettingController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:manage_device_settings');
    }

    /**
     * Display device settings page
     */
    public function index()
    {
        $settings = DeviceSetting::current();

        // Format time fields to H:i for frontend
        $settings->teacher_in_time = substr($settings->teacher_in_time, 0, 5);
        $settings->teacher_out_time = substr($settings->teacher_out_time, 0, 5);
        $settings->teacher_late_time = substr($settings->teacher_late_time ?? '08:30:00', 0, 5);
        $settings->student_in_time = substr($settings->student_in_time, 0, 5);
        $settings->student_late_time = substr($settings->student_late_time ?? '09:00:00', 0, 5);

        // Ensure weekend_days is an array of strings
        if (is_string($settings->weekend_days)) {
            $settings->weekend_days = json_decode($settings->weekend_days, true);
        }
        $settings->weekend_days = array_map('strval', $settings->weekend_days ?? ['5', '6']);

        $holidays = Holiday::active()
            ->orderBy('date')
            ->get();

        return Inertia::render('Settings/DeviceSettings', [
            'settings' => $settings,
            'holidays' => $holidays,
        ]);
    }

    /**
     * Update teacher rules only
     */
    public function updateTeacher(Request $request)
    {
        $validated = $request->validate([
            'teacher_in_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
            'teacher_out_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
            'teacher_late_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
        ]);

        // Normalize time format
        foreach ($validated as $field => $value) {
            if (strlen($value) == 5) {
                $validated[$field] = $value . ':00';
            }
        }

        $settings = DeviceSetting::current();
        $settings->update($validated);

        return back()->with('success', 'Teacher rules updated successfully!');
    }

    /**
     * Update student rules only
     */
    public function updateStudent(Request $request)
    {
        $validated = $request->validate([
            'student_in_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
            'student_late_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
        ]);

        // Normalize time format
        foreach ($validated as $field => $value) {
            if (strlen($value) == 5) {
                $validated[$field] = $value . ':00';
            }
        }

        $settings = DeviceSetting::current();
        $settings->update($validated);

        return back()->with('success', 'Student rules updated successfully!');
    }

    /**
     * Update weekend days only
     */
    public function updateWeekend(Request $request)
    {
        $validated = $request->validate([
            'weekend_days' => 'required|array',
            'weekend_days.*' => 'string',
        ]);

        $settings = DeviceSetting::current();
        $settings->update($validated);

        return back()->with('success', 'Weekend days updated successfully!');
    }

    /**
     * Update automation settings only
     */
    public function updateAutomation(Request $request)
    {
        $validated = $request->validate([
            'auto_mark_present' => 'boolean',
            'auto_mark_absent' => 'boolean',
            'auto_mark_late' => 'boolean',
            'auto_mark_early_leave' => 'boolean',
            'sms_on_present' => 'boolean',
            'sms_on_absent' => 'boolean',
            'sms_on_late' => 'boolean',
            'sms_on_early_leave' => 'boolean',
        ]);

        $settings = DeviceSetting::current();
        $settings->update($validated);

        return back()->with('success', 'Automation settings updated successfully!');
    }

    /**
     * Store a new holiday
     */
    public function storeHoliday(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'type' => 'required|in:public,optional,school',
            'description' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ]);

        $holiday = Holiday::create($validated);

        return back()->with('success', 'Holiday added successfully!');
    }

    /**
     * Update a holiday
     */
    public function updateHoliday(Request $request, Holiday $holiday)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'date' => 'required|date',
            'type' => 'required|in:public,optional,school',
            'description' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ]);

        $holiday->update($validated);

        return back()->with('success', 'Holiday updated successfully!');
    }

    /**
     * Delete a holiday
     */
    public function destroyHoliday(Holiday $holiday)
    {
        $holiday->delete();

        return back()->with('success', 'Holiday deleted successfully!');
    }
}
