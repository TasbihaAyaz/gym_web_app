<?php

namespace App\Http\Controllers;

use App\Services\ZktecoAdmsService;
use App\Services\ZktecoCommandQueue;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * ZKTeco ADMS / Push protocol endpoints (K50 push, SenseFace 2A and similar).
 * Device must reach this app on the LAN (no login — CSRF exempt).
 *
 * The device always calls http://<server>/iclock/..., so Apache must forward
 * /iclock to this app when it lives in a sub-folder (see deploy/htdocs/.htaccess).
 */
class IclockController extends Controller
{
    public function __construct(
        private ZktecoAdmsService $adms,
        private ZktecoCommandQueue $queue,
    ) {
    }

    public function cdata(Request $request): Response
    {
        $serial = $this->serial($request);
        if ($serial === '') {
            return $this->plain('OK');
        }

        $device = $this->adms->touchDevice($serial, $request->ip(), true, $this->pushVersion($request));

        // Handshake / options poll
        if ($request->isMethod('get') || $request->query('options') === 'all' || $request->has('options')) {
            return $this->plain($this->adms->handshakeOptions($device));
        }

        $table = strtoupper((string) $request->query('table', $request->input('table', '')));
        $body = (string) $request->getContent();
        $stamp = $request->query('Stamp', $request->input('Stamp'));
        $stampInt = is_numeric($stamp) ? (int) $stamp : null;

        try {
            if (in_array($table, ['ATTLOG', 'RTLOG', 'TRANSACTION'], true)) {
                $count = $this->adms->ingestAttLog($serial, $body, $stampInt);

                return $this->plain('OK: ' . $count);
            }

            if ($table === 'OPERLOG' || $table === 'OPLOG') {
                $count = $this->adms->ingestOperLog($serial, $body, $stampInt);

                return $this->plain('OK: ' . $count);
            }

            // Unknown table (photos, templates, state...) — acknowledge so device does not retry forever
            $lines = preg_split('/\r\n|\r|\n/', trim($body)) ?: [];
            $count = count(array_filter($lines, fn ($l) => trim($l) !== ''));

            return $this->plain('OK: ' . $count);
        } catch (\Throwable $e) {
            Log::error('ZKTeco ADMS error', [
                'sn' => $serial,
                'table' => $table,
                'message' => $e->getMessage(),
            ]);

            return $this->plain('ERROR: 0');
        }
    }

    /** Device polls here for queued commands (user create/update, etc.). */
    public function getrequest(Request $request): Response
    {
        $serial = $this->serial($request);
        if ($serial === '') {
            return $this->plain('OK');
        }

        $device = $this->adms->touchDevice($serial, $request->ip(), true, $this->pushVersion($request));

        return $this->plain($this->queue->nextBatch($device));
    }

    /** Device reports command results here: ID=12&Return=0&CMD=DATA */
    public function deviceCmd(Request $request): Response
    {
        $serial = $this->serial($request);
        if ($serial !== '') {
            $device = $this->adms->touchDevice($serial, $request->ip(), true, $this->pushVersion($request));
            $this->queue->recordResults($device, (string) $request->getContent());
        }

        return $this->plain('OK');
    }

    /** Push protocol 3.x: device registration. */
    public function registry(Request $request): Response
    {
        $serial = $this->serial($request);
        if ($serial === '') {
            return $this->plain('OK');
        }

        $device = $this->adms->touchDevice($serial, $request->ip(), true, $this->pushVersion($request) ?: '3');

        return $this->plain('RegistryCode=' . substr(md5('fitgen-' . $device->serial_number), 0, 10));
    }

    /** Push protocol 3.x: device asks for its configuration. */
    public function push(Request $request): Response
    {
        $serial = $this->serial($request);
        if ($serial === '') {
            return $this->plain('OK');
        }

        $device = $this->adms->touchDevice($serial, $request->ip(), true, $this->pushVersion($request));

        return $this->plain($this->adms->pushOptions($device));
    }

    /** Push protocol 3.x heartbeat. */
    public function ping(Request $request): Response
    {
        $serial = $this->serial($request);
        if ($serial !== '') {
            $this->adms->touchDevice($serial, $request->ip(), true, $this->pushVersion($request));
        }

        return $this->plain('OK');
    }

    /** Push protocol 3.x time sync: /iclock/rtdata?type=time */
    public function rtdata(Request $request): Response
    {
        $serial = $this->serial($request);
        if ($serial !== '') {
            $this->adms->touchDevice($serial, $request->ip(), true, $this->pushVersion($request));
        }

        $offset = now()->getOffset() / 3600;

        return $this->plain('DateTime=' . now()->timestamp . ',ServerTZ=' . sprintf('%+03d00', (int) $offset));
    }

    public function test(): Response
    {
        return $this->plain('OK');
    }

    private function serial(Request $request): string
    {
        return trim((string) $request->query('SN', $request->input('SN', '')));
    }

    private function pushVersion(Request $request): ?string
    {
        $v = $request->query('pushver', $request->query('PushVersion', $request->input('pushver')));

        return $v !== null ? trim((string) $v) : null;
    }

    private function plain(string $body): Response
    {
        return response($body, 200, [
            'Content-Type' => 'text/plain',
        ]);
    }
}
