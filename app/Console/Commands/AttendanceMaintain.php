<?php

namespace App\Console\Commands;

use App\Models\AttendanceDevice;
use App\Services\Attendance\AbsentMarker;
use App\Services\Attendance\DeviceAlerts;
use App\Services\Attendance\DeviceLogCleaner;
use App\Services\Attendance\DeviceUserSync;
use App\Services\Attendance\PunchRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class AttendanceMaintain extends Command
{
    protected $signature = 'attendance:maintain {--clean : Start the nightly log cleaning check}';

    protected $description = 'Sync machine users, finish waiting punches and mark absences';

    public function handle(DeviceUserSync $sync, PunchRecorder $punches, AbsentMarker $absent, DeviceLogCleaner $cleaner, DeviceAlerts $alerts): int
    {
        $devices = AttendanceDevice::query()->active()->get();

        if ($this->option('clean')) {
            $devices->each(fn (AttendanceDevice $device) => $cleaner->start($device));

            return self::SUCCESS;
        }

        $devices->each(fn (AttendanceDevice $device) => $sync->reconcile($device));
        $punches->retryRecent();
        $this->info('Marked absent: '.$absent->run());
        $alerts->check();
        Cache::put('attendance:last_run', now()->toIso8601String());

        return self::SUCCESS;
    }
}
