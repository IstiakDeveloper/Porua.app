<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendancePin extends Model
{
    protected $table = 'attendance_pins';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
        ];
    }

    /** Machines may drop leading zeros, so 03 and 3 are the same person. */
    public static function key(string $pin): string
    {
        $pin = trim($pin);

        return ctype_digit($pin) ? (ltrim($pin, '0') ?: '0') : strtoupper($pin);
    }
}
