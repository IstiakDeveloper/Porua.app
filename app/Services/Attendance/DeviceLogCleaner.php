<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceCommand;

/**
 * Empties a machine's punch log only after proving the server holds all of it:
 * re-read the logs, ask the machine for its log count, compare, then clear.
 */
class DeviceLogCleaner
{
    public function start(AttendanceDevice $device, bool $force = false): bool
    {
        $busy = $device->commands()->whereIn('kind', ['read_logs', 'info', 'clear_logs'])
            ->whereIn('status', AttendanceDeviceCommand::OPEN)->exists();
        $since = $device->last_cleaned_at ?? $device->created_at;
        $due = $device->log_clean_enabled && $since->lte(now()->subDays($device->log_clean_days));

        if ($device->status !== 'active' || $busy || (! $force && ! $due)) {
            return false;
        }
        if (! $device->isOnline()) {
            $device->update(['clean_note' => 'Skipped: the machine was offline.']);

            return false;
        }

        $from = $since->copy()->subDay()->format('Y-m-d H:i:s');
        $to = now()->addDay()->format('Y-m-d H:i:s');
        $device->commands()->create(['kind' => 'read_logs', 'body' => "DATA QUERY ATTLOG StartTime={$from}\tEndTime={$to}"]);
        // Give the machine time to upload before asking for its count.
        $device->commands()->create(['kind' => 'info', 'body' => 'INFO', 'available_at' => now()->addMinutes(10)]);
        $device->update(['clean_note' => 'Checking logs before cleaning.', 'log_count' => null, 'log_count_at' => null]);

        return true;
    }

    /** @param array<string, string> $info */
    public function infoReceived(AttendanceDevice $device, array $info): void
    {
        $count = $info['transactioncount'] ?? $info['attlogcount'] ?? null;
        if (is_numeric($count)) {
            $device->update(['log_count' => (int) $count, 'log_count_at' => now()]);
        }

        if (! $this->stillSafe($device)) {
            return;
        }

        $device->commands()->create(['kind' => 'clear_logs', 'body' => 'CLEAR LOG']);
    }

    public function stillSafe(AttendanceDevice $device): bool
    {
        $device->refresh();

        if ($device->log_count === null || ! $device->log_count_at?->gte(now()->subMinutes(15))) {
            return $this->refuse($device, 'Not cleaned: the machine did not report its log count.');
        }
        if ($device->last_punch_at?->gte(now()->subMinutes(10))) {
            return $this->refuse($device, 'Not cleaned: someone punched in the last 10 minutes.');
        }

        // Everything on the machine was recorded after the previous clean.
        $stored = $device->punches()
            ->when($device->last_cleaned_at, fn ($q) => $q->where('created_at', '>=', $device->last_cleaned_at))
            ->count();
        if ($stored < $device->log_count) {
            return $this->refuse($device, "Not cleaned: machine has {$device->log_count} logs, server has {$stored}.");
        }

        return true;
    }

    private function refuse(AttendanceDevice $device, string $note): bool
    {
        $device->update(['clean_note' => $note]);

        return false;
    }

    public function cleared(AttendanceDevice $device): void
    {
        $device->update(['last_cleaned_at' => now(), 'log_count' => 0, 'log_count_at' => now(), 'clean_note' => null]);
    }
}
