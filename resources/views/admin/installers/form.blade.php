@extends('layouts.admin')

@section('title', $installer->exists ? 'Ubah Installer' : 'Tambah Installer')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.installers.index') }}">Instalasi Aplikasi</a></li>
    <li class="breadcrumb-item active">{{ $installer->exists ? $installer->name : 'Tambah' }}</li>
@endsection

@section('content')
<div class="row">
    <div class="col-xl-8">
        <div class="card">
            <div class="card-body p-4">
                @php($maxUploadBytes = \App\Models\Installer::maxUploadBytes())
                <form method="POST" enctype="multipart/form-data" id="installer-form"
                      data-max-bytes="{{ $maxUploadBytes }}" data-max-label="{{ \App\Models\Installer::humanBytes($maxUploadBytes) }}"
                      action="{{ $installer->exists ? route('admin.installers.update', $installer) : route('admin.installers.store') }}">
                    @csrf
                    @if ($installer->exists)
                        @method('PUT')
                    @endif

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="name" class="form-label">Nama aplikasi</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror @error('slug') is-invalid @enderror" id="name" name="name"
                                   value="{{ old('name', $installer->name) }}" required maxlength="60" placeholder="Google Chrome">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label for="version" class="form-label">Versi <span class="text-muted">(opsional)</span></label>
                            <input type="text" class="form-control @error('version') is-invalid @enderror" id="version" name="version"
                                   value="{{ old('version', $installer->version) }}" maxlength="40" placeholder="131.0">
                            @error('version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label">Keterangan <span class="text-muted">(opsional, tampil untuk user)</span></label>
                            <input type="text" class="form-control @error('description') is-invalid @enderror" id="description" name="description"
                                   value="{{ old('description', $installer->description) }}" maxlength="255">
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            <label for="file" class="form-label">File installer (.msi, .exe, atau .zip)</label>
                            <input type="file" class="form-control @error('file') is-invalid @enderror" id="file" name="file"
                                   accept=".msi,.exe,.zip" @unless ($installer->exists) required @endunless>
                            @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">
                                @if ($installer->exists)
                                    File sekarang: <code>{{ $installer->file_name }}</code> ({{ $installer->humanFileSize() }}). Kosongkan bila tidak diganti.
                                @else
                                    Maksimal {{ \App\Models\Installer::humanBytes($maxUploadBytes) }}.
                                @endif
                                @if ($maxUploadBytes < config('scanner.installers.max_upload_mb') * 1024 * 1024)
                                    <span class="text-warning-emphasis">Dibatasi PHP (upload_max_filesize / post_max_size).</span>
                                @endif
                            </div>
                        </div>

                        <div class="col-md-5">
                            <label for="entry_file" class="form-label">File yang dijalankan <span class="text-muted">(khusus .zip)</span></label>
                            <input type="text" class="form-control @error('entry_file') is-invalid @enderror" id="entry_file" name="entry_file"
                                   value="{{ old('entry_file', $installer->entry_file) }}" maxlength="200" placeholder="setup.exe">
                            @error('entry_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-7">
                            <label for="arguments" class="form-label">Argumen silent</label>
                            <input type="text" class="form-control font-monospace @error('arguments') is-invalid @enderror" id="arguments" name="arguments"
                                   value="{{ old('arguments', $installer->arguments) }}" maxlength="500" placeholder="{{ \App\Models\Installer::DEFAULT_MSI_ARGUMENTS }}">
                            @error('arguments')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Kosong pada .msi = <code>{{ \App\Models\Installer::DEFAULT_MSI_ARGUMENTS }}</code>. Pada .exe wajib diisi agar instalasi tanpa jendela.</div>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input type="hidden" name="is_public" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_public" name="is_public" value="1"
                                       @checked(old('is_public', $installer->is_public))>
                                <label class="form-check-label" for="is_public">Tampilkan di halaman user (semua orang di LAN bisa install)</label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary" id="installer-submit"><i class="ri-save-line me-1"></i> Simpan</button>
                        <a href="{{ route('admin.installers.index') }}" class="btn btn-light">Batal</a>
                    </div>

                    <div class="mt-3 d-none" id="upload-progress">
                        <div class="progress progress-lg">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%">0%</div>
                        </div>
                        <div class="text-muted fs-12 mt-1" id="upload-progress-text">Mengunggah ...</div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">Contoh argumen silent</h5></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 fs-12">
                    <tbody>
                        <tr class="table-light"><td colspan="2">Kalau file <strong>.msi</strong>, isi <code>/qn /norestart</code> (sama untuk semua .msi)</td></tr>
                        <tr><td>Chrome Enterprise</td><td><code>/qn /norestart</code></td></tr>
                        <tr><td>Cortex XDR</td><td><code>/qn /norestart</code></td></tr>
                        <tr><td>Rust Desk</td><td><code>/qn /norestart</code></td></tr>
                        <tr class="table-light"><td colspan="2">Kalau file <strong>.exe</strong>, argumennya beda tiap aplikasi. Jangan isi <code>/qn</code> — .exe tidak mengerti itu.</td></tr>
                        <tr><td>7-Zip</td><td><code>/S</code></td></tr>
                        <tr><td>UltraViewer</td><td><code>/VERYSILENT /SUPPRESSMSGBOXES /NORESTART</code></td></tr>
                        <tr class="table-light"><td colspan="2">Kalau file <strong>.zip</strong></td></tr>
                        <tr><td>Office (ODT: setup.exe + configuration.xml)</td><td>File: <code>setup.exe</code><br><code>/configure configuration.xml</code></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card-footer text-muted fs-12">
                <p class="mb-1">Zoom, Chrome, Cortex, Rust Desk punya versi <strong>.msi</strong> — pakai itu agar gampang.</p>
                <p class="mb-0">Tidak tahu argumen .exe? Jalankan <code>namafile.exe /?</code>, atau cari "nama app silent install". Karakter <code>&amp; | &lt; &gt; ^ % !</code> tidak diizinkan.</p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="installer-error-modal" tabindex="-1" aria-labelledby="installer-error-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-danger" id="installer-error-title"><i class="ri-error-warning-line me-1"></i> Gagal menyimpan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="installer-error-message"></p>
                <ul class="mb-2 ps-3" id="installer-error-list"></ul>
                <p class="text-muted fs-12 mb-0" id="installer-error-hint"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/winscan-installer.js') }}?v={{ filemtime(public_path('js/winscan-installer.js')) }}"></script>
@endpush
