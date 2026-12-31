<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceAlert;
use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceCommand;
use App\Models\AttendancePin;
use App\Models\AttendancePunch;
use App\Models\AttendanceShift;
use App\Models\DeviceSetting;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\SmsSetting;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Services\Attendance\DeviceLogCleaner;
use App\Services\Attendance\DeviceRoster;
use App\Services\Attendance\DeviceUserSync;
use App\Services\Attendance\PunchRecorder;
use App\Services\Sms\SmsService;
use App\Support\BangladeshHolidays;
use App\Support\BdPhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AttendanceDeviceController extends Controller
{
    private const TIME = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'];

    public function __construct()
    {
        $this->middleware('permission:manage_device_settings');
    }

    public function index(Request $request, DeviceRoster $roster)
    {
        $settings = DeviceSetting::current();
        $people = $roster->people();
        $devices = AttendanceDevice::query()->with('users')->orderBy('id')->get();
        $commandCounts = AttendanceDeviceCommand::query()
            ->selectRaw('attendance_device_id, status, count(*) as total')->groupBy('attendance_device_id', 'status')->get()
            ->groupBy('attendance_device_id')->map(fn ($rows) => $rows->pluck('total', 'status'));
        $pinOwners = AttendancePin::query()->pluck('person_type', 'pin_key');
        $classes = SchoolClass::query()->ordered()->get(['id', 'name', 'status', 'attendance_shift_id', 'attendance_start_date']);
        $classNames = $classes->pluck('name', 'id');
        $usersByDevice = $devices->where('status', 'active')->mapWithKeys(fn ($device) => [$device->id => $device->users->keyBy('pin_key')]);

        return Inertia::render('Attendance/Devices', [
            'devices' => $devices->map(fn (AttendanceDevice $device) => [
                ...$device->only(['id', 'name', 'model', 'serial_number', 'status', 'timezone_offset', 'user_sync_enabled',
                    'log_clean_enabled', 'log_clean_days', 'last_ip', 'allowed_ips', 'firmware', 'removal_hold', 'clean_note']),
                'accept_from' => $device->accept_from?->toDateString(),
                'online' => $device->isOnline(),
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'last_punch_at' => $device->last_punch_at?->toIso8601String(),
                'last_cleaned_at' => $device->last_cleaned_at?->toIso8601String(),
                'users_read_at' => $device->users_read_at?->toIso8601String(),
                'on_device' => $device->users->filter(fn ($user) => $people->has($user->pin_key))->count(),
                'unknown_users' => $device->users->filter(fn ($user) => ! $pinOwners->has($user->pin_key))->map->only(['pin', 'name'])->values(),
                'pending' => ($commandCounts[$device->id]['pending'] ?? 0) + ($commandCounts[$device->id]['sent'] ?? 0),
                'failed' => $commandCounts[$device->id]['failed'] ?? 0,
            ]),
            'shifts' => AttendanceShift::query()->orderBy('in_time')->get(),
            'classes' => $classes->map(fn (SchoolClass $class) => [
                ...$class->only(['id', 'name', 'attendance_shift_id']),
                'attendance_start_date' => $class->attendance_start_date?->toDateString(),
            ]),
            'people' => $people->map(fn ($person, $key) => [
                ...$person,
                'class' => $classNames[$person['class_id']] ?? null,
                'devices' => $usersByDevice->map(fn ($users) => ($user = $users->get($key))
                    ? ['on' => true, 'finger' => $user->has_finger, 'face' => $user->has_face, 'card' => $user->has_card]
                    : ['on' => false]),
            ])->values(),
            'problems' => AttendancePunch::query()->with('device:id,name')->whereIn('status', ['unmatched', 'ignored', 'failed'])
                ->orderByDesc('punched_at')->limit(200)->get()
                ->map(fn ($punch) => [
                    ...$punch->only(['id', 'pin', 'status', 'note']),
                    'device' => $punch->device->name,
                    'punched_at' => $punch->punched_at->format('d M Y, h:i:s A'),
                ]),
            'server' => [
                'host' => $settings->adms_host ?: $request->getHost(),
                'port' => $settings->adms_port ?: $request->getPort(),
                'custom_host' => $settings->adms_host,
                'custom_port' => $settings->adms_port,
                'absent_after' => substr((string) $settings->auto_mark_absent_after, 0, 5),
                'staff_start' => $settings->staff_attendance_start_date?->toDateString(),
                'auto_absent' => $settings->auto_mark_absent,
                'hidden_before' => StudentAttendance::hiddenBefore(),
                'last_run' => Cache::get('attendance:last_run'),
                'your_ip' => $request->ip(),
            ],
            'teachers' => Teacher::query()->with('user:id,name')->where('status', 'active')->orderBy('id')->get()->map(fn (Teacher $teacher) => [
                'id' => $teacher->id,
                'name' => $roster->name('teacher', $teacher),
                'employee_id' => $teacher->employee_id,
                'shift_id' => $teacher->attendance_shift_id,
                'shift_from' => $teacher->attendance_shift_from?->toDateString(),
            ]),
            'rules' => [
                ...collect(['teacher_in_time', 'teacher_late_time', 'teacher_out_time', 'student_in_time', 'student_late_time'])
                    ->mapWithKeys(fn ($field) => [$field => substr((string) $settings->{$field}, 0, 5)]),
                'weekend_days' => array_map('strval', $settings->weekend_days ?? []),
                'auto_mark_late' => $settings->auto_mark_late,
                'auto_mark_early_leave' => $settings->auto_mark_early_leave,
            ],
            'holidayLists' => BangladeshHolidays::options(),
            'holidays' => Holiday::query()->orderBy('date')->get()->map(fn (Holiday $holiday) => [
                ...$holiday->only(['id', 'name', 'type', 'is_active']), 'date' => $holiday->date->toDateString(),
            ]),
            'alerts' => AttendanceAlert::query()->open()->latest('id')->get(['id', 'kind', 'message', 'created_at']),
            'sms' => $this->smsPayload($people),
        ]);
    }

    private function smsPayload($people): array
    {
        $sms = SmsSetting::current();
        $studentIds = $people->where('type', 'student')->pluck('id');
        $classes = SchoolClass::query()->withTrashed()->pluck('name', 'id');

        return [
            'settings' => [
                ...$sms->only(['enabled', 'gateway_url', 'method', 'body_type', 'success_text', 'sender_id', 'school_label', 'daily_limit',
                    'on_absent', 'on_late', 'on_in', 'on_out', 'alert_phones']),
                'params' => $sms->params ?? [],
                'headers' => $sms->headers ?? [],
                'send_from' => substr($sms->send_from, 0, 5),
                'send_until' => substr($sms->send_until, 0, 5),
                'has_api_key' => filled($sms->api_key),
                'templates' => collect(SmsSetting::TEMPLATES)->map(fn ($text, $type) => $sms->template($type)),
            ],
            'default_label' => (string) (Setting::get('school_name') ?: config('app.name')),
            'sent_today' => app(SmsService::class)->sentToday(),
            'messages' => SmsMessage::query()->with('student')->latest('id')->limit(100)->get()->map(fn (SmsMessage $message) => [
                ...$message->only(['id', 'type', 'phone', 'body', 'status', 'note', 'gateway_response']),
                'student' => $message->student?->full_name,
                'time' => ($message->attempted_at ?? $message->created_at)->format('d M, h:i A'),
            ]),
            'no_phone' => Student::query()->whereIn('id', $studentIds)->orderBy('class_id')->get()
                ->filter(fn (Student $student) => BdPhone::forStudent($student) === null)
                ->map(fn (Student $student) => [
                    'id' => $student->id, 'name' => $student->full_name, 'admission_number' => $student->admission_number, 'class' => $classes[$student->class_id] ?? null,
                ])->values(),
        ];
    }

    public function dismissAlert(AttendanceAlert $alert)
    {
        $alert->update(['resolved_at' => now()]);

        return back();
    }

    public function saveTeacherShift(Request $request)
    {
        $data = $request->validate([
            'teacher_ids' => 'required|array|min:1',
            'teacher_ids.*' => 'exists:teachers,id',
            'shift_id' => 'nullable|exists:attendance_shifts,id',
            'from' => 'required|date',
        ]);
        Teacher::query()->whereIn('id', $data['teacher_ids'])->update([
            'attendance_shift_id' => $data['shift_id'] ?? null,
            'attendance_shift_from' => $data['from'],
        ]);
        logActivity('update', 'Changed attendance shift of '.count($data['teacher_ids']).' teachers', Teacher::class);

        return back()->with('success', 'Teacher shifts saved.');
    }

    public function store(Request $request)
    {
        $data = $this->validateDevice($request);
        $device = AttendanceDevice::create($data);
        logActivity('create', "Added attendance machine {$device->name}", AttendanceDevice::class, $device->id);

        return back()->with('success', 'Machine added.');
    }

    public function update(Request $request, AttendanceDevice $device)
    {
        $device->update($this->validateDevice($request, $device));
        logActivity('update', "Updated attendance machine {$device->name}", AttendanceDevice::class, $device->id);

        return back()->with('success', 'Machine saved.');
    }

    public function destroy(AttendanceDevice $device)
    {
        if ($device->punches()->exists()) {
            return back()->with('error', 'This machine has punches. Set it to inactive instead.');
        }
        $device->delete();
        logActivity('delete', "Deleted attendance machine {$device->name}", AttendanceDevice::class, $device->id);

        return back()->with('success', 'Machine deleted.');
    }

    public function action(Request $request, AttendanceDevice $device, DeviceUserSync $sync, DeviceLogCleaner $cleaner)
    {
        $action = $request->validate(['action' => 'required|in:sync,read_users,retry_failed,approve_removal,clean_logs'])['action'];
        if ($device->status !== 'active') {
            return back()->with('error', 'Activate this machine first.');
        }

        $message = match ($action) {
            'sync' => $this->run(fn () => $sync->reconcile($device), 'User list compared. Changes are queued.'),
            'read_users' => $this->run(fn () => $sync->requestUserList($device), 'The machine will send its user list.'),
            'retry_failed' => $this->run(fn () => $device->commands()->where('status', 'failed')->whereIn('kind', ['add_user', 'delete_user'])
                ->update(['status' => 'cancelled']) && $sync->reconcile($device), 'Failed changes will be tried again.'),
            'approve_removal' => $this->run(function () use ($device, $sync) {
                $device->update(['removal_approved_until' => now()->addHour()]);
                $sync->reconcile($device);
            }, 'Removal approved.'),
            'clean_logs' => $cleaner->start($device, true) ? 'Checking the logs. They are cleared only if the server has all of them.' : null,
        };
        logActivity('update', "Attendance machine {$device->name}: {$action}", AttendanceDevice::class, $device->id);

        return $message ? back()->with('success', $message) : back()->with('error', 'The machine is offline or already busy.');
    }

    private function run(callable $work, string $message): string
    {
        $work();

        return $message;
    }

    public function saveShift(Request $request, ?AttendanceShift $shift = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('attendance_shifts')->ignore($shift)],
            'in_time' => self::TIME,
            'late_time' => [...self::TIME, 'after_or_equal:in_time'],
            'absent_after' => [...self::TIME, 'after:late_time'],
            'out_time' => ['nullable', self::TIME[1], 'after:in_time'],
        ]);
        ($shift ?? new AttendanceShift)->fill($data)->save();

        return back()->with('success', 'Shift saved.');
    }

    public function destroyShift(AttendanceShift $shift)
    {
        Teacher::query()->where('attendance_shift_id', $shift->id)->update(['attendance_shift_from' => today()]);
        $shift->delete();

        return back()->with('success', 'Shift deleted. Its classes and teachers now use the school-wide times.');
    }

    public function saveClasses(Request $request)
    {
        $data = $request->validate([
            'class_ids' => 'required|array|min:1',
            'class_ids.*' => 'exists:classes,id',
            // Empty means "leave as it is"; "none" clears the value.
            'shift' => ['nullable', Rule::in(['none', ...AttendanceShift::query()->pluck('id')->map(fn ($id) => (string) $id)])],
            'start_date' => 'nullable|date',
            'clear_start_date' => 'boolean',
        ]);
        $changes = [];
        if (filled($data['shift'] ?? null)) {
            $changes['attendance_shift_id'] = $data['shift'] === 'none' ? null : (int) $data['shift'];
        }
        if (filled($data['start_date'] ?? null) || ($data['clear_start_date'] ?? false)) {
            $changes['attendance_start_date'] = ($data['clear_start_date'] ?? false) ? null : $data['start_date'];
        }
        if ($changes === []) {
            return back()->with('error', 'Choose a shift or a start date first.');
        }
        SchoolClass::query()->whereIn('id', $data['class_ids'])->update($changes);
        logActivity('update', 'Changed attendance shift or start date of '.count($data['class_ids']).' classes', SchoolClass::class);

        return back()->with('success', 'Classes saved.');
    }

    public function saveServer(Request $request)
    {
        $data = $request->validate([
            'adms_host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'adms_port' => 'nullable|integer|between:1,65535',
            'auto_mark_absent_after' => self::TIME,
            'staff_attendance_start_date' => 'nullable|date',
            'auto_mark_absent' => 'required|boolean',
            'hidden_before' => 'nullable|date_format:Y-m-d',
        ]);
        Setting::set('student_attendance_hidden_before', $data['hidden_before'] ?? '');
        unset($data['hidden_before']);
        DeviceSetting::current()->update($data);

        return back()->with('success', 'Settings saved.');
    }

    public function retryPunches(Request $request, PunchRecorder $punches)
    {
        $pin = $request->validate(['pin' => 'nullable|string|max:24'])['pin'] ?? null;
        $count = $punches->retry($pin !== null ? AttendancePin::key($pin) : null);

        return back()->with('success', "{$count} punches checked again.");
    }

    private function validateDevice(Request $request, ?AttendanceDevice $device = null): array
    {
        $request->merge(['serial_number' => strtoupper(trim((string) $request->serial_number))]);

        return $request->validate([
            'name' => 'required|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_number' => ['required', 'regex:/^[A-Z0-9_-]{4,64}$/', Rule::unique('attendance_devices')->ignore($device)],
            'allowed_ips' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                foreach (preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $ip) {
                    [$address, $bits] = array_pad(explode('/', $ip, 2), 2, null);
                    if (! filter_var($address, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > (str_contains($address, ':') ? 128 : 32)))) {
                        $fail("{$ip} is not an IP address.");
                    }
                }
            }],
            'status' => 'required|in:pending,active,inactive',
            'timezone_offset' => 'required|numeric|between:-12,14',
            'accept_from' => 'required|date',
            'user_sync_enabled' => 'required|boolean',
            'log_clean_enabled' => 'required|boolean',
            'log_clean_days' => 'required|integer|between:1,60',
        ]);
    }
}
