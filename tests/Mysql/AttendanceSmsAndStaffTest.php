<?php

use App\Models\AcademicYear;
use App\Models\AttendanceAlert;
use App\Models\AttendanceShift;
use App\Models\DeviceSetting;
use App\Models\Holiday;
use App\Models\Notification;
use App\Models\OtherStaff;
use App\Models\OtherStaffAttendance;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\SmsSetting;
use App\Models\StudentAttendance;
use App\Models\TeacherAttendance;
use App\Models\User;
use App\Services\Attendance\AbsentMarker;
use App\Services\Attendance\DeviceAlerts;
use App\Services\Sms\SmsService;
use App\Support\BangladeshHolidays;
use App\Support\BdPhone;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/AttendanceHelpers.php';

function newStaff(array $values = []): OtherStaff
{
    $staff = OtherStaff::create($values + ['employee_id' => 'STF001', 'name' => 'Guard', 'in_time' => '08:00:00', 'late_time' => '08:15:00',
        'out_time' => '18:00:00', 'weekend' => ['Friday'], 'status' => 'active']);
    $staff->forceFill(['created_at' => '2027-01-01'])->save();

    return $staff;
}

function pinOf(string $type, int $id): string
{
    app(App\Services\Attendance\DeviceRoster::class)->people();

    return App\Models\AttendancePin::where('person_type', $type)->where('person_id', $id)->value('pin');
}

function smsOn(array $values = []): void
{
    SmsSetting::current()->update($values + [
        'enabled' => true, 'gateway_url' => 'https://sms.test/send', 'api_key' => 'SECRET+KEY', 'sender_id' => 'SCHOOL', 'school_label' => 'MBN',
        'params' => [['name' => 'key', 'value' => '{api_key}'], ['name' => 'to', 'value' => '{to}'], ['name' => 'msg', 'value' => '{message}']],
        'success_text' => 'OK',
    ]);
}

function superAdmin(): User
{
    $user = newUser('Boss');
    $user->roles()->attach(Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']));

    return $user;
}

function mark(App\Models\Student $student, string $status, array $values = []): StudentAttendance
{
    return StudentAttendance::updateOrCreate(['student_id' => $student->id, 'date' => today()->toDateString()], $values + [
        'class_id' => $student->class_id, 'section_id' => $student->section_id, 'academic_year_id' => $student->academic_year_id, 'status' => $status,
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['sms.test/*' => Http::response('OK: 1')]);
    at('07:00:00');
    $this->year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_current' => true, 'status' => 'active']);
    $this->class = SchoolClass::create(['name' => 'One', 'numeric_value' => 1, 'order' => 1, 'status' => 'active']);
    $this->section = Section::create(['class_id' => $this->class->id, 'name' => 'A', 'capacity' => 50, 'status' => 'active']);
    DeviceSetting::current()->update([
        'teacher_in_time' => '08:00:00', 'teacher_out_time' => '13:00:00', 'teacher_late_time' => '08:45:00',
        'student_in_time' => '08:45:00', 'student_late_time' => '09:00:00', 'weekend_days' => [5, 6], 'auto_mark_absent' => true,
        'auto_mark_late' => true, 'auto_mark_early_leave' => true, 'auto_mark_absent_after' => '10:00:00',
    ]);
    $this->one = machine('AAA1');
});

afterEach(fn () => Carbon::setTestNow());

// ---- Other staff and teacher shifts

test('other staff punch with their own times', function () {
    $staff = newStaff();
    $pin = pinOf('staff', $staff->id);
    at('19:00:00');
    punch($this->one, "{$pin}\t".DAY." 08:30:00\n{$pin}\t".DAY.' 18:05:00');
    $row = OtherStaffAttendance::sole();
    expect($row->status)->toBe('late')->and($row->out_time->format('H:i'))->toBe('18:05')->and($row->employee_id)->toBe('STF001');
});

test('other staff are marked absent, but not before their own shift', function () {
    $morning = newStaff();
    $evening = newStaff(['employee_id' => 'STF002', 'in_time' => '14:00:00', 'late_time' => '14:15:00']);
    newStudent('270001');
    DeviceSetting::current()->update(['staff_attendance_start_date' => DAY]);
    at('10:30:00');
    punch($this->one, "270001\t".DAY.' 08:30:00');
    online($this->one);
    expect(app(AbsentMarker::class)->run())->toBe(1)->and(OtherStaffAttendance::sole()->other_staff_id)->toBe($morning->id);
    at('15:30:00');
    online($this->one);
    expect(app(AbsentMarker::class)->run())->toBe(1)->and(OtherStaffAttendance::where('other_staff_id', $evening->id)->value('status'))->toBe('absent');
});

test('teachers follow their own shift from the day it was given', function () {
    [$day, $plain] = [newTeacher('07'), newTeacher('08')];
    $shift = AttendanceShift::create(['name' => 'Day', 'in_time' => '11:00', 'late_time' => '11:15', 'absent_after' => '12:30', 'out_time' => '16:00']);
    TeacherAttendance::create(['teacher_id' => $day->id, 'date' => '2027-01-25', 'in_time' => '08:10:00', 'out_time' => '13:05:00', 'status' => 'present']);
    $day->forceFill(['attendance_shift_id' => $shift->id, 'attendance_shift_from' => DAY])->save();
    at('17:00:00');
    punch($this->one, "7\t".DAY." 11:05:00\n7\t".DAY." 16:01:00\n8\t".DAY.' 11:05:00');
    $status = fn ($teacher) => TeacherAttendance::where('teacher_id', $teacher->id)->whereDate('date', DAY)->value('status');
    expect($status($day))->toBe('present')->and($status($plain))->toBe('late');

    $this->withoutMiddleware()->actingAs(superAdmin());
    $page = $this->get("/teacher-attendance/report?report_type=teacher&teacher_id={$day->id}&from_date=2027-01-25&to_date=".DAY)->viewData('page');
    $days = collect($page['props']['days'])->pluck('status', 'date');
    expect($days['2027-01-25'])->toBe('present')->and($days[DAY])->toBe('present');
});

test('absence of teachers waits for the cut-off of their shift', function () {
    $day = newTeacher('07');
    newTeacher('08');
    $shift = AttendanceShift::create(['name' => 'Day', 'in_time' => '11:00', 'late_time' => '11:15', 'absent_after' => '12:30']);
    $day->forceFill(['attendance_shift_id' => $shift->id, 'attendance_shift_from' => DAY])->save();
    newStudent('270001');
    DeviceSetting::current()->update(['staff_attendance_start_date' => DAY]);
    at('10:30:00');
    punch($this->one, "270001\t".DAY.' 08:30:00');
    online($this->one);
    app(AbsentMarker::class)->run();
    expect(TeacherAttendance::pluck('teacher_id')->all())->not->toContain($day->id)->toHaveCount(1);
});

test('every report opens for teachers, students and staff', function (string $type) {
    $staff = newStaff();
    $teacher = newTeacher('07');
    $student = newStudent('270001');
    $shift = AttendanceShift::create(['name' => 'Day', 'in_time' => '08:00', 'late_time' => '08:15', 'absent_after' => '10:00']);
    $this->class->update(['attendance_shift_id' => $shift->id]);
    $teacher->forceFill(['attendance_shift_id' => $shift->id, 'attendance_shift_from' => DAY])->save();
    $this->withoutMiddleware()->actingAs(superAdmin());
    $id = ['teacher' => "teacher_id={$teacher->id}", 'staff' => "teacher_id={$staff->id}", 'student' => "student_id={$student->id}"][$type];
    $range = 'from_date='.DAY.'&to_date='.DAY.'&start_date='.DAY.'&end_date='.DAY;
    $base = "report_type={$type}&shift_id={$shift->id}&{$range}";

    $daily = $this->get("/teacher-attendance?{$base}&date=".DAY)->assertOk()->viewData('page')['props'];
    expect($daily['attendances']['data'])->toHaveCount(1)->and($daily['attendances']['data'][0]['status'])->toBeNull();
    foreach (["monthly?{$base}&month=2027-02", "monthly/pdf?{$base}&month=2027-02", "report?{$base}&{$id}", "report/pdf?{$base}&{$id}", "sheet-report?{$base}", "sheet-report/pdf?{$base}"] as $url) {
        $this->get('/teacher-attendance/'.$url)->assertOk();
    }
    $this->get('/other-staff-attendance')->assertOk();
    $this->get('/other-staff-attendance?tab=calculator')->assertOk();
    $this->get('/attendance-devices')->assertOk();
    $this->get("/attendance-live?shift_id={$shift->id}")->assertOk();
})->with(['teacher', 'student', 'staff']);

test('a holiday is not an absence for other staff', function () {
    newStaff();
    DeviceSetting::current()->update(['staff_attendance_start_date' => '2027-01-01']);
    Holiday::create(['name' => 'H', 'date' => DAY, 'type' => 'school', 'is_active' => true]);
    at('20:00:00', '2027-02-02');
    $this->withoutMiddleware()->actingAs(superAdmin());
    $page = $this->get('/other-staff-attendance?tab=calculator&start_date='.DAY.'&end_date=2027-02-02')->viewData('page');
    expect(collect($page['props']['calculatorResults'][0]['daily_details'])->pluck('status')->all())->toBe(['holiday', 'absent']);
});

// ---- Manual corrections

test('one day can be corrected by hand and given back to the machine', function (string $type) {
    $person = ['student' => fn () => newStudent('270001'), 'teacher' => fn () => newTeacher('07'), 'staff' => fn () => newStaff()][$type]();
    $pin = pinOf($type, $person->id);
    [$class, $key] = App\Http\Controllers\Attendance\AttendanceEntryController::MODELS[$type];
    at('12:00:00');
    punch($this->one, "{$pin}\t".DAY.' 08:05:00');
    $this->withoutMiddleware()->actingAs(superAdmin());
    $target = ['type' => $type, 'person_id' => $person->id, 'date' => DAY];

    $this->put('/attendance-entry', $target + ['status' => 'leave', 'reason' => 'Sick'])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($class::where($key, $person->id)->sole())->status->toBe('leave')->reason->toBe('Sick')->in_time->toBeNull();

    $this->delete('/attendance-entry', $target)->assertSessionHas('success');
    expect($class::where($key, $person->id)->sole())->status->toBe('present')->marked_by->toBeNull();
})->with(['student', 'teacher', 'staff']);

test('teachers cannot change their own attendance', function () {
    $teacher = newTeacher('07');
    $this->withoutMiddleware()->actingAs($teacher->user);
    $teacher->user->roles()->attach($role = Role::create(['name' => 'Teacher', 'slug' => 'teacher']));
    $role->permissions()->attach(App\Models\Permission::firstOrCreate(['slug' => 'mark_attendance'], ['name' => 'mark_attendance']));
    $this->put('/attendance-entry', ['type' => 'teacher', 'person_id' => $teacher->id, 'date' => DAY, 'status' => 'present'])->assertForbidden();
});

// ---- Hidden old records

test('old student records are hidden, kept, and can be shown again', function () {
    $student = newStudent('270001');
    StudentAttendance::create(['student_id' => $student->id, 'class_id' => $this->class->id, 'section_id' => $this->section->id,
        'academic_year_id' => $this->year->id, 'date' => '2026-12-27', 'status' => 'absent']);
    Setting::set('student_attendance_hidden_before', '2027-01-01');
    expect(StudentAttendance::count())->toBe(0)->and(StudentAttendance::withoutGlobalScope('visible')->count())->toBe(1);

    $this->withoutMiddleware()->actingAs(superAdmin());
    $url = "/teacher-attendance/report?report_type=student&student_id={$student->id}&from_date=2026-12-27&to_date=2026-12-27";
    expect($this->get($url)->viewData('page')['props']['days'][0]['status'])->toBeNull();
    $this->put('/attendance-entry', ['type' => 'student', 'person_id' => $student->id, 'date' => '2026-12-27', 'status' => 'present'])->assertSessionHasErrors('date');

    Setting::set('student_attendance_hidden_before', '');
    expect(StudentAttendance::count())->toBe(1);
});

// ---- SMS

test('phone numbers in any common form are understood', function (?string $text, ?string $number) {
    expect(BdPhone::normalize($text))->toBe($number);
})->with([['01712345678', '8801712345678'], ['+880 1712-345678', '8801712345678'], ['০১৭১২৩৪৫৬৭৮', '8801712345678'],
    ['01712345678, 01812345678', '8801712345678'], ['0171234567', null], ['n/a', null], [null, null]]);

test('an absent student gets one short bangla sms after the waiting time', function () {
    smsOn();
    $student = newStudent('270001', ['father_mobile' => '01712345678', 'name_bn' => 'রাফি']);
    at('10:30:00');
    mark($student, 'absent');
    expect(app(SmsService::class)->run())->toBe(0);
    at('10:41:00');
    expect(app(SmsService::class)->run())->toBe(1)->and(app(SmsService::class)->run())->toBe(0);
    mark($student, 'present');
    mark($student, 'absent');
    at('10:59:00');
    app(SmsService::class)->run();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['to'] === '8801712345678' && $request['key'] === 'SECRET+KEY' && $request['msg'] === 'রাফি আজ স্কুলে অনুপস্থিত। MBN');
    expect(mb_strlen(SmsMessage::sole()->body))->toBeLessThanOrEqual(70);
});

test('a corrected absence is never sent', function () {
    smsOn();
    $student = newStudent('270001', ['father_mobile' => '01712345678']);
    at('10:30:00');
    mark($student, 'absent');
    mark($student, 'leave');
    at('10:45:00');
    expect(app(SmsService::class)->run())->toBe(0)->and(SmsMessage::sole()->status)->toBe('cancelled');
    mark($student, 'absent');
    at('10:56:00');
    expect(app(SmsService::class)->run())->toBe(1);
});

test('nothing is queued while sms is off, for old days, or without a number', function () {
    $student = newStudent('270001', ['father_mobile' => '01712345678']);
    at('10:30:00');
    mark($student, 'absent');
    smsOn();
    mark(newStudent('270002'), 'absent');
    StudentAttendance::create(['student_id' => newStudent('270003', ['father_mobile' => '01712345678'])->id, 'class_id' => $this->class->id,
        'section_id' => $this->section->id, 'academic_year_id' => $this->year->id, 'date' => '2027-01-31', 'status' => 'absent']);
    expect(SmsMessage::count())->toBe(0);
});

test('late, in and out sms follow their switches and ignore old uploads', function () {
    smsOn(['on_late' => true, 'on_in' => true, 'on_out' => true]);
    [$a, $b, $c] = array_map(fn ($n) => newStudent($n, ['father_mobile' => '01712345678']), ['270001', '270002', '270003']);
    at('09:20:00');
    punch($this->one, "270001\t".DAY." 08:40:00\n270002\t".DAY.' 09:15:00');
    at('13:00:00');
    punch($this->one, "270001\t".DAY." 12:59:00\n270003\t".DAY.' 08:30:00');
    $types = fn ($student) => SmsMessage::where('student_id', $student->id)->orderBy('id')->pluck('type')->all();
    expect($types($a))->toBe(['in', 'out'])->and($types($b))->toBe(['late'])->and($types($c))->toBe([]);
});

test('sms waits outside the allowed hours and stops at the daily limit', function () {
    smsOn(['daily_limit' => 2, 'send_from' => '09:00:00']);
    foreach (['270001', '270002', '270003'] as $number) {
        mark(newStudent($number, ['father_mobile' => '01712345678']), 'absent');
    }
    at('08:30:00');
    expect(app(SmsService::class)->run())->toBe(0);
    at('09:30:00');
    expect(app(SmsService::class)->run())->toBe(2)->and(SmsMessage::where('status', 'pending')->count())->toBe(1)
        ->and(AttendanceAlert::open()->where('kind', 'sms_limit')->count())->toBe(1);
    at('09:30:00', '2027-02-02');
    app(SmsService::class)->run();
    expect(SmsMessage::where('status', 'cancelled')->count())->toBe(1);
});

test('a refused sms is reported, not repeated, and never shows the key', function () {
    smsOn(['success_text' => 'ACCEPTED']);
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response('bad key SECRET+KEY')]);
    mark(newStudent('270001', ['father_mobile' => '01712345678']), 'absent');
    at('10:00:00');
    app(SmsService::class)->run();
    app(SmsService::class)->run();
    Http::assertSentCount(1);
    expect(SmsMessage::sole())->status->toBe('failed')->gateway_response->toBe('bad key ***');
});

test('saving sms settings keeps the key secret', function () {
    smsOn();
    $this->withoutMiddleware()->actingAs(superAdmin());
    $this->get('/attendance-devices')->assertOk()->assertDontSee('SECRET+KEY');
    expect(DB::table('sms_settings')->value('api_key'))->not->toContain('SECRET');
    $payload = ['enabled' => true, 'gateway_url' => 'https://sms.test/v2', 'method' => 'post', 'body_type' => 'json', 'params' => [['name' => 'to', 'value' => '{to_local}']],
        'headers' => [['name' => 'Authorization', 'value' => 'Bearer {api_key}']], 'daily_limit' => 300, 'send_from' => '08:00', 'send_until' => '20:00',
        'on_absent' => true, 'on_late' => false, 'on_in' => false, 'on_out' => false, 'templates' => ['absent' => 'x'], 'api_key' => '', 'alert_phones' => '01712345678'];
    $this->put('/attendance-devices/sms', $payload)->assertSessionHasNoErrors();
    expect(SmsSetting::current()->api_key)->toBe('SECRET+KEY');
    $this->post('/attendance-devices/sms/test', ['phone' => '01812345678'])->assertSessionHasNoErrors();
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer SECRET+KEY') && $request['to'] === '01812345678');
    $this->put('/attendance-devices/sms', ['alert_phones' => '123'] + $payload)->assertSessionHasErrors('alert_phones');
});

// ---- Protection and alerts

test('a machine with an address list refuses other addresses', function () {
    $student = newStudent('270001');
    $this->one->update(['allowed_ips' => '10.0.0.0/24, 203.0.113.9']);
    at('09:00:00');
    punch($this->one, "270001\t".DAY.' 08:30:00')->assertForbidden();
    expect(statusOf($student))->toBeNull()->and(AttendanceAlert::sole()->kind)->toBe('blocked_ip');
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
    punch($this->one, "270001\t".DAY.' 08:30:00')->assertOk();
    expect(statusOf($student))->toBe('present');
});

test('admins hear once about an offline machine and it closes by itself', function () {
    smsOn(['alert_phones' => '01712345678, 01812345678']);
    superAdmin();
    at('09:00:00');
    $this->one->update(['last_seen_at' => now()->subMinutes(20)]);
    app(DeviceAlerts::class)->check();
    app(DeviceAlerts::class)->check();
    expect(AttendanceAlert::open()->sole()->kind)->toBe('offline')->and(SmsMessage::where('type', 'alert')->count())->toBe(2)->and(Notification::count())->toBe(1);
    $this->one->update(['last_seen_at' => now()]);
    app(DeviceAlerts::class)->check();
    expect(AttendanceAlert::open()->count())->toBe(0);
});

test('no offline alert at night or on a weekend', function (string $time, string $date) {
    at($time, $date);
    $this->one->update(['last_seen_at' => now()->subDay()]);
    app(DeviceAlerts::class)->check();
    expect(AttendanceAlert::count())->toBe(0);
})->with([['22:00:00', DAY], ['09:00:00', '2027-02-05']]);

test('a wrong machine clock is noticed in both directions', function (string $punchTime, bool $alert) {
    newStudent('270001');
    at('09:00:00');
    online($this->one);
    punch($this->one, "270001\t".DAY." {$punchTime}");
    app(DeviceAlerts::class)->check();
    expect(AttendanceAlert::open()->where('kind', 'clock')->exists())->toBe($alert);
})->with([['08:59:00', false], ['10:00:00', true], ['08:00:00', true]]);

// ---- Published holiday lists

test('the published lists have the announced number of days', function () {
    $count = function (string $key) {
        $days = array_keys(BangladeshHolidays::days($key, array_column(BangladeshHolidays::LISTS[$key]['days'], 0)));

        return [count($days), count(array_filter($days, fn ($day) => ! in_array(Carbon::parse($day)->dayOfWeek, [5, 6], true)))];
    };
    // Announced as 29 government days: less the hill districts' day, and 20 May is counted twice there.
    expect($count('school-2027'))->toBe([72, 54])->and($count('government-2027'))->toBe([27, 20]);
});

test('importing a list keeps existing holidays and adds nothing twice', function () {
    Holiday::create(['name' => 'Ours', 'date' => '2027-03-10', 'type' => 'school', 'is_active' => false]);
    $this->withoutMiddleware()->actingAs(superAdmin());
    $data = ['list' => 'school-2027', 'starts' => ['2027-03-08', '2027-02-21']];
    $this->post('/holidays/import', $data)->assertSessionHasNoErrors()->assertSessionHas('success', 'Holidays added: 5. Already there and not changed: 1.');
    $this->post('/holidays/import', $data);
    expect(Holiday::count())->toBe(6)->and(Holiday::whereDate('date', '2027-03-10')->sole())->name->toBe('Ours')->is_active->toBeFalse();
    $this->post('/holidays/import', ['list' => 'x'] + $data)->assertSessionHasErrors('list');
});
