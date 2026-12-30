<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceAlert extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function device()
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('resolved_at');
    }
}
