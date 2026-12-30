<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\IpUtils;

class AttendanceDevice extends Model
{
    protected $table = 'attendance_devices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'log_count_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'online_since' => 'datetime',
            'last_punch_at' => 'datetime',
            'users_read_at' => 'datetime',
            'last_reconciled_at' => 'datetime',
            'removal_approved_until' => 'datetime',
            'last_cleaned_at' => 'datetime',
            'accept_from' => 'date:Y-m-d',
            'user_sync_enabled' => 'boolean',
            'log_clean_enabled' => 'boolean',
            'timezone_offset' => 'float',
        ];
    }

    public const ONLINE_MINUTES = 5;

    public function users()
    {
        return $this->hasMany(AttendanceDeviceUser::class);
    }

    public function commands()
    {
        return $this->hasMany(AttendanceDeviceCommand::class);
    }

    public function punches()
    {
        return $this->hasMany(AttendancePunch::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function isOnline(): bool
    {
        return (bool) $this->last_seen_at?->gte(now()->subMinutes(self::ONLINE_MINUTES));
    }

    /** Empty list: any address may connect. */
    public function acceptsIp(?string $ip): bool
    {
        $allowed = preg_split('/[\s,]+/', (string) $this->allowed_ips, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $allowed === [] || ($ip !== null && IpUtils::checkIp($ip, $allowed));
    }

    public function markSeen(?string $ip): void
    {
        if (! $this->isOnline()) {
            $this->online_since = now();
        }
        $this->last_seen_at = now();
        $this->last_ip = $ip;
        $this->save();
    }
}
