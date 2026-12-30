<?php

use App\Models\AcademicYear;
use App\Models\AttendanceDevice;
use App\Models\AttendancePin;
use App\Models\AttendancePunch;
use App\Models\AttendanceShift;
use App\Models\Campus;
use App\Models\DeviceSetting;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use App\Services\Attendance\AbsentMarker;
use App\Services\Attendance\DeviceUserSync;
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

function machine(string $serial, int $campus): AttendanceDevice
{
    return AttendanceDevice::create([
        'serial_number' => $serial, 'name' => $serial, 'campus_id' => Campus::orderBy('id')->skip($campus - 1)->first()->id,
        'status' => 'active', 'accept_from' => '2027-01-01', 'users_read_at' => now()->subHour(),
    ])->refresh();
}

function punch(AttendanceDevice $device, string $lines, string $stamp = '1')
{
    return test()->call('POST', "/iclock/cdata?SN={$device->serial_number}&table=ATTLOG&Stamp={$stamp}", content: $lines);
}

function poll(AttendanceDevice $device): array
{
    AttendanceDevice::whereKey($device->id)->update(['last_reconciled_at' => null]);
    $body = trim(test()->get("/iclock/getrequest?SN={$device->serial_number}")->assertOk()->getContent());

    return $body === 'OK' ? [] : explode("\n", $body);
}

function answer(AttendanceDevice $device, array $lines, int $return = 0): void
{
    $body = implode("\n", array_map(fn ($line) => 'ID='.explode(':', $line)[1]."&Return={$return}&CMD=DATA", $lines));
    test()->call('POST', "/iclock/devicecmd?SN={$device->serial_number}", content: $body)->assertOk();
}

function statusOf(Student $student, string $date = DAY): ?string
{
    return StudentAttendance::where('student_id', $student->id)->whereDate('date', $date)->value('status');
}

beforeEach(function () {
    at('07:00:00');
    $this->year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_current' => true, 'status' => 'active']);
    $this->class = SchoolClass::create(['name' => 'One', 'numeric_value' => 1, 'order' => 1, 'status' => 'active']);
    $this->section = Section::create(['class_id' => $this->class->id, 'name' => 'A', 'capacity' => 50, 'status' => 'active']);
    DeviceSetting::current()->update([
        'teacher_in_time' => '08:00:00', 'teacher_out_time' => '13:00:00', 'teacher_late_time' => '08:45:00',
        'student_in_time' => '08:45:00', 'student_late_time' => '09:00:00', 'weekend_days' => [5, 6], 'auto_mark_absent' => true, 'auto_mark_absent_after' => '10:00:00',
    ]);
    $this->one = machine('AAA1', 1);
    $this->two = machine('BBB2', 2);
});

afterEach(fn () => Carbon::setTestNow());

test('early and on-time students are present and only later ones are late', function () {
    [$a, $b, $c] = [newStudent('270001'), newStudent('270002'), newStudent('270003')];
    at('11:00:00');
    punch($this->one, "270001\t".DAY." 08:20:00\t0\t1\n270002\t".DAY." 08:44:00\t0\t15\n270003\t".DAY." 09:10:00\t0\t1\n")->assertOk()->assertSee('OK: 3');

    expect([statusOf($a), statusOf($b), statusOf($c)])->toBe(['present', 'present', 'late']);
});

test('a class uses the times of its own shift', function () {
    $shift = AttendanceShift::create(['name' => 'Day', 'in_time' => '11:00', 'late_time' => '11:15', 'absent_after' => '12:00', 'out_time' => '15:00']);
    $this->class->update(['attendance_shift_id' => $shift->id]);
    [$a, $b] = [newStudent('270001'), newStudent('270002')];
    at('12:00:00');
    punch($this->one, "270001\t".DAY." 11:05:00\n270002\t".DAY.' 11:40:00');

    expect(statusOf($a))->toBe('present')->and(statusOf($b))->toBe('late');
});

test('punches at two campuses make one day, in any order and without duplicates', function () {
    $student = newStudent('270001');
    at('16:00:00');
    punch($this->two, "270001\t".DAY.' 15:00:00');
    punch($this->one, "270001\t".DAY." 08:40:00\n270001\t".DAY.' 09:10:00');
    punch($this->one, "270001\t".DAY." 08:40:00\n270001\t".DAY.' 09:10:00');

    $row = StudentAttendance::where('student_id', $student->id)->sole();
    expect($row->in_time->format('H:i'))->toBe('08:40')->and($row->out_time->format('H:i'))->toBe('15:00')
        ->and(AttendancePunch::count())->toBe(3);
});

test('a second punch within an hour is not a check-out', function () {
    $student = newStudent('270001');
    at('16:00:00');
    punch($this->one, "270001\t".DAY." 08:40:00\n270001\t".DAY.' 09:39:00');
    expect(StudentAttendance::where('student_id', $student->id)->sole()->out_time)->toBeNull();
    punch($this->one, "270001\t".DAY.' 09:40:00');
    expect(StudentAttendance::where('student_id', $student->id)->sole()->out_time->format('H:i'))->toBe('09:40');
});

test('a punch corrects an absent mark but keeps a manual leave', function () {
    [$a, $b] = [newStudent('270001'), newStudent('270002')];
    $base = ['class_id' => $this->class->id, 'section_id' => $this->section->id, 'academic_year_id' => $this->year->id, 'date' => DAY];
    StudentAttendance::create($base + ['student_id' => $a->id, 'status' => 'absent']);
    StudentAttendance::create($base + ['student_id' => $b->id, 'status' => 'leave', 'marked_by' => newUser('Admin')->id]);
    at('11:00:00');
    punch($this->one, "270001\t".DAY." 10:30:00\n270002\t".DAY.' 08:30:00');

    expect(statusOf($a))->toBe('late')->and(statusOf($b))->toBe('leave');
});

test('unknown numbers are kept and used once the person is added', function () {
    at('11:00:00');
    punch($this->one, "270009\t".DAY.' 08:30:00')->assertOk();
    expect(AttendancePunch::sole()->status)->toBe('unmatched');

    $student = newStudent('270009');
    $this->artisan('attendance:maintain')->assertSuccessful();
    expect(AttendancePunch::sole()->status)->toBe('processed')->and(statusOf($student))->toBe('present');
});

test('unapproved machines are listed but their punches are refused', function () {
    $this->call('POST', '/iclock/cdata?SN=NEW12345&table=ATTLOG', content: "1\t".DAY.' 08:00:00')->assertForbidden();
    expect(AttendanceDevice::where('serial_number', 'NEW12345')->value('status'))->toBe('pending')
        ->and(AttendancePunch::count())->toBe(0);
});

test('old punches and a wrong machine clock never touch attendance', function () {
    newStudent('270001');
    newTeacher('07');
    punch($this->one, "7\t2026-12-20 08:00:00\n270001\t2027-06-01 08:00:00");
    expect(AttendancePunch::pluck('status')->unique()->all())->toBe(['ignored'])
        ->and(StudentAttendance::count() + TeacherAttendance::count())->toBe(0);
});

test('active people are added to both machines and leavers are removed', function () {
    $student = newStudent('270001');
    newTeacher('07');
    newStudent('260001', ['academic_year_id' => AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => false, 'status' => 'active'])->id]);

    foreach ([$this->one, $this->two] as $device) {
        $lines = poll($device);
        expect(implode($lines))->toContain('PIN=270001')->toContain('PIN=07')->not->toContain('260001');
        answer($device, $lines);
        expect(poll($device))->toBe([]);
    }

    $student->update(['status' => 'suspended']);
    foreach ([$this->one, $this->two] as $device) {
        $lines = poll($device);
        expect($lines)->toHaveCount(1)->and($lines[0])->toEndWith('DATA DELETE USERINFO PIN=270001');
        answer($device, $lines);
    }

    $student->update(['status' => 'active']);
    expect(implode(poll($this->one)))->toContain('DATA UPDATE USERINFO PIN=270001');
});

test('promotion into the current session adds a student', function () {
    $old = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => false, 'status' => 'active']);
    $student = newStudent('260001', ['academic_year_id' => $old->id]);
    expect(poll($this->one))->toBe([]);
    $student->update(['academic_year_id' => $this->year->id]);
    expect(implode(poll($this->one)))->toContain('PIN=260001');
});

test('existing machine users are read first and unknown ones are left alone', function () {
    newTeacher('07');
    $this->one->update(['users_read_at' => null]);
    $lines = poll($this->one);
    expect($lines[0])->toContain('DATA QUERY USERINFO');
    $this->call('POST', '/iclock/cdata?SN=AAA1&table=OPERLOG', content: "USER PIN=7\tName=Old\tPri=0\nFP PIN=7\tFID=1\tSize=9\tValid=1\tTMP=SECRET\nUSER PIN=555\tName=Stranger\tPri=0");
    answer($this->one, $lines);
    $this->travel(31)->seconds();

    expect(poll($this->one))->toBe([])
        ->and($this->one->users()->where('pin_key', '7')->sole()->has_finger)->toBeTrue()
        ->and($this->one->users()->where('pin_key', '555')->exists())->toBeTrue();
});

test('a mass removal waits for approval', function () {
    $students = collect(range(1, 30))->map(fn ($i) => newStudent((string) (270000 + $i)));
    $students->each(fn ($s) => app(DeviceUserSync::class)->rememberUser($this->one, $s->admission_number));
    app(\App\Services\Attendance\DeviceRoster::class)->people();
    Student::query()->update(['status' => 'passed']);

    expect(poll($this->one))->toBe([])->and($this->one->refresh()->removal_hold)->toBe(30);
    $this->one->update(['removal_approved_until' => now()->addHour()]);
    expect(poll($this->one))->toHaveCount(DeviceUserSync::BATCH);
});

test('a refused command is retried three times, then reported', function () {
    newTeacher('07');
    foreach (range(1, 3) as $try) {
        $lines = poll($this->one);
        expect($lines)->toHaveCount(1);
        answer($this->one, $lines, -1);
        $this->travel(2)->minutes();
    }
    expect(poll($this->one))->toBe([])->and($this->one->commands()->where('status', 'failed')->count())->toBe(1);
});

test('non-numeric and clashing ids get their own number', function () {
    $teacher = newTeacher('270001');
    $student = newStudent('270001');
    $other = newTeacher('T-5');
    app(\App\Services\Attendance\DeviceRoster::class)->people();
    $pin = fn ($type, $id) => AttendancePin::where('person_type', $type)->where('person_id', $id)->value('pin');
    expect($pin('teacher', $teacher->id))->toBe('270001')
        ->and($pin('student', $student->id))->toBe('900002')
        ->and($pin('teacher', $other->id))->toBe('900001');
});

function online(AttendanceDevice ...$devices): void
{
    foreach ($devices as $device) {
        $device->update(['last_seen_at' => now(), 'online_since' => now()->subHours(3)]);
    }
}

test('absent is marked only for started classes, after the cut-off, with every machine online', function () {
    [$came, $missing] = [newStudent('270001'), newStudent('270002')];
    at('09:30:00');
    punch($this->one, "270001\t".DAY.' 08:30:00');
    $run = fn () => app(AbsentMarker::class)->run();

    at('10:30:00');
    online($this->one, $this->two);
    expect($run())->toBe(0);

    $this->class->update(['attendance_start_date' => DAY]);
    at('09:45:00');
    expect($run())->toBe(0);

    at('10:30:00');
    $this->two->update(['last_seen_at' => now()->subHours(2)]);
    expect($run())->toBe(0);

    online($this->two);
    expect($run())->toBe(1)->and($run())->toBe(0)
        ->and(statusOf($came))->toBe('present')->and(statusOf($missing))->toBe('absent');
});

test('nobody is absent on a holiday or when no one punched', function () {
    newStudent('270001');
    $this->class->update(['attendance_start_date' => DAY]);
    at('10:30:00');
    online($this->one, $this->two);
    expect(app(AbsentMarker::class)->run())->toBe(0);

    newStudent('270002');
    punch($this->one, "270002\t".DAY.' 08:30:00');
    $this->one->update(['online_since' => now()->subHours(3)]);
    Holiday::create(['name' => 'H', 'date' => DAY, 'type' => 'school', 'is_active' => true]);
    expect(app(AbsentMarker::class)->run())->toBe(0);
});

function cleanUntilInfo(AttendanceDevice $device, int $count): array
{
    $device->update(['log_clean_enabled' => true, 'log_clean_days' => 1, 'created_at' => now()->subDays(3), 'last_seen_at' => now(), 'online_since' => now()->subDay()]);
    test()->artisan('attendance:maintain --clean');
    $lines = poll($device);
    expect($lines[0])->toContain('DATA QUERY ATTLOG');
    answer($device, $lines);
    test()->travel(11)->minutes();
    $lines = poll($device);
    expect($lines[0])->toEndWith(':INFO');
    test()->call('POST', "/iclock/devicecmd?SN={$device->serial_number}", content: 'ID='.explode(':', $lines[0])[1]."&Return=0&CMD=INFO\n~DeviceName=MB460\nUserCount=3\nTransactionCount={$count}\n");

    return poll($device);
}

test('logs are cleared only when the server holds all of them', function (int $onMachine, bool $clears) {
    punch($this->one, "1\t2027-01-31 08:00:00\n2\t2027-01-31 08:00:00");
    at('02:00:00', '2027-02-02');
    $lines = cleanUntilInfo($this->one, $onMachine);

    if ($clears) {
        expect($lines[0])->toEndWith(':CLEAR LOG');
        answer($this->one, $lines);
        expect($this->one->refresh()->last_cleaned_at)->not->toBeNull();
    } else {
        expect($lines)->toBe([])->and($this->one->refresh()->clean_note)->toContain('Not cleaned');
    }
    expect(AttendancePunch::count())->toBe(2);
})->with([[2, true], [3, false]]);

test('reports of a past day do not call an on-time teacher late', function () {
    $settings = DeviceSetting::current();
    at('12:00:00');
    expect($settings->computeTeacherStatus(Carbon::parse('08:10:00'), Carbon::parse('13:05:00'), '2027-01-20'))->toBe('present')
        ->and($settings->computeTeacherStatus(Carbon::parse('08:50:00'), null, '2027-01-20'))->toBe('late');
});

test('the old open api is gone', function () {
    $this->getJson('/api/zkteco/students')->assertNotFound();
    $this->postJson('/api/zkteco/sync')->assertNotFound();
});

test('changing the start date of classes keeps their shift', function () {
    $this->withoutMiddleware();
    $this->actingAs(newUser('Admin'));
    $shift = AttendanceShift::create(['name' => 'Day', 'in_time' => '11:00', 'late_time' => '11:15', 'absent_after' => '12:00']);
    $this->put('/attendance-devices/classes', ['class_ids' => [$this->class->id], 'shift' => (string) $shift->id])->assertSessionHasNoErrors();
    $this->put('/attendance-devices/classes', ['class_ids' => [$this->class->id], 'shift' => '', 'start_date' => DAY])->assertSessionHasNoErrors();
    expect($this->class->refresh()->attendance_shift_id)->toBe($shift->id)->and($this->class->attendance_start_date->toDateString())->toBe(DAY);

    $this->put('/attendance-devices/classes', ['class_ids' => [$this->class->id], 'clear_start_date' => true]);
    expect($this->class->refresh()->attendance_start_date)->toBeNull()->and($this->class->attendance_shift_id)->toBe($shift->id);
});
