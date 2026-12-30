<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceCommand;
use App\Models\AttendanceDeviceUser;
use App\Models\AttendancePin;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps each machine's user list equal to the roster.
 * Numbers the software does not know are reported, never changed.
 */
class DeviceUserSync
{
    public const BATCH = 10;

    public const MAX_ATTEMPTS = 3;

    public function __construct(private readonly DeviceRoster $roster, private readonly DeviceLogCleaner $cleaner) {}

    public function reconcileIfDue(AttendanceDevice $device): void
    {
        if (! $device->last_reconciled_at || $device->last_reconciled_at->lte(now()->subMinute())) {
            $this->reconcile($device);
        }
    }

    public function reconcile(AttendanceDevice $device): void
    {
        Cache::lock('attendance-device-sync:'.$device->id, 60)->get(function () use ($device) {
            $device->refresh();
            $device->update(['last_reconciled_at' => now()]);

            if ($device->status !== 'active' || ! $device->user_sync_enabled) {
                return;
            }

            // Read the machine first, so people already enrolled on it are not overwritten.
            if (! $device->users_read_at) {
                $this->requestUserList($device);

                return;
            }
            if ($device->users_read_at->gt(now()->subSeconds(30))) {
                return; // the list may still be arriving
            }

            $people = $this->roster->people();
            $known = $device->users()->get()->keyBy('pin_key');
            $open = $device->commands()->whereIn('kind', ['add_user', 'delete_user'])
                ->whereIn('status', AttendanceDeviceCommand::OPEN)->get()
                ->groupBy(fn ($command) => AttendancePin::key($command->pin));
            $gaveUp = $device->commands()->whereIn('kind', ['add_user', 'delete_user'])
                ->where('status', 'failed')->where('updated_at', '>=', now()->subDay())->get()
                ->map(fn ($command) => $command->kind.':'.AttendancePin::key($command->pin))->flip();

            foreach ($people as $key => $person) {
                $mine = $open->get($key, collect());
                $mine->where('kind', 'delete_user')->where('status', 'pending')->each->update(['status' => 'cancelled']);
                if (! $known->has($key) && ! $mine->contains('kind', 'add_user') && ! $gaveUp->has('add_user:'.$key)) {
                    $this->queue($device, 'add_user', $this->addBody($person['pin'], $person['name']), $person['pin']);
                }
            }

            foreach ($open as $key => $commands) {
                if (! $people->has($key)) {
                    $commands->where('kind', 'add_user')->where('status', 'pending')->each->update(['status' => 'cancelled']);
                }
            }

            $this->removeLeavers($device, $people->keys()->flip()->all(), $known, $open, $gaveUp);
        });
    }

    private function removeLeavers(AttendanceDevice $device, array $wanted, $known, $open, $gaveUp): void
    {
        $owners = AttendancePin::query()->pluck('person_type', 'pin_key');
        $hasYear = $this->roster->currentYear() !== null;

        $leavers = $known->filter(fn ($user, $key) => ! isset($wanted[$key])
            && $owners->has($key)
            && ($hasYear || $owners[$key] !== 'student'))
            ->reject(fn ($user, $key) => $open->get($key, collect())->contains('kind', 'delete_user') || $gaveUp->has('delete_user:'.$key));

        // Changing the session before promotion would wipe a whole school from the machine.
        $limit = max(20, (int) ceil($known->count() * 0.2));
        $approved = $device->removal_approved_until?->isFuture();
        if ($leavers->count() > $limit && ! $approved) {
            $device->update(['removal_hold' => $leavers->count()]);

            return;
        }

        $device->update(['removal_hold' => 0]);
        foreach ($leavers as $user) {
            $this->queue($device, 'delete_user', 'DATA DELETE USERINFO PIN='.$user->pin, $user->pin);
        }
    }

    public function requestUserList(AttendanceDevice $device): void
    {
        $this->queueOnce($device, 'read_users', 'DATA QUERY USERINFO');
    }

    public function queueOnce(AttendanceDevice $device, string $kind, string $body): void
    {
        if (! $device->commands()->where('kind', $kind)->whereIn('status', AttendanceDeviceCommand::OPEN)->exists()) {
            $this->queue($device, $kind, $body);
        }
    }

    private function queue(AttendanceDevice $device, string $kind, string $body, ?string $pin = null): void
    {
        $device->commands()->create(['kind' => $kind, 'body' => $body, 'pin' => $pin, 'status' => 'pending']);
    }

    private function addBody(string $pin, string $name): string
    {
        $name = mb_substr(trim((string) preg_replace('/\s+/', ' ', $name)), 0, 24);

        return "DATA UPDATE USERINFO PIN={$pin}\tName={$name}\tPri=0\tPasswd=\tCard=\tGrp=1\tTZ=0000000100000000";
    }

    /** Next commands for a polling machine, in the wire format. */
    public function nextCommands(AttendanceDevice $device): string
    {
        $this->expireSent($device);

        if ($device->commands()->where('status', 'sent')->exists()) {
            return 'OK';
        }

        $lines = [];
        $pending = $device->commands()->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->orderBy('id')->limit(self::BATCH)->get();

        foreach ($pending as $command) {
            // Clearing is irreversible: send it alone and only if every log is still accounted for.
            if ($command->kind === 'clear_logs') {
                if ($lines !== []) {
                    break;
                }
                if (! $this->cleaner->stillSafe($device)) {
                    $command->update(['status' => 'cancelled']);

                    continue;
                }
            }
            $command->update(['status' => 'sent', 'sent_at' => now(), 'attempts' => $command->attempts + 1]);
            $lines[] = 'C:'.$command->id.':'.$command->body;
            if ($command->kind === 'clear_logs') {
                break;
            }
        }

        return $lines === [] ? 'OK' : implode("\n", $lines)."\n";
    }

    private function expireSent(AttendanceDevice $device): void
    {
        $device->commands()->where('status', 'sent')->where('sent_at', '<', now()->subMinutes(5))->get()
            ->each(function (AttendanceDeviceCommand $command) {
                // A clear command without an answer may have worked, so it is never repeated blindly.
                $retry = $command->kind !== 'clear_logs' && $command->attempts < self::MAX_ATTEMPTS;
                $command->update(['status' => $retry ? 'pending' : 'failed', 'return_code' => 'timeout']);
            });
    }

    /** @param array<string, string> $info */
    public function acknowledge(AttendanceDevice $device, int $id, string $return, array $info = []): void
    {
        $command = $device->commands()->whereKey($id)->where('status', 'sent')->first();
        if (! $command) {
            return;
        }

        $ok = is_numeric($return) && (int) $return >= 0;
        $retry = ! $ok && $command->kind !== 'clear_logs' && $command->attempts < self::MAX_ATTEMPTS;
        $command->update([
            'status' => $ok ? 'done' : ($retry ? 'pending' : 'failed'),
            'return_code' => mb_substr($return, 0, 16),
            'acked_at' => now(),
            'available_at' => $retry ? now()->addMinute() : null,
        ]);

        if (! $ok) {
            if ($command->kind === 'clear_logs') {
                $device->update(['clean_note' => 'The machine refused to clear its logs.']);
            }

            return;
        }

        match ($command->kind) {
            'add_user' => $this->rememberUser($device, $command->pin),
            'delete_user' => $device->users()->where('pin_key', AttendancePin::key($command->pin))->delete(),
            'read_users' => $this->finishUserList($device, $command),
            'info' => $this->cleaner->infoReceived($device, $info),
            'clear_logs' => $this->cleaner->cleared($device),
            default => null,
        };
    }

    private function finishUserList(AttendanceDevice $device, AttendanceDeviceCommand $command): void
    {
        $seen = $device->users()->where('last_seen_at', '>=', $command->sent_at)->count();
        $missing = $device->users()->where('last_seen_at', '<', $command->sent_at);

        // Forget users deleted on the machine itself, unless the answer looks incomplete.
        if ($seen > 0 && $missing->count() <= max(20, $seen)) {
            $missing->delete();
        }
        $device->update(['users_read_at' => now()]);
    }

    public function rememberUser(AttendanceDevice $device, string $pin, array $values = []): void
    {
        AttendanceDeviceUser::query()->updateOrCreate(
            ['attendance_device_id' => $device->id, 'pin_key' => AttendancePin::key($pin)],
            ['pin' => $pin, 'last_seen_at' => now()] + $values
        );
    }

    /** Reads USER / FP / FACE / BIODATA lines. Fingerprint and face data itself is not stored. */
    public function readUserLines(AttendanceDevice $device, string $body): void
    {
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            if (! preg_match('/^\s*(USERINFO|USER|FP|FINGERTMP|FACE|BIODATA)?\s*PIN=([A-Za-z0-9]{1,24})(?=\s|$)/i', $line, $match)) {
                continue;
            }
            $kind = strtoupper($match[1]);
            $values = match (true) {
                in_array($kind, ['FP', 'FINGERTMP'], true) => ['has_finger' => true],
                $kind === 'FACE' => ['has_face' => true],
                $kind === 'BIODATA' => preg_match('/\bType=(\d+)/i', $line, $type)
                    ? ($type[1] === '1' ? ['has_finger' => true] : (in_array($type[1], ['2', '9'], true) ? ['has_face' => true] : []))
                    : [],
                default => array_filter([
                    'name' => preg_match('/\tName=([^\t]*)/i', $line, $name) ? mb_substr(mb_scrub(trim($name[1])), 0, 100) : null,
                    'has_card' => preg_match('/\tCard=\[?0*[1-9A-F]/i', $line) ? true : null,
                ], fn ($value) => $value !== null && $value !== ''),
            };
            $this->rememberUser($device, $match[2], $values);
        }
    }
}
