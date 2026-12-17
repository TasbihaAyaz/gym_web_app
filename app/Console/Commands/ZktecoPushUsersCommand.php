<?php

namespace App\Console\Commands;

use App\Models\ZktecoDevice;
use App\Services\ZktecoCommandQueue;
use Illuminate\Console\Command;

/**
 * Queue members for a push-mode machine (SenseFace 2A). The machine collects
 * them on its next polls; progress shows on the Biometric Device page.
 *
 *   php artisan zkteco:push-users                 (active + visited in last 4 months)
 *   php artisan zkteco:push-users --scope=all
 *   php artisan zkteco:push-users --serial=ABC123 --scope=active
 */
class ZktecoPushUsersCommand extends Command
{
    protected $signature = 'zkteco:push-users {--serial= : Device serial (default: newest active push device)} {--scope=recommended : recommended|active|all}';

    protected $description = 'Send members to a push-mode ZKTeco machine (SenseFace 2A)';

    public function handle(ZktecoCommandQueue $queue): int
    {
        $scope = (string) $this->option('scope');
        if (! in_array($scope, ['recommended', 'active', 'all'], true)) {
            $this->error('Scope must be recommended, active or all.');

            return self::FAILURE;
        }

        $device = ZktecoDevice::query()
            ->where('comm_mode', 'push')
            ->where('is_active', true)
            ->when($this->option('serial'), fn ($q, $sn) => $q->where('serial_number', $sn))
            ->latest('last_seen_at')
            ->first();

        if (! $device) {
            $this->error('No active push-mode device yet. Set the machine Cloud Server to this PC first; it registers on first contact.');

            return self::FAILURE;
        }

        $count = $queue->queueMembers($device, $scope);
        $this->info("{$count} members queued for {$device->name} ({$device->serial_number}).");

        return self::SUCCESS;
    }
}
