<?php

use App\Models\AttendanceDevice;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;

// Monday 1 February 2027, a school day.
const DAY = '2027-02-01';

function at(string $time, string $date = DAY): void
{
    Carbon::setTestNow(Carbon::parse($date.' '.$time));
}

function newUser(string $name): User
{
    return User::create(['name' => $name, 'email' => uniqid().'@example.test', 'password' => 'x', 'status' => 'active']);
}

function newStudent(string $number, array $values = []): Student
{
    return Student::create($values + [
        'user_id' => newUser('S'.$number)->id, 'academic_year_id' => test()->year->id, 'class_id' => test()->class->id,
        'section_id' => test()->section->id, 'admission_number' => $number, 'first_name' => 'Student', 'last_name' => $number,
        'date_of_birth' => '2018-01-01', 'gender' => 'male', 'present_address' => 'x', 'admission_date' => '2027-01-01', 'status' => 'active',
    ]);
}

function newTeacher(string $number): Teacher
{
    return Teacher::create([
        'user_id' => newUser('T'.$number)->id, 'employee_id' => $number, 'first_name' => 'Teacher', 'last_name' => $number,
        'date_of_birth' => '1990-01-01', 'gender' => 'female', 'phone' => '0', 'present_address' => 'x', 'joining_date' => '2026-01-01', 'status' => 'active',
    ]);
}

function machine(string $serial): AttendanceDevice
{
    return AttendanceDevice::create([
        'serial_number' => $serial, 'name' => $serial,
        'status' => 'active', 'accept_from' => '2027-01-01', 'users_read_at' => now()->subHour(),
    ])->refresh();
}

function punch(AttendanceDevice $device, string $lines, string $stamp = '1')
{
    return test()->call('POST', "/iclock/cdata?SN={$device->serial_number}&table=ATTLOG&Stamp={$stamp}", content: $lines);
}

function statusOf(Student $student, string $date = DAY): ?string
{
    return StudentAttendance::where('student_id', $student->id)->whereDate('date', $date)->value('status');
}

function online(AttendanceDevice ...$devices): void
{
    foreach ($devices as $device) {
        $device->update(['last_seen_at' => now(), 'online_since' => now()->subHours(3)]);
    }
}

function superAdmin(): User
{
    $user = newUser('Boss');
    $user->roles()->attach(Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']));

    return $user;
}
