<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceDeviceCommand extends Model
{
    protected $table = 'attendance_device_commands';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'available_at' => 'datetime',
            'sent_at' => 'datetime',
            'acked_at' => 'datetime',
        ];
    }

    public const OPEN = ['pending', 'sent'];

    public function device()
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }
}
