<?php

namespace App\Http\Controllers;

use App\Models\DeviceSetting;
use App\Models\Holiday;
use App\Support\BangladeshHolidays;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeviceSettingController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:manage_device_settings');
    }

    /**
     * The rules now live on the attendance settings page
     */
    public function index()
    {
        return redirect('/attendance-devices?tab=times');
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
     * Add the chosen entries of a published list. Dates that already have a holiday are left alone.
     */
    public function importHolidays(Request $request)
    {
        $data = $request->validate([
            'list' => ['required', Rule::in(array_keys(BangladeshHolidays::LISTS))],
            'starts' => 'required|array|min:1',
            'starts.*' => 'date_format:Y-m-d',
        ]);

        $days = BangladeshHolidays::days($data['list'], $data['starts']);
        $taken = Holiday::query()->whereIn('date', array_keys($days))->get()->map(fn (Holiday $holiday) => $holiday->date->toDateString())->all();
        $new = array_diff_key($days, array_flip($taken));

        DB::transaction(function () use ($new) {
            foreach ($new as $date => $day) {
                Holiday::create($day + ['date' => $date, 'is_active' => true]);
            }
        });
        logActivity('create', 'Added '.count($new).' holidays from '.BangladeshHolidays::LISTS[$data['list']]['label'], Holiday::class);
        $skipped = count($days) - count($new);

        return back()->with('success', 'Holidays added: '.count($new).'.'.($skipped ? " Already there and not changed: {$skipped}." : ''));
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
