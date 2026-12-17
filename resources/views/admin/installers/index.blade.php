@extends('layouts.admin')

@section('title', 'Instalasi Aplikasi')

@section('breadcrumb')
    <li class="breadcrumb-item active">Instalasi Aplikasi</li>
@endsection

@section('content')
@if (session('status'))
    <div class="alert alert-success" role="alert">{{ session('status') }}</div>
@endif

<div class="card">
    <div class="card-header align-items-center d-flex flex-wrap gap-2">
        <h4 class="card-title mb-0 flex-grow-1">Daftar Installer</h4>
        @if ($installers->isNotEmpty())
            <a href="{{ route('installers.bundle', ['apps' => $installers->pluck('slug')->all()]) }}" class="btn btn-soft-success btn-sm">
                <i class="ri-download-2-line me-1"></i> Install Semua ({{ $installers->count() }})
            </a>
        @endif
        <a href="{{ route('admin.installers.create') }}" class="btn btn-primary btn-sm">
            <i class="ri-add-line me-1"></i> Tambah Installer
        </a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-nowrap align-middle mb-0">
                <thead class="table-light text-muted">
                    <tr>
                        <th scope="col">Aplikasi</th>
                        <th scope="col">File</th>
                        <th scope="col">Perintah silent</th>
                        <th scope="col">Halaman user</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($installers as $installer)
                        <tr>
                            <td>
                                <span class="fw-medium">{{ $installer->name }}</span>
                                @if ($installer->version)
                                    <span class="text-muted">{{ $installer->version }}</span>
                                @endif
                                @if ($installer->description)
                                    <div class="text-muted fs-12 text-wrap">{{ $installer->description }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-secondary-subtle text-secondary">{{ $installer->type->label() }}</span>
                                {{ $installer->file_name }}
                                <div class="text-muted fs-12">{{ $installer->humanFileSize() }} &middot; diunggah {{ $installer->updated_at->format('d M Y') }}</div>
                            </td>
                            <td class="text-wrap">
                                <code>{{ $installer->entry_file ? $installer->entry_file.' ' : '' }}{{ $installer->effectiveArguments() ?: '(tanpa argumen)' }}</code>
                            </td>
                            <td>
                                @if ($installer->is_public)
                                    <span class="badge bg-success-subtle text-success">Tampil</span>
                                @else
                                    <span class="badge bg-light text-muted">Admin saja</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('installers.launcher', $installer) }}" class="btn btn-soft-success btn-sm" title="Unduh launcher">
                                    <i class="ri-download-2-line"></i> Install
                                </a>
                                <a href="{{ route('admin.installers.edit', $installer) }}" class="btn btn-soft-primary btn-sm" title="Ubah">
                                    <i class="ri-pencil-line"></i>
                                </a>
                                <form method="POST" action="{{ route('admin.installers.destroy', $installer) }}" class="d-inline"
                                      onsubmit="return confirm('Hapus installer {{ $installer->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-soft-danger btn-sm" title="Hapus"><i class="ri-delete-bin-line"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Belum ada installer. Klik <strong>Tambah Installer</strong>.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body text-muted fs-13">
        <p class="mb-2"><strong>Cara kerja:</strong> tombol Install mengunduh file <code>Install-nama.cmd</code>. Saat dijalankan, file itu meminta hak administrator, mengunduh installer dari server, mengecek SHA-256, lalu menjalankan instalasi tanpa jendela (silent).</p>
        <p class="mb-0">Link unduhan di dalam launcher berlaku {{ config('scanner.installers.link_ttl_hours') }} jam. Installer yang tidak ditandai <em>Tampil</em> hanya bisa diunduh admin yang login.</p>
    </div>
</div>
@endsection
