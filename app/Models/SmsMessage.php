<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'event_date' => 'date:Y-m-d',
            'available_at' => 'datetime',
            'expires_at' => 'datetime',
            'attempted_at' => 'datetime',
        ];
    }

    public function student()
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
