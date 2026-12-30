<?php

namespace App\Services\Attendance;

use App\Models\AttendanceAlert;
use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Models\AttendanceShift;
use App\Models\DeviceSetting;
use App\Models\Notification;
use App\Models\User;
use App\Services\Sms\SmsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/** Tells admins about machine problems: once per problem, closed when it is over. */
class DeviceAlerts
{
    private const OFFLINE_MINUTES = 15;

    public function check(): void
    {
        $schoolTime = $this->isSchoolTime();

        foreach (AttendanceDevice::query()->active()->get() as $device) {
            if ($device->last_seen_at?->gte(now()->subMinutes(self::OFFLINE_MINUTES))) {
                $this->resolve('offline', $device);
            } elseif ($schoolTime) {
                $this->raise('offline', $device, "{$device->name} is offline. Check its power and internet.", true);
            }

            if ($device->clean_note && preg_match('/^(Not cleaned|Skipped|The machine refused)/', $device->clean_note)) {
                $this->raise('clean', $device, "{$device->name}: {$device->clean_note}", true);
            } else {
                $this->resolve('clean', $device);
            }

            if ($this->clockIsWrong($device)) {
                $this->raise('clock', $device, "{$device->name} has the wrong time. Correct the clock on the machine.", true);
            } else {
                $this->resolve('clock', $device);
            }
        }

        // Switched-off machines need no attention.
        AttendanceAlert::query()->open()->whereNotNull('attendance_device_id')
            ->whereDoesntHave('device', fn ($q) => $q->where('status', 'active'))->update(['resolved_at' => now()]);
        AttendanceAlert::query()->open()->where('kind', 'sms_limit')->where('created_at', '<', today())->update(['resolved_at' => now()]);
    }

    private function isSchoolTime(): bool
    {
        $settings = DeviceSetting::current();
        if (! $settings->isWorkingDay(today()->toDateString())) {
            return false;
        }
        $shifts = AttendanceShift::query()->get();
        $clock = fn ($time) => Carbon::parse($time)->format('H:i:s');
        $start = $shifts->pluck('in_time')->push($settings->teacher_in_time, $settings->student_in_time)->filter()->map($clock)->min();
        $end = $shifts->pluck('out_time')->push($settings->teacher_out_time)->filter()->map($clock)->max();
        $now = now()->format('H:i:s');

        return $start && $end && $now >= $start && $now <= $end;
    }

    /** Ahead: a punch from the future. Behind: a live punch that looks old although the machine stayed online. */
    private function clockIsWrong(AttendanceDevice $device): bool
    {
        $punch = AttendancePunch::query()->where('attendance_device_id', $device->id)
            ->where('created_at', '>=', now()->subHours(12))->orderByDesc('id')->first();
        if (! $punch) {
            return false;
        }
        $behind = $punch->punched_at->diffInMinutes($punch->created_at, false);

        return $behind < -10
            || ($behind > 15 && $punch->punched_at->isSameDay($punch->created_at) && $device->online_since?->lte($punch->punched_at));
    }

    public function raise(string $kind, ?AttendanceDevice $device, string $message, bool $sms = false): void
    {
        $message = mb_substr($message, 0, 500);
        $open = AttendanceAlert::query()->open()->where('kind', $kind)->where('attendance_device_id', $device?->id)->first();
        if ($open) {
            if ($open->message !== $message) {
                $open->update(['message' => $message]);
            }

            return;
        }

        AttendanceAlert::query()->create(['kind' => $kind, 'attendance_device_id' => $device?->id, 'message' => $message]);

        try {
            foreach ($this->admins() as $userId) {
                Notification::query()->create([
                    'user_id' => $userId, 'type' => 'attendance_alert', 'title' => 'Attendance machine', 'message' => $message, 'is_read' => false,
                ]);
            }
            if ($sms) {
                app(SmsService::class)->queueAlert($kind.':'.($device?->id ?? 0), $message);
            }
        } catch (\Throwable $e) {
            Log::error('Attendance alert could not be sent', ['kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    public function resolve(string $kind, ?AttendanceDevice $device): void
    {
        AttendanceAlert::query()->open()->where('kind', $kind)->where('attendance_device_id', $device?->id)->update(['resolved_at' => now()]);
    }

    /** @return list<int> */
    private function admins(): array
    {
        return User::query()->where('status', 'active')->whereHas('roles', fn ($role) => $role
            ->whereIn('slug', ['super-admin', 'super_admin', 'principal', 'admin'])
            ->orWhereHas('permissions', fn ($permission) => $permission->where('slug', 'manage_device_settings')))
            ->pluck('id')->all();
    }
}
