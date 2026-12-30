<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceShift extends Model
{
    protected $table = 'attendance_shifts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
        ];
    }

    public function classes()
    {
        return $this->hasMany(SchoolClass::class, 'attendance_shift_id');
    }
}
