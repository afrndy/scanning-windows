@extends('layouts.admin')

@section('title', $computer->hostname)

@section('breadcrumb')
    <li class="breadcrumb-item active">{{ $computer->hostname }}</li>
@endsection

@section('content')
@php
    $fmt = fn ($value, $suffix = '') => $value === null ? '-' : rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',').$suffix;
    $metrics = [
        ['label' => 'CPU', 'value' => $fmt($scan->cpu_load_pct, '%'), 'icon' => 'ri-cpu-line', 'color' => 'info', 'note' => 'Beban saat scan'],
        ['label' => 'RAM terpakai', 'value' => $fmt($scan->used_ram_pct, '%'), 'icon' => 'ri-database-2-line', 'color' => 'primary', 'note' => 'Sisa '.$fmt($scan->free_ram_gb, ' GB').' dari '.$fmt($scan->total_ram_gb, ' GB')],
        ['label' => 'Sisa drive C:', 'value' => $fmt($scan->c_drive_free_gb, ' GB'), 'icon' => 'ri-hard-drive-2-line', 'color' => 'warning', 'note' => $fmt($scan->c_drive_free_pct, '%').' kosong'],
        ['label' => 'Uptime', 'value' => $fmt($scan->uptime_hours === null ? null : $scan->uptime_hours / 24, ' hari'), 'icon' => 'ri-time-line', 'color' => 'success', 'note' => $fmt($scan->uptime_hours, ' jam').' sejak restart penuh'],
    ];
    $hungApps = $scan->payloadList('hung_apps');
    $processes = $scan->payloadList('top_processes');
    $services = $scan->payloadList('stopped_auto_services');
    $events = $scan->payloadList('recent_errors');
    $eventSummary = collect($scan->payloadList('event_summary'))
        ->filter(fn ($row) => $row['Critical'] + $row['Error'] + $row['Warning'] > 0)
        ->sortByDesc(fn ($row) => [$row['Critical'], $row['Error'], $row['Warning']]);
    $skippedLogs = $scan->payloadList('event_skipped_logs');
    $eventHours = $scan->payload['event_hours'] ?? 72;
    $eventPeriod = $eventHours % 24 === 0 ? ($eventHours / 24).' hari terakhir' : $eventHours.' jam terakhir';
    $logicalDisks = $scan->payloadList('logical_disks');
    $physicalDisks = $scan->payloadList('physical_disks');
@endphp

<div class="card">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div class="avatar-md flex-shrink-0">
            <span class="avatar-title bg-{{ $scan->status->color() }}-subtle text-{{ $scan->status->color() }} rounded-circle fs-1"><i class="ri-computer-line"></i></span>
        </div>
        <div class="flex-grow-1">
            <h4 class="mb-1">{{ $computer->hostname }} @include('admin.partials.status-badge', ['status' => $scan->status, 'class' => 'fs-12 align-middle'])</h4>
            <p class="text-muted mb-0">
                {{ $scan->ip_address ?? 'IP tidak terdeteksi' }} &middot; {{ $scan->os_caption ?? '-' }}
                &middot; Scan {{ $scan->scanned_at->format('d M Y H:i') }} ({{ $scan->scanned_at->diffForHumans() }})
            </p>
        </div>
        @if ($scan->isNot($computer->latestScanLog))
            <a href="{{ route('admin.computers.show', $computer) }}" class="btn btn-soft-primary btn-sm">Lihat scan terbaru</a>
        @endif
    </div>
</div>

<div class="row">
    @foreach ($metrics as $metric)
        <div class="col-md-6 col-xl-3">
            <div class="card card-animate">
                <div class="card-body d-flex justify-content-between">
                    <div>
                        <p class="fw-medium text-muted mb-0">{{ $metric['label'] }}</p>
                        <h3 class="mt-3 fw-semibold">{{ $metric['value'] }}</h3>
                        <p class="mb-0 text-muted fs-12">{{ $metric['note'] }}</p>
                    </div>
                    <div class="avatar-sm flex-shrink-0">
                        <span class="avatar-title bg-{{ $metric['color'] }}-subtle rounded-circle fs-2"><i class="{{ $metric['icon'] }} text-{{ $metric['color'] }}"></i></span>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row">
    @foreach ([['Problems', $scan->problems, 'danger', 'ri-error-warning-line', 'Tidak ada problem.'], ['Warnings', $scan->warnings, 'warning', 'ri-alert-line', 'Tidak ada warning.'], ['Recommendations', $scan->recommendations, 'success', 'ri-lightbulb-line', 'Tidak ada rekomendasi.']] as [$title, $items, $color, $icon, $empty])
        <div class="col-lg-4">
            <div class="card h-100 border-top border-{{ $color }} border-3">
                <div class="card-header">
                    <h5 class="card-title mb-0 text-{{ $color }}"><i class="{{ $icon }} me-1"></i> {{ $title }} <span class="badge bg-{{ $color }}-subtle text-{{ $color }} ms-1">{{ count($items) }}</span></h5>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse ($items as $item)
                        <li class="list-group-item">{{ $item }}</li>
                    @empty
                        <li class="list-group-item text-muted">{{ $empty }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" role="tablist">
            <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tab-hung" role="tab">Hung Apps <span class="badge bg-danger-subtle text-danger ms-1">{{ count($hungApps) }}</span></a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-processes" role="tab">Top Processes</a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-services" role="tab">Stopped Auto Services <span class="badge bg-warning-subtle text-warning ms-1">{{ count($services) }}</span></a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-events" role="tab">Event Log <span class="badge bg-danger-subtle text-danger ms-1">{{ count($events) }}</span></a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-disks" role="tab">Disk</a></li>
        </ul>
    </div>
    <div class="card-body">
        <div class="tab-content">
            <div class="tab-pane active" id="tab-hung" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-sm table-nowrap align-middle mb-0">
                        <thead class="table-light"><tr><th>Nama</th><th>PID</th><th>Judul Jendela</th><th class="text-end">RAM (MB)</th><th class="text-end">CPU (detik)</th></tr></thead>
                        <tbody>
                            @forelse ($hungApps as $app)
                                <tr>
                                    <td class="fw-medium text-danger">{{ $app['Name'] }}</td>
                                    <td>{{ $app['Id'] }}</td>
                                    <td class="text-wrap">{{ $app['MainWindowTitle'] ?? '-' }}</td>
                                    <td class="text-end">{{ $fmt($app['RamMB'] ?? null) }}</td>
                                    <td class="text-end">{{ $fmt($app['CpuSec'] ?? null) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">Tidak ada aplikasi hang saat scan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="tab-pane" id="tab-processes" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-sm table-nowrap align-middle mb-0">
                        <thead class="table-light"><tr><th>Nama</th><th>PID</th><th class="text-end">RAM (MB)</th><th class="text-end">CPU (detik)</th><th>Responding</th></tr></thead>
                        <tbody>
                            @forelse (collect($processes)->sortByDesc('RamMB') as $process)
                                <tr>
                                    <td class="fw-medium">{{ $process['Name'] }}</td>
                                    <td>{{ $process['Id'] }}</td>
                                    <td class="text-end">{{ $fmt($process['RamMB'] ?? null) }}</td>
                                    <td class="text-end">{{ $fmt($process['CpuSec'] ?? null) }}</td>
                                    <td>
                                        @if (($process['Responding'] ?? true) === false)
                                            <span class="badge bg-danger-subtle text-danger">Tidak</span>
                                        @else
                                            <span class="badge bg-success-subtle text-success">Ya</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">Tidak ada data proses.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="tab-pane" id="tab-services" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-sm table-nowrap align-middle mb-0">
                        <thead class="table-light"><tr><th>Service</th><th>Nama Tampilan</th><th>Start Mode</th><th>State</th></tr></thead>
                        <tbody>
                            @forelse ($services as $service)
                                <tr>
                                    <td class="fw-medium">{{ $service['Name'] }}</td>
                                    <td>{{ $service['DisplayName'] }}</td>
                                    <td>{{ $service['StartMode'] ?? '-' }}</td>
                                    <td><span class="badge bg-warning-subtle text-warning">{{ $service['State'] ?? 'Stopped' }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted text-center">Semua service Automatic berjalan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="tab-pane" id="tab-events" role="tabpanel">
                <p class="text-muted mb-3">
                    Critical, Error, dan Warning dari semua log Event Viewer dalam {{ $eventPeriod }}.
                    @if ($scan->payload['is_admin'] ?? false)
                        Scan dijalankan sebagai Administrator.
                    @endif
                </p>

                @if ($skippedLogs !== [])
                    <div class="alert alert-warning py-2 fs-12">
                        Log tidak terbaca: {{ implode(', ', array_slice($skippedLogs, 0, 10)) }}{{ count($skippedLogs) > 10 ? ' dan '.(count($skippedLogs) - 10).' lainnya' : '' }}.
                        @if (in_array('Security', $skippedLogs, true))
                            Log Security hanya terbaca bila launcher dijalankan dengan "Run as administrator".
                        @endif
                    </div>
                @endif

                @if ($eventSummary->isNotEmpty())
                    <h6 class="text-muted text-uppercase fs-12 mb-2">Ringkasan per log ({{ $eventSummary->count() }} log)</h6>
                    <div class="table-responsive mb-4" style="max-height: 22rem;">
                        <table class="table table-sm table-nowrap align-middle mb-0">
                            <thead class="table-light"><tr><th>Log</th><th class="text-end">Critical</th><th class="text-end">Error</th><th class="text-end">Warning</th></tr></thead>
                            <tbody>
                                @foreach ($eventSummary as $row)
                                    <tr>
                                        <td>{{ $row['LogName'] }} @if ($row['Capped'] ?? false)<span class="badge bg-secondary-subtle text-secondary ms-1" title="Hanya sebagian event yang dihitung">terpotong</span>@endif</td>
                                        <td class="text-end {{ $row['Critical'] > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $row['Critical'] }}</td>
                                        <td class="text-end {{ $row['Error'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $row['Error'] }}</td>
                                        <td class="text-end {{ $row['Warning'] > 0 ? 'text-warning-emphasis' : 'text-muted' }}">{{ $row['Warning'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <h6 class="text-muted text-uppercase fs-12 mb-2">Detail event ({{ count($events) }})</h6>
                <div class="table-responsive" style="max-height: 40rem;">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Waktu</th><th>Log</th><th>Level</th><th>Provider</th><th>ID</th><th>Aplikasi</th><th>Pesan</th></tr></thead>
                        <tbody>
                            @forelse ($events as $event)
                                <tr>
                                    <td class="text-nowrap">{{ isset($event['TimeCreated']) ? \Illuminate\Support\Carbon::parse($event['TimeCreated'])->timezone(config('app.timezone'))->format('d M H:i') : '-' }}</td>
                                    <td class="fs-12">{{ $event['LogName'] }}</td>
                                    <td>
                                        @switch($event['Level'])
                                            @case(1)
                                                <span class="badge bg-danger">Critical</span>
                                                @break
                                            @case(2)
                                                <span class="badge bg-danger-subtle text-danger">Error</span>
                                                @break
                                            @default
                                                <span class="badge bg-warning-subtle text-warning-emphasis">Warning</span>
                                        @endswitch
                                    </td>
                                    <td class="text-nowrap">{{ $event['ProviderName'] }}</td>
                                    <td>{{ $event['Id'] }}</td>
                                    <td>{{ $event['app_name'] ?? '-' }}</td>
                                    <td class="text-wrap text-break fs-12" style="min-width: 18rem;">{{ $event['Message'] ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-muted text-center">Tidak ada event critical/error/warning dalam {{ $eventPeriod }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="tab-pane" id="tab-disks" role="tabpanel">
                <h6 class="text-muted text-uppercase fs-12 mb-2">Logical Disk</h6>
                <div class="table-responsive mb-4">
                    <table class="table table-sm table-nowrap align-middle mb-0">
                        <thead class="table-light"><tr><th>Drive</th><th>Label</th><th>File System</th><th class="text-end">Ukuran (GB)</th><th class="text-end">Sisa (GB)</th><th style="width: 30%">Sisa</th></tr></thead>
                        <tbody>
                            @forelse ($logicalDisks as $disk)
                                @php($freePct = $disk['FreePct'] ?? null)
                                <tr>
                                    <td class="fw-medium">{{ $disk['DeviceID'] }}</td>
                                    <td>{{ $disk['VolumeName'] ?? '-' }}</td>
                                    <td>{{ $disk['FileSystem'] ?? '-' }}</td>
                                    <td class="text-end">{{ $fmt($disk['SizeGB'] ?? null) }}</td>
                                    <td class="text-end">{{ $fmt($disk['FreeGB'] ?? null) }}</td>
                                    <td>
                                        @if ($freePct !== null)
                                            <div class="progress progress-sm">
                                                <div class="progress-bar bg-{{ $freePct < 10 ? 'danger' : ($freePct < 20 ? 'warning' : 'success') }}" style="width: {{ (float) $freePct }}%"></div>
                                            </div>
                                            <span class="fs-12 text-muted">{{ $fmt($freePct, '%') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted text-center">Tidak ada data.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <h6 class="text-muted text-uppercase fs-12 mb-2">Physical Disk</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-nowrap align-middle mb-0">
                        <thead class="table-light"><tr><th>Nama</th><th>Media</th><th>Health</th><th>Operational</th><th class="text-end">Ukuran (GB)</th></tr></thead>
                        <tbody>
                            @forelse ($physicalDisks as $disk)
                                @php($healthy = strcasecmp($disk['HealthStatus'] ?? 'Healthy', 'Healthy') === 0)
                                <tr>
                                    <td class="fw-medium">{{ $disk['FriendlyName'] }}</td>
                                    <td>{{ $disk['MediaType'] ?? '-' }}</td>
                                    <td><span class="badge bg-{{ $healthy ? 'success' : 'danger' }}-subtle text-{{ $healthy ? 'success' : 'danger' }}">{{ $disk['HealthStatus'] ?? '-' }}</span></td>
                                    <td>{{ $disk['OperationalStatus'] ?? '-' }}</td>
                                    <td class="text-end">{{ $fmt($disk['SizeGB'] ?? null) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center">Get-PhysicalDisk tidak tersedia di PC ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><h4 class="card-title mb-0">Tren Metrik</h4></div>
            <div class="card-body">
                <div id="computer-trend-chart" class="apex-charts" dir="ltr"></div>
            </div>
        </div>
    </div>
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><h4 class="card-title mb-0">Riwayat Scan</h4></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-nowrap align-middle mb-0 table-clickable">
                        <thead class="table-light text-muted">
                            <tr><th>Waktu</th><th>Status</th><th class="text-end">CPU</th><th class="text-end">RAM</th><th class="text-end">C: kosong</th><th class="text-end">Problem</th><th class="text-end">Warning</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($history as $log)
                                <tr data-href="{{ route('admin.computers.show', [$computer, 'scan' => $log->id]) }}" @class(['table-active' => $log->is($scan)])>
                                    <td>{{ $log->scanned_at->format('d M Y H:i') }}</td>
                                    <td>@include('admin.partials.status-badge', ['status' => $log->status])</td>
                                    <td class="text-end">{{ $fmt($log->cpu_load_pct, '%') }}</td>
                                    <td class="text-end">{{ $fmt($log->used_ram_pct, '%') }}</td>
                                    <td class="text-end">{{ $fmt($log->c_drive_free_pct, '%') }}</td>
                                    <td class="text-end">{{ count($log->problems) }}</td>
                                    <td class="text-end">{{ count($log->warnings) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="computer-trend-data">@json($trend)</script>
@endsection
