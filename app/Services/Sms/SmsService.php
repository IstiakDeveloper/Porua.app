<?php

namespace App\Services\Sms;

use App\Models\FeeCollection;
use App\Models\SmsMessage;
use App\Models\SmsSetting;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Services\Attendance\DeviceAlerts;
use App\Support\BdPhone;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/** Queues one SMS per event and sends them from the scheduler, not from the job queue. */
class SmsService
{
    /** Leaves time to correct a wrong mark before the guardian hears about it. */
    private const ABSENT_DELAY_MINUTES = 10;

    /** A punch uploaded later than this is old news. */
    private const PUNCH_FRESH_MINUTES = 120;

    private const SECONDS_PER_RUN = 45;

    public function __construct(private readonly SmsGateway $gateway) {}

    /** Attendance must be saved even if this fails. */
    public function attendanceSaved(StudentAttendance $row): void
    {
        try {
            if (($row->wasRecentlyCreated || $row->wasChanged(['status', 'in_time', 'out_time']))
                && $row->date->isSameDay(today())) {
                $this->queueAttendance($row);
            }
        } catch (\Throwable $e) {
            Log::error('Attendance SMS could not be queued', ['attendance' => $row->id, 'error' => $e->getMessage()]);
        }
    }

    private function queueAttendance(StudentAttendance $row): void
    {
        $settings = SmsSetting::current();
        if (! $settings->isReady()) {
            return;
        }

        $types = [];
        if ($row->status === 'absent' && $settings->on_absent) {
            $types['absent'] = now()->addMinutes(self::ABSENT_DELAY_MINUTES);
        }
        if ($this->fresh($row->in_time)) {
            if ($row->status === 'late' && $settings->on_late) {
                $types['late'] = now();
            } elseif ($settings->on_in && in_array($row->status, ['present', 'late'], true)) {
                $types['in'] = now();
            }
        }
        if ($settings->on_out && $this->fresh($row->out_time)) {
            $types['out'] = now();
        }
        if ($types === [] || ! $row->student || ! ($phone = BdPhone::forStudent($row->student))) {
            return;
        }

        foreach ($types as $type => $availableAt) {
            $this->queue("{$type}:{$row->student_id}:{$row->date->toDateString()}", $type, $phone,
                $this->attendanceBody($settings, $type, $row), $row->student_id, $availableAt, today()->endOfDay());
        }
    }

    private function fresh(mixed $time): bool
    {
        if (! $time) {
            return false;
        }
        $at = today()->setTimeFromTimeString(Carbon::parse($time)->format('H:i:s'));

        return $at->between(now()->subMinutes(self::PUNCH_FRESH_MINUTES), now()->addMinutes(10));
    }

    /** Null when the student has nothing overdue. */
    private function feeBody(SmsSetting $settings, Student $student): ?string
    {
        $due = FeeCollection::query()->outstanding()->where('status', 'overdue')->where('student_id', $student->id)->get()->sum('remaining');

        return $due > 0 ? $this->render($settings, 'fee', $student, ['{amount}' => BdPhone::toBangla(number_format($due))]) : null;
    }

    /**
     * @param  iterable<Student>  $students
     * @return array{queued: int, no_phone: int, already: int, nothing_due: int}
     */
    public function queueFeeReminders(iterable $students): array
    {
        $settings = SmsSetting::current();
        $result = ['queued' => 0, 'no_phone' => 0, 'already' => 0, 'nothing_due' => 0];

        foreach ($students as $student) {
            $body = $this->feeBody($settings, $student);
            $phone = BdPhone::forStudent($student);
            if ($body === null) {
                $result['nothing_due']++;
            } elseif (! $phone) {
                $result['no_phone']++;
            } else {
                $new = $this->queue("fee:{$student->id}:".today()->toDateString(), 'fee', $phone, $body, $student->id, now(), now()->addDay());
                $result[$new ? 'queued' : 'already']++;
            }
        }

        return $result;
    }

    public function queueAlert(string $key, string $message): void
    {
        $settings = SmsSetting::current();
        if (! $settings->isReady()) {
            return;
        }
        foreach ($settings->alertNumbers() as $phone) {
            $this->queue("alert:{$key}:".today()->toDateString().":{$phone}", 'alert', $phone, $message, null, now(), now()->addHours(6));
        }
    }

    private function queue(string $key, string $type, string $phone, string $body, ?int $studentId, $availableAt, $expiresAt): bool
    {
        $message = SmsMessage::query()->firstOrCreate(['event_key' => $key], [
            'type' => $type,
            'phone' => $phone,
            'body' => $body,
            'student_id' => $studentId,
            'event_date' => today(),
            'available_at' => $availableAt,
            'expires_at' => $expiresAt,
        ]);

        // Marked absent, corrected, then marked absent again.
        if (! $message->wasRecentlyCreated && $message->status === 'cancelled' && $message->attempted_at === null) {
            $message->update(['status' => 'pending', 'note' => null, 'body' => $body, 'phone' => $phone, 'available_at' => $availableAt, 'expires_at' => $expiresAt]);

            return true;
        }

        return $message->wasRecentlyCreated;
    }

    public function sendTest(string $phone): SmsMessage
    {
        $settings = SmsSetting::current();
        $message = SmsMessage::query()->create([
            'event_key' => 'test:'.now()->format('YmdHisu'),
            'type' => 'test',
            'phone' => $phone,
            'body' => 'পরীক্ষামূলক এসএমএস। '.$settings->schoolLabel(),
            'event_date' => today(),
            'status' => 'sending',
            'attempted_at' => now(),
        ]);

        return $this->deliver($settings, $message);
    }

    public function run(): int
    {
        // A crash in the middle: the SMS may have gone out, so it is never repeated by itself.
        SmsMessage::query()->where('status', 'sending')->where('attempted_at', '<', now()->subMinutes(5))
            ->update(['status' => 'failed', 'note' => 'Stopped while sending; it may have been delivered']);
        SmsMessage::query()->where('status', 'pending')->where('expires_at', '<', now())
            ->update(['status' => 'cancelled', 'note' => 'Too late to send']);

        $settings = SmsSetting::current();
        if (! $settings->isReady()) {
            return 0;
        }

        $clock = now()->format('H:i:s');
        $open = $clock >= Carbon::parse($settings->send_from)->format('H:i:s') && $clock <= Carbon::parse($settings->send_until)->format('H:i:s');
        $deadline = microtime(true) + self::SECONDS_PER_RUN;
        $sent = 0;

        while (microtime(true) < $deadline) {
            $full = $this->sentToday() >= $settings->daily_limit;
            $message = SmsMessage::query()->where('status', 'pending')->where('available_at', '<=', now())
                ->when(! $open || $full, fn ($q) => $q->where('type', 'alert'))
                ->orderByRaw("type = 'alert' desc")->orderBy('id')->first();
            if (! $message) {
                if ($full && $open && SmsMessage::query()->where('status', 'pending')->where('available_at', '<=', now())->exists()) {
                    app(DeviceAlerts::class)->raise('sms_limit', null, "The daily limit of {$settings->daily_limit} SMS is reached. The rest are waiting.");
                }
                break;
            }

            // Claim it, so two runs can never send the same SMS.
            if (! SmsMessage::query()->whereKey($message->id)->where('status', 'pending')->update(['status' => 'sending', 'attempted_at' => now()])) {
                continue;
            }
            $message->refresh();

            $body = $this->currentBody($settings, $message);
            if ($body === null) {
                $message->update(['status' => 'cancelled', 'attempted_at' => null, 'note' => 'No longer true']);

                continue;
            }
            $message->body = $body;
            $sent += $this->deliver($settings, $message)->status === 'sent' ? 1 : 0;
        }

        return $sent;
    }

    public function sentToday(): int
    {
        return SmsMessage::query()->where('attempted_at', '>=', today())->whereIn('status', ['sending', 'sent', 'failed'])->count();
    }

    /** Checks again just before sending. Null means the message is no longer true. */
    private function currentBody(SmsSetting $settings, SmsMessage $message): ?string
    {
        if ($message->type === 'alert') {
            return $message->body;
        }
        if (! $message->student) {
            return null;
        }
        if ($message->type === 'fee') {
            return $this->feeBody($settings, $message->student);
        }

        $row = StudentAttendance::query()->with('student')->where('student_id', $message->student_id)
            ->whereDate('date', $message->event_date->toDateString())->first();
        $true = $row && match ($message->type) {
            'absent' => $row->status === 'absent',
            'late' => $row->status === 'late' && $row->in_time,
            'in' => (bool) $row->in_time,
            'out' => (bool) $row->out_time,
            default => false,
        };

        return $true ? $this->attendanceBody($settings, $message->type, $row) : null;
    }

    private function deliver(SmsSetting $settings, SmsMessage $message): SmsMessage
    {
        $result = $this->gateway->send($settings, $message->phone, $message->body);
        $message->fill(['status' => $result['ok'] ? 'sent' : 'failed', 'note' => $result['note'], 'gateway_response' => $result['response']])->save();

        return $message;
    }

    private function attendanceBody(SmsSetting $settings, string $type, StudentAttendance $row): string
    {
        $time = $type === 'out' ? $row->out_time : $row->in_time;

        return $this->render($settings, $type, $row->student, [
            '{time}' => $time ? BdPhone::toBangla(Carbon::parse($time)->format('g:i')) : '',
            '{date}' => BdPhone::toBangla($row->date->format('d/m/Y')),
        ]);
    }

    private function render(SmsSetting $settings, string $type, Student $student, array $values): string
    {
        $name = trim((string) $student->name_bn) ?: trim($student->first_name.' '.$student->last_name);

        return trim((string) preg_replace('/\s+/u', ' ', strtr($settings->template($type), $values + [
            '{name}' => $name,
            '{school}' => $settings->schoolLabel(),
            '{time}' => '',
            '{date}' => BdPhone::toBangla(today()->format('d/m/Y')),
            '{amount}' => '',
        ])));
    }
}
