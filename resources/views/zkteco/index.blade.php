@extends('layouts.app')

@section('title', 'Biometric Device')

@section('content')
<div class="page-toolbar">
    <div>
        <h1>Biometric Devices</h1>
        <p>SenseFace 2A (push) and K50 (LAN pull) check-in machines</p>
    </div>
    <div class="toolbar-actions">
        <a href="{{ route('zkteco.welcome') }}" class="btn btn-primary" target="_blank" rel="noopener">
            <svg viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
            Open Check-in Display
        </a>
    </div>
</div>

<div class="mini-stats">
    <div class="mini-stat"><div class="label">Devices</div><div class="value">{{ number_format($stats['devices']) }}</div></div>
    <div class="mini-stat"><div class="label">Online (5 min)</div><div class="value" style="color:#22c55e">{{ number_format($stats['online']) }}</div></div>
    <div class="mini-stat"><div class="label">Punches Today</div><div class="value">{{ number_format($stats['today']) }}</div></div>
    <div class="mini-stat"><div class="label">Unmatched PIN</div><div class="value" style="color:#f59e0b">{{ number_format($stats['unmatched']) }}</div></div>
</div>

<div class="form-card" style="margin-bottom:18px">
    <div class="card-head" style="margin-bottom:14px">
        <h3 style="font-size:14.5px">Old K50: connect by IP (LAN pull)</h3>
    </div>
    <form method="POST" action="{{ route('zkteco.connect') }}" class="filter-bar" style="margin-bottom:0;align-items:flex-end">
        @csrf
        <div class="form-group" style="margin:0;min-width:180px">
            <label>Device IP</label>
            <input type="text" name="ip" class="form-control" value="{{ $defaultDeviceIp }}" placeholder="192.168.100.205" required>
        </div>
        <div class="form-group" style="margin:0;min-width:110px">
            <label>Port</label>
            <input type="number" name="port" class="form-control" value="{{ old('port', 4370) }}">
        </div>
        <div class="form-group" style="margin:0;min-width:130px">
            <label>Sync last days</label>
            <input type="number" name="sync_days" class="form-control" value="{{ old('sync_days', 2) }}" min="1" max="30">
        </div>
        <button type="submit" class="btn btn-primary">Connect &amp; Sync</button>
    </form>
    <p style="font-size:12px;color:var(--text-dim);margin-top:10px">
        Only for the K50. The SenseFace 2A does not use this — it connects by itself (see below).
    </p>
</div>

<div class="report-grid" style="margin-bottom:18px">
    <div class="form-card">
        <div class="card-head" style="margin-bottom:12px">
            <h3 style="font-size:14.5px">SenseFace 2A setup (push mode)</h3>
        </div>
        <ol style="padding-left:18px;font-size:13px;line-height:1.7;color:var(--text)">
            <li>On the SenseFace: <strong>Menu → COMM → Cloud Server Setting</strong>.</li>
            <li><strong>Server Mode:</strong> ADMS &nbsp;·&nbsp; <strong>Enable Domain Name:</strong> OFF &nbsp;·&nbsp; <strong>HTTPS:</strong> OFF</li>
            <li><strong>Server Address:</strong> <code style="font-size:14px">{{ $pcLanIp }}</code></li>
            <li><strong>Server Port:</strong> <code style="font-size:14px">{{ $serverPort }}</code></li>
            <li>Save. Within a minute the machine appears under <strong>Registered devices</strong> as <em>push</em>.</li>
            <li>Then press <strong>Send members</strong> on its row. Members enroll face/finger on the machine using their ID.</li>
        </ol>
        <div style="margin-top:14px;padding:12px;border:1px solid var(--border);border-radius:10px;background:var(--bg-elev)">
            <div style="font-size:11.5px;color:var(--text-mute);margin-bottom:4px">Machine sends punches to</div>
            <div style="font-weight:600;word-break:break-all">{{ $admsPath }}</div>
            @if(count($lanIps) > 1)
                <div style="font-size:11.5px;color:var(--text-mute);margin-top:6px">This PC's addresses: {{ implode(', ', $lanIps) }}</div>
            @endif
        </div>
        @if($appUrlMismatch)
            <div style="margin-top:10px;padding:10px 12px;border-radius:10px;background:rgba(245,158,11,.12);color:#b45309;font-size:12.5px">
                APP_URL in <code>.env</code> points to <code>{{ parse_url($serverUrl, PHP_URL_HOST) }}</code>, but this PC is
                <code>{{ implode(', ', $lanIps) }}</code>. Update APP_URL so the machine and other PCs use the right address.
            </div>
        @endif
    </div>

    <div class="form-card">
        <div class="card-head" style="margin-bottom:12px">
            <h3 style="font-size:14.5px">How punches map</h3>
        </div>
        <ul style="padding-left:18px;font-size:13px;line-height:1.7;color:var(--text)">
            <li>Device user ID / PIN → member <strong>Device PIN</strong> field.</li>
            <li>First scan of the day → <strong>check-in</strong>.</li>
            <li>Later scan same day → <strong>check-out</strong>.</li>
            <li>Unmatched PIN stays in punch log until you set Device PIN on the member.</li>
            <li>Attendance method is set to <strong>biometric</strong>.</li>
        </ul>
        <p style="font-size:12.5px;color:var(--text-dim);margin-top:12px">
            Tip: set Device PIN to a simple number (e.g. <code>12</code>) and enroll that same ID on the K50.
        </p>
        <a href="{{ route('members.index') }}" class="btn btn-secondary" style="margin-top:12px">Open Members</a>
        <a href="{{ route('attendance.index') }}" class="btn btn-ghost" style="margin-top:12px">View Attendance</a>
        <a href="{{ route('zkteco.welcome') }}" class="btn btn-primary" style="margin-top:12px" target="_blank" rel="noopener">Check-in Display</a>
    </div>
</div>

<div class="table-card" style="margin-bottom:18px">
    <div class="card-head" style="padding:14px 16px;border-bottom:1px solid var(--border)">
        <h3 style="font-size:14.5px">Registered devices</h3>
    </div>
    @if($devices->count())
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Serial</th>
                        <th>Model</th>
                        <th>Mode</th>
                        <th>IP</th>
                        <th>Last seen</th>
                        <th>Status</th>
                        <th style="text-align:right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($devices as $device)
                        <tr>
                            <td style="font-weight:600">{{ $device->name ?: 'ZKTeco' }}</td>
                            <td><span class="code-pill">{{ $device->serial_number }}</span></td>
                            <td>{{ $device->model ?: '—' }}</td>
                            <td>
                                @if($device->isPush())
                                    <span class="code-pill">push{{ $device->push_version ? ' '.$device->push_version : '' }}</span>
                                    @php($q = $queueStats[$device->id] ?? null)
                                    @if($q && ($q['pending'] + $q['sent'] + $q['done'] + $q['failed']) > 0)
                                        <div style="font-size:11.5px;color:var(--text-mute);margin-top:4px;white-space:nowrap">
                                            Users: {{ $q['done'] }} saved
                                            @if($q['pending'] + $q['sent']) · {{ $q['pending'] + $q['sent'] }} waiting @endif
                                            @if($q['failed']) · <span style="color:#ef4444">{{ $q['failed'] }} failed</span> @endif
                                        </div>
                                    @endif
                                @else
                                    <span class="code-pill">pull</span>
                                @endif
                            </td>
                            <td>{{ $device->ip_address ?: '—' }}</td>
                            <td>{{ $device->last_seen_at?->format('M d, Y H:i') ?? 'Never' }}</td>
                            <td>
                                @if(! $device->is_active)
                                    <span class="status-badge cancelled">Disabled</span>
                                @elseif($device->isOnline())
                                    <span class="status-badge active">Online</span>
                                @else
                                    <span class="status-badge leave">Offline</span>
                                @endif
                            </td>
                            <td>
                                <div class="table-actions" style="flex-wrap:wrap;justify-content:flex-end">
                                    @if($device->isPush() && $device->is_active)
                                        <form action="{{ route('zkteco.push-members', $device) }}" method="POST" style="display:flex;gap:6px;align-items:center"
                                              onsubmit="return confirm('Send these members to {{ $device->name }}?')">
                                            @csrf
                                            <select name="scope" class="form-control" style="height:32px;padding:0 8px;font-size:12.5px;width:auto">
                                                <option value="recommended">Active + visited in last 4 months</option>
                                                <option value="active">Active members only</option>
                                                <option value="all">All members</option>
                                            </select>
                                            <button type="submit" class="btn btn-primary" style="height:32px;padding:0 12px;font-size:12.5px">Send members</button>
                                        </form>
                                        @if(($queueStats[$device->id]['failed'] ?? 0) > 0)
                                            <form action="{{ route('zkteco.retry-failed', $device) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-secondary" style="height:32px;padding:0 10px;font-size:12.5px">Retry failed</button>
                                            </form>
                                        @endif
                                    @endif
                                    <form action="{{ route('zkteco.toggle', $device) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-ghost" style="height:32px;padding:0 10px;font-size:12.5px"
                                                title="{{ $device->is_active ? 'Stop using this machine' : 'Use this machine again' }}">
                                            {{ $device->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                    </form>
                                    @if($device->ip_address && ! $device->isPush())
                                        <form action="{{ route('zkteco.sync', $device) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn-icon" title="Sync now">
                                                <svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 0 0-15.5-6.4"/><path d="M3 4v5h5"/><path d="M3 12a9 9 0 0 0 15.5 6.4"/><path d="M21 20v-5h-5"/></svg>
                                            </button>
                                        </form>
                                    @endif
                                    <form action="{{ route('zkteco.destroy', $device) }}" method="POST" onsubmit="return confirm('Remove this device record?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn-icon danger" title="Remove">
                                            <svg viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/></svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty-state">
            <h3>No device connected yet</h3>
            <p>Set the SenseFace Cloud Server to this PC (see above). It appears here after its first contact.</p>
        </div>
    @endif
</div>

<div class="table-card">
    <div class="card-head" style="padding:14px 16px;border-bottom:1px solid var(--border)">
        <h3 style="font-size:14.5px">Recent punches</h3>
    </div>
    @if($punches->count())
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Device PIN</th>
                        <th>Member</th>
                        <th>Serial</th>
                        <th>Applied as</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($punches as $punch)
                        <tr>
                            <td>{{ $punch->punched_at?->format('M d, Y H:i:s') }}</td>
                            <td><span class="code-pill">{{ $punch->device_user_id }}</span></td>
                            <td>
                                @if($punch->member)
                                    <a href="{{ route('members.show', $punch->member) }}">{{ $punch->member->full_name }}</a>
                                @else
                                    <span style="color:var(--text-mute)">Not linked</span>
                                @endif
                            </td>
                            <td style="font-size:12px;color:var(--text-mute)">{{ $punch->serial_number }}</td>
                            <td><span class="status-badge {{ $punch->applied_as === 'unmatched' ? 'leave' : ($punch->applied_as === 'ignored' ? 'pending' : 'active') }}">{{ str_replace('_', ' ', $punch->applied_as) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('partials.pagination', ['paginator' => $punches])
    @else
        <div class="empty-state">
            <h3>No punches yet</h3>
            <p>When a member scans on the K50, punches show here and update Attendance.</p>
        </div>
    @endif
</div>
@endsection
