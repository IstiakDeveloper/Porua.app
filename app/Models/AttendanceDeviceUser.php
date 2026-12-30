<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceDeviceUser extends Model
{
    protected $table = 'attendance_device_users';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'has_finger' => 'boolean',
            'has_face' => 'boolean',
            'has_card' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }
}
