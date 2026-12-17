<?php

namespace App\Services;

use App\Models\Member;
use App\Models\ZktecoDevice;
use App\Models\ZktecoDeviceCommand;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Command queue for push-mode (ADMS) ZKTeco terminals such as SenseFace 2A.
 * The server cannot call a push device; the device polls /iclock/getrequest and
 * collects queued commands, then reports results on /iclock/devicecmd.
 */
class ZktecoCommandQueue
{
    /** Commands handed to the device per getrequest poll. */
    public const BATCH = 40;

    /** Re-send a command if the device took it but never confirmed. */
    public const RESEND_AFTER_MINUTES = 10;

    public const MAX_ATTEMPTS = 3;

    /** @return Collection<int, ZktecoDevice> */
    public function pushDevices(): Collection
    {
        return ZktecoDevice::query()
            ->where('is_active', true)
            ->where('comm_mode', 'push')
            ->get();
    }

    /**
     * Queue create/update of one member on every active push device.
     * Replaces any not-yet-sent command for the same member (latest wins).
     *
     * @return int Number of devices the member was queued for
     */
    public function queueMember(Member $member, ?ZktecoDevice $only = null): int
    {
        $pin = trim((string) $member->device_user_id);
        if ($pin === '' || ! ctype_digit($pin)) {
            return 0;
        }

        $devices = $only ? collect([$only]) : $this->pushDevices();
        $queued = 0;

        foreach ($devices as $device) {
            ZktecoDeviceCommand::query()
                ->where('serial_number', $device->serial_number)
                ->where('member_id', $member->id)
                ->where('kind', 'user')
                ->where('status', 'pending')
                ->delete();

            ZktecoDeviceCommand::create([
                'serial_number' => $device->serial_number,
                'member_id' => $member->id,
                'kind' => 'user',
                'command' => $this->userCommand($device, $pin, $this->deviceName($member)),
                'status' => 'pending',
            ]);
            $queued++;
        }

        return $queued;
    }

    /**
     * Queue many members for one device.
     *
     * scope: 'recommended' = active members + anyone who checked in within $days
     *        'active'      = status active only
     *        'all'         = every member with a biometric ID
     *
     * @return int Members queued
     */
    public function queueMembers(ZktecoDevice $device, string $scope = 'recommended', int $days = 120): int
    {
        $query = Member::query()
            ->whereNotNull('device_user_id')
            ->where('device_user_id', '<>', '');

        if ($scope === 'active') {
            $query->where('status', 'active');
        } elseif ($scope !== 'all') {
            $since = now()->subDays(max(1, $days))->toDateString();
            $query->where(function ($q) use ($since) {
                $q->where('status', 'active')
                    ->orWhereIn('id', function ($sub) use ($since) {
                        $sub->select('member_id')->from('attendances')->where('attendance_date', '>=', $since);
                    });
            });
        }

        $count = 0;
        DB::transaction(function () use ($query, $device, &$count) {
            $query->chunkById(200, function ($members) use ($device, &$count) {
                foreach ($members as $member) {
                    $count += $this->queueMember($member, $device);
                }
            });
        });

        return $count;
    }

    /**
     * Commands for the device's getrequest poll, formatted "C:<id>:<command>".
     */
    public function nextBatch(ZktecoDevice $device): string
    {
        // Device took these but never answered: offer them again.
        ZktecoDeviceCommand::query()
            ->where('serial_number', $device->serial_number)
            ->where('status', 'sent')
            ->where('sent_at', '<', now()->subMinutes(self::RESEND_AFTER_MINUTES))
            ->update(['status' => 'pending']);

        ZktecoDeviceCommand::query()
            ->where('serial_number', $device->serial_number)
            ->where('status', 'pending')
            ->where('attempts', '>=', self::MAX_ATTEMPTS)
            ->update(['status' => 'failed', 'completed_at' => now()]);

        $commands = ZktecoDeviceCommand::query()
            ->where('serial_number', $device->serial_number)
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        if ($commands->isEmpty()) {
            return 'OK';
        }

        ZktecoDeviceCommand::query()
            ->whereIn('id', $commands->pluck('id'))
            ->update([
                'status' => 'sent',
                'sent_at' => now(),
                'attempts' => DB::raw('attempts + 1'),
            ]);

        return $commands
            ->map(fn (ZktecoDeviceCommand $c) => 'C:' . $c->id . ':' . $c->command)
            ->implode("\n") . "\n";
    }

    /**
     * Parse /iclock/devicecmd body, e.g.
     *   ID=12&Return=0&CMD=DATA
     *   ID=13&Return=-1&CMD=DATA
     *
     * @return int Results recorded
     */
    public function recordResults(ZktecoDevice $device, string $body): int
    {
        $recorded = 0;

        foreach (preg_split('/\r\n|\r|\n/', trim($body)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            parse_str(str_replace("\t", '&', $line), $fields);
            $fields = array_change_key_case($fields, CASE_LOWER);
            $id = (int) ($fields['id'] ?? 0);
            if ($id < 1 || ! array_key_exists('return', $fields)) {
                continue;
            }

            $code = (int) $fields['return'];
            $recorded += ZktecoDeviceCommand::query()
                ->where('id', $id)
                ->where('serial_number', $device->serial_number)
                ->update([
                    'status' => $code >= 0 ? 'done' : 'failed',
                    'return_code' => $code,
                    'completed_at' => now(),
                ]);
        }

        return $recorded;
    }

    /** @return array{pending:int,sent:int,done:int,failed:int} */
    public function stats(ZktecoDevice $device): array
    {
        $counts = ZktecoDeviceCommand::query()
            ->where('serial_number', $device->serial_number)
            ->selectRaw('status, COUNT(*) n')
            ->groupBy('status')
            ->pluck('n', 'status');

        return [
            'pending' => (int) ($counts['pending'] ?? 0),
            'sent' => (int) ($counts['sent'] ?? 0),
            'done' => (int) ($counts['done'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
        ];
    }

    public function retryFailed(ZktecoDevice $device): int
    {
        return ZktecoDeviceCommand::query()
            ->where('serial_number', $device->serial_number)
            ->where('status', 'failed')
            ->update(['status' => 'pending', 'attempts' => 0, 'return_code' => null, 'completed_at' => null]);
    }

    /**
     * Push protocol 3.x devices (registered via /iclock/registry) use the "user" table;
     * classic ADMS (2.x) devices use USERINFO.
     */
    private function userCommand(ZktecoDevice $device, string $pin, string $name): string
    {
        if (str_starts_with((string) $device->push_version, '3')) {
            return "DATA UPDATE user CardNo=\tPin={$pin}\tPassword=\tGroup=0\tStartTime=0\tEndTime=0\tName={$name}\tPrivilege=0";
        }

        return "DATA UPDATE USERINFO PIN={$pin}\tName={$name}\tPri=0\tPasswd=\tCard=\tGrp=1\tTZ=0000000100000000\tVerify=0";
    }

    private function deviceName(Member $member): string
    {
        $name = trim($member->full_name);
        $name = preg_replace('/[^\p{L}\p{N}\s\.\-\_]/u', '', $name) ?: ('User ' . $member->device_user_id);
        $name = trim(preg_replace('/\s+/', ' ', $name));

        return mb_strlen($name) > 24 ? mb_substr($name, 0, 24) : $name;
    }
}
