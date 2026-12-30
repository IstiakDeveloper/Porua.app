<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendancePunch extends Model
{
    protected $table = 'attendance_punches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
        ];
    }

    public function device()
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }
}
