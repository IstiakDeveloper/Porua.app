<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Services\Attendance\DeviceAlerts;
use App\Services\Attendance\DeviceUserSync;
use App\Services\Attendance\PunchRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/** Endpoints called by ZKTeco machines (ADMS / Cloud Server). */
class IclockController extends Controller
{
    private const MAX_WAITING_DEVICES = 10;

    public function __construct(private readonly PunchRecorder $punches, private readonly DeviceUserSync $sync, private readonly DeviceAlerts $alerts) {}

    public function cdata(Request $request): Response
    {
        $device = $this->device($request);

        // Not approved: an error keeps the punches on the machine until an admin approves it.
        if ($device?->status !== 'active') {
            return $this->plain('ERROR: device not approved', 403);
        }

        if ($request->isMethod('get')) {
            return $this->plain($this->handshake($device));
        }

        $table = strtoupper((string) $request->query('table', ''));
        $body = (string) $request->getContent();

        if ($table === 'ATTLOG') {
            $records = $this->parsePunches($device, $body);
            $this->punches->store($device, $records);
            if (filled($request->query('Stamp'))) {
                $device->update(['attlog_stamp' => mb_substr((string) $request->query('Stamp'), 0, 40)]);
            }

            return $this->plain('OK: '.count($records));
        }

        if (in_array($table, ['OPERLOG', 'USERINFO', 'USER', 'FINGERTMP', 'FACE', 'BIODATA'], true)) {
            $this->sync->readUserLines($device, $body);
        }

        return $this->plain('OK');
    }

    public function getRequest(Request $request): Response
    {
        $device = $this->device($request);
        if ($device?->status !== 'active') {
            return $this->plain('OK');
        }

        // INFO=firmware,users,fingerprints,logs,ip,...
        $info = explode(',', (string) $request->query('INFO', ''));
        if (count($info) >= 4) {
            $device->update([
                'firmware' => mb_substr($info[0], 0, 190),
                'user_count' => is_numeric($info[1]) ? (int) $info[1] : null,
            ]);
        }

        $this->sync->reconcileIfDue($device);

        return $this->plain($this->sync->nextCommands($device));
    }

    public function deviceCmd(Request $request): Response
    {
        $device = $this->device($request);
        if ($device?->status !== 'active') {
            return $this->plain('OK');
        }

        // One "ID=..&Return=..&CMD=.." line per command; INFO adds key=value lines below its own.
        $results = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $request->getContent()) ?: [] as $line) {
            if (preg_match('/^ID=(\d+)&Return=(-?\w+)/i', trim($line), $match)) {
                $results[] = ['id' => (int) $match[1], 'return' => $match[2], 'info' => []];
                $line = (string) strstr($line, '&CMD=');
            }
            if ($results !== [] && preg_match_all('/(?:^|&)~?(\w+)=([^&]*)/', trim($line), $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    $results[array_key_last($results)]['info'][strtolower($pair[1])] = trim($pair[2]);
                }
            }
        }
        foreach ($results as $result) {
            $this->sync->acknowledge($device, $result['id'], $result['return'], $result['info']);
        }

        return $this->plain('OK');
    }

    /** @return list<array{pin: string, time: string, state: ?string, verify: ?string}> */
    private function parsePunches(AttendanceDevice $device, string $body): array
    {
        $records = [];
        foreach (preg_split('/\r\n|\r|\n/', str_replace("\0", '', $body)) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (! preg_match('/^\s*([A-Za-z0-9-]{1,24})\s+(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}:\d{2})(?:\s+(\d+))?(?:\s+(\d+))?/', $line, $m)
                || ! checkdate((int) $m[3], (int) $m[4], (int) $m[2])
                || $m[5] > '23:59:59') {
                Log::error('Attendance machine sent an unreadable punch', ['device' => $device->id, 'line' => mb_scrub(substr($line, 0, 200))]);

                continue;
            }
            $records[] = [
                'pin' => $m[1],
                'time' => "{$m[2]}-{$m[3]}-{$m[4]} {$m[5]}",
                'state' => isset($m[6]) ? substr($m[6], 0, 8) : null,
                'verify' => isset($m[7]) ? substr($m[7], 0, 8) : null,
            ];
        }

        return $records;
    }

    private function handshake(AttendanceDevice $device): string
    {
        return implode("\n", [
            'GET OPTION FROM: '.$device->serial_number,
            'ATTLOGStamp='.($device->attlog_stamp ?: 'None'),
            'OPERLOGStamp=None',
            'ATTPHOTOStamp=None',
            'ErrorDelay=30',
            'Delay=10',
            'TransTimes=00:00;14:00',
            'TransInterval=1',
            'TransFlag=TransData AttLog OpLog EnrollUser ChgUser EnrollFP ChgFP FACE',
            'TimeZone='.(float) $device->timezone_offset,
            'Realtime=1',
            'Encrypt=None',
        ])."\n";
    }

    private function device(Request $request): ?AttendanceDevice
    {
        $serial = strtoupper(trim((string) $request->query('SN', '')));
        if (! preg_match('/^[A-Z0-9_-]{4,64}$/', $serial)) {
            return null;
        }

        $device = AttendanceDevice::query()->where('serial_number', $serial)->first();
        if (! $device) {
            // Listed for approval; capped so strangers cannot fill the table.
            if (AttendanceDevice::query()->where('status', 'pending')->count() >= self::MAX_WAITING_DEVICES) {
                return null;
            }
            $device = AttendanceDevice::query()->createOrFirst(
                ['serial_number' => $serial],
                ['name' => 'New machine '.$serial, 'status' => 'pending', 'accept_from' => today()]
            );
        }

        $ip = $request->ip();
        if (! $device->acceptsIp($ip)) {
            $this->alerts->raise('blocked_ip', $device, "Data for {$device->name} from {$ip} was refused. That address is not on its list.", true);

            return null;
        }
        if ($device->status === 'active' && $device->last_ip && $device->last_ip !== $ip) {
            $this->alerts->raise('new_ip', $device, "{$device->name} now connects from {$ip} (before: {$device->last_ip}). This is normal if the internet line changed.");
        }
        $device->markSeen($ip);

        return $device;
    }

    private function plain(string $body, int $status = 200): Response
    {
        return response($body, $status, ['Content-Type' => 'text/plain']);
    }
}
