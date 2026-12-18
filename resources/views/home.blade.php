@extends('layouts.blank')

@section('title', 'Scan PC')
@section('subtitle', 'Cek kesehatan Windows PC Anda dalam 1-2 menit')

@section('content')
<div class="row justify-content-center">
    <div class="col-xl-10">

        <div class="card">
            <div class="card-body p-4">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8">
                        <h5 class="mb-3">Cara scan</h5>
                        <ol class="text-muted mb-0 ps-3">
                            <li class="mb-1">Klik <strong>Scan Now</strong>. File <code>WinScan-xxxxxxxx.cmd</code> akan terunduh.</li>
                            <li class="mb-1">Buka file tersebut dari folder Downloads. Jendela hitam akan menampilkan progres 0-100%.</li>
                            <li>Biarkan halaman ini terbuka. Hasil diagnosis muncul otomatis setelah scan selesai.</li>
                        </ol>
                        <p class="text-muted fs-12 mt-3 mb-0">
                            Skrip hanya membaca data (read-only): CPU, RAM, disk, proses, service, dan Event Log. Tidak ada file atau setting yang diubah.
                        </p>
                    </div>
                    <div class="col-lg-4 text-lg-end">
                        <button type="button" id="scan-now" class="btn btn-primary btn-lg px-4"
                                data-session-url="{{ route('api.session') }}">
                            <i class="ri-radar-line align-middle me-1"></i> Scan Now
                        </button>
                        <div>
                            <button type="button" id="scan-cancel" class="btn btn-soft-danger mt-2 d-none">
                                <i class="ri-close-circle-line align-middle me-1"></i> Batal Scan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card d-none" id="scan-progress">
            <div class="card-header d-flex align-items-center">
                <h5 class="card-title mb-0 flex-grow-1">Status Sesi Scan</h5>
                <span class="badge bg-info-subtle text-info fs-12" id="session-status">PENDING</span>
            </div>
            <div class="card-body">
                <div class="progress progress-lg mb-3">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" id="progress-bar" role="progressbar" style="width: 0%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>
                </div>
                <ul class="list-unstyled mb-3" id="progress-steps">
                    <li data-step="session"><i class="ri-checkbox-blank-circle-line align-middle me-2"></i>Membuat sesi scan</li>
                    <li data-step="download"><i class="ri-checkbox-blank-circle-line align-middle me-2"></i>Mengunduh launcher <code id="launcher-name"></code></li>
                    <li data-step="run"><i class="ri-checkbox-blank-circle-line align-middle me-2"></i>Jalankan launcher dari folder Downloads, tunggu sampai 100%</li>
                    <li data-step="done"><i class="ri-checkbox-blank-circle-line align-middle me-2"></i>Hasil diterima server</li>
                </ul>
                <div class="d-flex flex-wrap gap-3 text-muted fs-12">
                    <span>Sesi: <code id="session-id">-</code></span>
                    <span>Menunggu: <span id="elapsed">0</span> detik</span>
                    <span>Berlaku sampai: <span id="expires-at">-</span></span>
                    <a href="#" class="link-primary d-none" id="redownload">Unduh ulang launcher</a>
                </div>
                <div class="alert alert-danger mt-3 mb-0 d-none" id="scan-error" role="alert"></div>
            </div>
        </div>

        <div class="d-none" id="scan-result">
            <div class="card">
                <div class="card-body d-flex flex-wrap align-items-center gap-3">
                    <div class="avatar-sm flex-shrink-0">
                        <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-3"><i class="ri-computer-line"></i></span>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="mb-1" id="result-hostname">-</h5>
                        <p class="text-muted mb-0"><span id="result-ip">-</span> &middot; <span id="result-os">-</span> &middot; <span id="result-time">-</span></p>
                    </div>
                    <span class="badge fs-14" id="result-status">-</span>
                </div>
            </div>

            <div class="row" id="result-metrics"></div>

            <div class="row">
                <div class="col-lg-4">
                    <div class="card border-top border-danger border-3">
                        <div class="card-header"><h5 class="card-title mb-0 text-danger"><i class="ri-error-warning-line me-1"></i> Problems</h5></div>
                        <ul class="list-group list-group-flush" id="result-problems"></ul>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card border-top border-warning border-3">
                        <div class="card-header"><h5 class="card-title mb-0 text-warning"><i class="ri-alert-line me-1"></i> Warnings</h5></div>
                        <ul class="list-group list-group-flush" id="result-warnings"></ul>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card border-top border-success border-3">
                        <div class="card-header"><h5 class="card-title mb-0 text-success"><i class="ri-lightbulb-line me-1"></i> Recommendations</h5></div>
                        <ul class="list-group list-group-flush" id="result-recommendations"></ul>
                    </div>
                </div>
            </div>
        </div>

        @if ($installers->isNotEmpty())
            <form class="card" method="GET" action="{{ route('installers.bundle') }}" id="install-all-form">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <h5 class="card-title mb-0 flex-grow-1"><i class="ri-install-line align-middle me-1"></i> Instalasi Aplikasi</h5>
                    <button type="submit" class="btn btn-success btn-sm" id="install-all-button">
                        <i class="ri-download-2-line me-1"></i> Install Semua (<span id="install-all-count">{{ $installers->count() }}</span>)
                    </button>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3">
                        Centang aplikasi yang mau dipasang, klik <strong>Install Semua</strong>, lalu buka file <code>.cmd</code> dari folder Downloads dan pilih <strong>Yes</strong> sekali saat Windows meminta izin administrator. Semua aplikasi dipasang berurutan secara otomatis.
                    </p>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="install-select-all" checked>
                        <label class="form-check-label fw-medium" for="install-select-all">Centang semua</label>
                    </div>
                    {{-- 3 rows of cards visible (sized by winscan-home.js); the rest scrolls. --}}
                    <div class="position-relative overflow-y-auto overflow-x-hidden" id="installer-grid" data-visible-grid-rows="3">
                    <div class="row g-3">
                        @foreach ($installers as $installer)
                            <div class="col-sm-6 col-lg-4">
                                <div class="border rounded p-3 h-100 d-flex flex-column">
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="checkbox" name="apps[]" value="{{ $installer->slug }}" id="app-{{ $installer->slug }}" checked>
                                        <label class="form-check-label h6 mb-0" for="app-{{ $installer->slug }}">{{ $installer->name }}</label>
                                    </div>
                                    <p class="text-muted fs-12 mb-2">
                                        {{ $installer->version ? 'Versi '.$installer->version.' · ' : '' }}{{ $installer->humanFileSize() }}
                                    </p>
                                    @if ($installer->description)
                                        <p class="text-muted fs-12 mb-2">{{ $installer->description }}</p>
                                    @endif
                                    <a href="{{ route('installers.launcher', $installer) }}" class="btn btn-soft-success btn-sm mt-auto">
                                        <i class="ri-download-2-line me-1"></i> Install ini saja
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    </div>
                </div>
            </form>
        @endif

    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/winscan-home.js') }}?v={{ filemtime(public_path('js/winscan-home.js')) }}"></script>
@endpush
