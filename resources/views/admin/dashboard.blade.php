@extends('layouts.admin')

@section('title', 'Dashboard PC')

@section('content')
@php
    $kpis = [
        ['label' => 'PC ter-scan', 'value' => $computers->count(), 'icon' => 'ri-computer-line', 'color' => 'primary', 'note' => $scansLast24h.' scan dalam 24 jam'],
        ['label' => 'PROBLEM', 'value' => $statusCounts['problem'], 'icon' => 'ri-error-warning-line', 'color' => 'danger', 'note' => 'Perlu ditangani'],
        ['label' => 'WARNING', 'value' => $statusCounts['warning'], 'icon' => 'ri-alert-line', 'color' => 'warning', 'note' => 'Perlu dipantau'],
        ['label' => 'OK', 'value' => $statusCounts['ok'], 'icon' => 'ri-checkbox-circle-line', 'color' => 'success', 'note' => 'Sehat'],
    ];
@endphp

<div class="row">
    @foreach ($kpis as $kpi)
        <div class="col-md-6 col-xl-3">
            <div class="card card-animate">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <p class="fw-medium text-muted mb-0">{{ $kpi['label'] }}</p>
                            <h2 class="mt-4 ff-secondary fw-semibold">
                                <span class="counter-value" data-target="{{ $kpi['value'] }}">{{ $kpi['value'] }}</span>
                            </h2>
                            <p class="mb-0 text-muted">{{ $kpi['note'] }}</p>
                        </div>
                        <div>
                            <div class="avatar-sm flex-shrink-0">
                                <span class="avatar-title bg-{{ $kpi['color'] }}-subtle rounded-circle fs-2">
                                    <i class="{{ $kpi['icon'] }} text-{{ $kpi['color'] }}"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row">
    <div class="col-xl-8">
        <div class="card card-height-100">
            <div class="card-header border-0 align-items-center d-flex">
                <h4 class="card-title mb-0 flex-grow-1">Hasil Scan 14 Hari Terakhir</h4>
            </div>
            <div class="card-body p-0 pb-2">
                <div id="scan-trend-chart" class="apex-charts" dir="ltr"></div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card card-height-100">
            <div class="card-header align-items-center d-flex">
                <h4 class="card-title mb-0 flex-grow-1">Status PC Saat Ini</h4>
            </div>
            <div class="card-body">
                <div id="status-donut-chart" class="apex-charts" dir="ltr"></div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header align-items-center d-flex flex-wrap gap-2">
                <h4 class="card-title mb-0 flex-grow-1">Daftar PC</h4>
                <div class="btn-group btn-group-sm" role="group" aria-label="Filter status">
                    <button type="button" class="btn btn-soft-secondary active" data-filter-status="">Semua</button>
                    <button type="button" class="btn btn-soft-danger" data-filter-status="problem">PROBLEM</button>
                    <button type="button" class="btn btn-soft-warning" data-filter-status="warning">WARNING</button>
                    <button type="button" class="btn btn-soft-success" data-filter-status="ok">OK</button>
                </div>
                <div class="search-box">
                    <input type="search" class="form-control form-control-sm" id="computer-search" placeholder="Cari nama PC / IP...">
                    <i class="ri-search-line search-icon"></i>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive table-card">
                    <table class="table table-hover table-nowrap align-middle mb-0 table-clickable" id="computer-table">
                        <thead class="table-light text-muted">
                            <tr>
                                <th scope="col">Nama PC</th>
                                <th scope="col">IP Address</th>
                                <th scope="col">Status</th>
                                <th scope="col">Problems</th>
                                <th scope="col">Warnings</th>
                                <th scope="col">Recommendations</th>
                                <th scope="col">Scan Terakhir</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($computers as $computer)
                                @php($scan = $computer->latestScanLog)
                                <tr data-href="{{ route('admin.computers.show', $computer) }}"
                                    data-status="{{ $computer->status->value }}"
                                    data-search="{{ strtolower($computer->hostname.' '.$computer->ip_address) }}">
                                    <td>
                                        <a href="{{ route('admin.computers.show', $computer) }}" class="fw-medium link-primary">{{ $computer->hostname }}</a>
                                        <div class="text-muted fs-12">{{ $computer->os_caption }}</div>
                                    </td>
                                    <td>{{ $computer->ip_address ?? '-' }}</td>
                                    <td>@include('admin.partials.status-badge', ['status' => $computer->status])</td>
                                    <td class="text-wrap">@include('admin.partials.short-list', ['items' => $scan?->problems ?? [], 'class' => 'text-danger'])</td>
                                    <td class="text-wrap">@include('admin.partials.short-list', ['items' => $scan?->warnings ?? [], 'class' => 'text-warning'])</td>
                                    <td class="text-wrap">@include('admin.partials.short-list', ['items' => $scan?->recommendations ?? []])</td>
                                    <td>
                                        {{ $computer->last_scanned_at->format('d M Y H:i') }}
                                        <div class="text-muted fs-12">{{ $computer->last_scanned_at->diffForHumans() }}</div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">Belum ada PC yang di-scan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="scan-trend-data">@json($trend)</script>
<script type="application/json" id="status-donut-data">@json($donut)</script>
@endsection
