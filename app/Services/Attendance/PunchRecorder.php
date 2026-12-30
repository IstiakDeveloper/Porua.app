<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use App\Models\AttendancePin;
use App\Models\AttendancePunch;
use App\Models\DeviceSetting;
use App\Models\OtherStaff;
use App\Models\OtherStaffAttendance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Saves every raw punch first, then works out the day's attendance from the saved punches. */
class PunchRecorder
{
    public const MIN_OUT_MINUTES = 60;

    private const NOT_ACTIVE = 'Not active in the current session';

    public function __construct(private readonly DeviceRoster $roster) {}

    /**
     * @param  list<array{pin: string, time: string, state: ?string, verify: ?string}>  $records
     */
    public function store(AttendanceDevice $device, array $records): int
    {
        if ($records === []) {
            return 0;
        }

        $now = now();
        $rows = array_map(fn ($record) => [
            'attendance_device_id' => $device->id,
            'pin' => $record['pin'],
            'pin_key' => AttendancePin::key($record['pin']),
            'punched_at' => $record['time'],
            'punch_state' => $record['state'],
            'verify_type' => $record['verify'],
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ], $records);

        // If this throws, the machine gets an error and sends the punches again.
        $new = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $new += AttendancePunch::query()->insertOrIgnore($chunk);
        }

        $latest = collect($records)->pluck('time')->filter(fn ($time) => $time <= $now->copy()->addMinutes(10)->format('Y-m-d H:i:s'))->max();
        if ($latest && (! $device->last_punch_at || $device->last_punch_at->lt($latest))) {
            $device->update(['last_punch_at' => $latest]);
        }

        if ($new > 0) {
            $this->processPending($device);
        }

        return $new;
    }

    public function processPending(?AttendanceDevice $device = null, int $limit = 2000): void
    {
        $pending = AttendancePunch::query()->with('device')
            ->when($device, fn ($q) => $q->where('attendance_device_id', $device->id))
            ->where('status', 'pending')->orderBy('punched_at')->limit($limit)->get();
        if ($pending->isEmpty()) {
            return;
        }

        $known = AttendancePin::query()->whereIn('pin_key', $pending->pluck('pin_key')->unique())->pluck('pin_key')->flip();
        if ($pending->contains(fn ($punch) => ! $known->has($punch->pin_key))) {
            $this->roster->people(); // gives numbers to newly added people
        }

        foreach ($pending as $punch) {
            $this->process($punch);
        }
    }

    /** People are often added or promoted a little after their first punch. */
    public function retryRecent(): void
    {
        AttendancePunch::query()->where('punched_at', '>=', now()->subDays(7))
            ->where(fn ($q) => $q->where('status', 'unmatched')->orWhere('note', self::NOT_ACTIVE))
            ->update(['status' => 'pending', 'note' => null]);
        $this->processPending();
    }

    /** Tries again after an admin fixes the cause. */
    public function retry(?string $pinKey = null): int
    {
        $count = AttendancePunch::query()->whereIn('status', ['unmatched', 'ignored', 'failed'])
            ->when($pinKey, fn ($q) => $q->where('pin_key', $pinKey))
            ->update(['status' => 'pending', 'note' => null]);
        $this->processPending();

        return $count;
    }

    private function process(AttendancePunch $punch): void
    {
        try {
            [$status, $note] = $this->apply($punch);
        } catch (\Throwable $e) {
            Log::error('Attendance punch could not be processed', ['punch' => $punch->id, 'error' => $e->getMessage()]);
            [$status, $note] = ['failed', mb_substr($e->getMessage(), 0, 190)];
        }
        $punch->update(['status' => $status, 'note' => $note]);
    }

    /** @return array{0: string, 1: ?string} */
    private function apply(AttendancePunch $punch): array
    {
        $at = $punch->punched_at;
        $device = $punch->device;

        if ($device->accept_from && $at->lt($device->accept_from)) {
            return ['ignored', 'Before the start date of this machine'];
        }
        if ($at->gt(now()->addMinutes(10))) {
            return ['ignored', 'The machine clock is ahead'];
        }

        $owner = AttendancePin::query()->where('pin_key', $punch->pin_key)->first();
        $person = $owner ? $this->roster->find($owner->person_type, (int) $owner->person_id) : null;
        if (! $person) {
            return ['unmatched', 'No one has this number'];
        }

        $punch->person_type = $owner->person_type;
        $punch->person_id = $owner->person_id;

        if (! $this->roster->isEligible($owner->person_type, $person)) {
            return ['ignored', self::NOT_ACTIVE];
        }
        if ($person instanceof Student) {
            $year = $this->roster->currentYear();
            if ($at->toDateString() < $year->start_date->toDateString() || $at->toDateString() > $year->end_date->toDateString()) {
                return ['ignored', 'Outside the current session'];
            }
        }

        $punch->status = 'processed';
        $punch->save();
        $this->rebuildDay($owner->person_type, $person, $at->toDateString());

        return ['processed', null];
    }

    /** Safe to run any number of times for the same day. */
    public function rebuildDay(string $type, Model $person, string $date): void
    {
        try {
            DB::transaction(fn () => $this->writeDay($type, $person, $date));
        } catch (UniqueConstraintViolationException) {
            // The other campus created the row at the same moment.
            DB::transaction(fn () => $this->writeDay($type, $person, $date));
        }
    }

    public function rebuildRange(string $type, Model $person, string $from, string $to): void
    {
        AttendancePunch::query()->where('person_type', $type)->where('person_id', $person->getKey())
            ->where('status', 'processed')->whereBetween('punched_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->pluck('punched_at')->map(fn ($at) => $at->toDateString())->unique()
            ->each(fn ($date) => $this->rebuildDay($type, $person, $date));
    }

    private function writeDay(string $type, Model $person, string $date): void
    {
        [$class, $key] = match ($type) {
            'student' => [StudentAttendance::class, 'student_id'],
            'teacher' => [TeacherAttendance::class, 'teacher_id'],
            'staff' => [OtherStaffAttendance::class, 'other_staff_id'],
        };

        $row = $class::query()->where($key, $person->getKey())->whereDate('date', $date)->lockForUpdate()->first();
        $punches = AttendancePunch::query()->with('device')
            ->where('person_type', $type)->where('person_id', $person->getKey())->where('status', 'processed')
            ->whereBetween('punched_at', [$date.' 00:00:00', $date.' 23:59:59'])->orderBy('punched_at')->get();
        if ($punches->isEmpty()) {
            return;
        }

        $manual = $row && $row->marked_by !== null;
        $times = $punches->map(fn ($punch) => $punch->punched_at->format('H:i:s'));
        $oldIn = $this->clock($row?->in_time);
        $oldOut = $this->clock($row?->out_time);
        $in = $manual && $oldIn ? $oldIn : $times->push($oldIn)->filter()->min();
        $last = $times->push($oldOut)->filter()->max();
        $out = Carbon::parse($in)->diffInMinutes(Carbon::parse($last), false) >= self::MIN_OUT_MINUTES ? $last : null;
        if ($manual && $oldOut) {
            $out = $oldOut;
        }

        if (! $row) {
            $row = new $class([$key => $person->getKey(), 'date' => $date]);
            if ($person instanceof Student) {
                $row->fill([
                    'class_id' => $person->class_id,
                    'section_id' => $person->section_id,
                    'academic_year_id' => $person->academic_year_id,
                ]);
            }
        }

        // Compare clock values: a TIME column read back carries today's date and would always look changed.
        if ($oldIn !== $in) {
            $row->in_time = Carbon::parse($date.' '.$in);
        }
        if ($oldOut !== $out) {
            $row->out_time = $out ? Carbon::parse($date.' '.$out) : null;
        }

        $latest = $punches->last();
        $row->fill([
            'employee_id' => $latest->pin,
            'punch_time' => $latest->punched_at,
            'punch_state' => is_numeric($latest->punch_state) ? (int) $latest->punch_state : null,
            'punch_type' => ['1' => 'fingerprint', '15' => 'face', '4' => 'card', '3' => 'password'][$latest->verify_type] ?? 'device',
            'device_sn' => $latest->device->serial_number,
        ]);

        // A person's own entry stands, except "absent", which the punch disproves.
        $approvedLeave = $type === 'teacher' && $row->leave_application_id;
        if (! $approvedLeave && (! $manual || $row->status === 'absent')) {
            $row->status = $this->status($type, $person, $date, $in, $out);
        }

        $row->save();
    }

    private function clock(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->format('H:i:s') : null;
    }

    private function status(string $type, Model $person, string $date, string $in, ?string $out): string
    {
        $settings = DeviceSetting::current();
        $weekend = $person instanceof OtherStaff ? $person->isWeekend($date) : $settings->isWeekend($date);

        if ($weekend) {
            return 'weekend';
        }
        if ($settings->isHoliday($date)) {
            return 'holiday';
        }
        if ($person instanceof Student) {
            return $settings->forClass((int) $person->class_id)->calculateStatus($in, 'student');
        }
        if ($person instanceof Teacher) {
            return $settings->computeTeacherStatus($in, $out, $date);
        }
        if ($person->late_time && $in > $this->clock($person->late_time)) {
            return 'late';
        }
        if ($out && $person->out_time && $out < Carbon::parse($person->out_time)->subMinutes(DeviceSetting::EARLY_LEAVE_TOLERANCE_MINUTES)->format('H:i:s')) {
            return 'early_leave';
        }

        return 'present';
    }
}
