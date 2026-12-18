<!doctype html>
<html lang="id">
<head>
    @include('partials.head')
</head>
<body>
<aside class="ws-sidebar">
    <a href="{{ route('admin') }}" class="ws-brand"><i class="ri-windows-fill"></i> WinScan</a>
    <div class="ws-menu-title">Menu</div>
    <nav>
        <a class="ws-nav-link @if (request()->routeIs('admin', 'admin.computers.*')) active @endif" href="{{ route('admin') }}">
            <i class="ri-dashboard-2-line"></i> Dashboard PC
        </a>
        <a class="ws-nav-link @if (request()->routeIs('admin.installers.*')) active @endif" href="{{ route('admin.installers.index') }}">
            <i class="ri-install-line"></i> Instalasi Aplikasi
        </a>
        <a class="ws-nav-link" href="{{ route('home') }}" target="_blank" rel="noopener">
            <i class="ri-radar-line"></i> Halaman Scan
        </a>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="ws-nav-link border-0 bg-transparent w-100 text-start">
                <i class="ri-logout-box-r-line"></i> Logout
            </button>
        </form>
    </nav>
</aside>
<div class="ws-overlay" data-sidebar-toggle></div>

<header class="ws-topbar">
    <button type="button" class="btn btn-sm fs-22 px-2 d-lg-none" data-sidebar-toggle aria-label="Menu">
        <i class="ri-menu-2-line"></i>
    </button>
    <div class="d-none d-lg-block"></div>

    <div class="d-flex align-items-center gap-3">
        <div class="d-flex align-items-center gap-2">
            <span class="avatar-xs">
                <span class="avatar-title rounded-circle bg-primary-subtle text-primary">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
            </span>
            <span class="d-none d-md-block">
                <span class="d-block fw-medium">{{ auth()->user()->name }}</span>
                <span class="d-block fs-12 text-muted">{{ auth()->user()->username }}</span>
            </span>
        </div>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="btn btn-soft-danger btn-sm"><i class="ri-logout-box-r-line me-1"></i> Logout</button>
        </form>
    </div>
</header>

<main class="ws-main">
    <div class="container-fluid">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
            <h4 class="mb-sm-0">@yield('title')</h4>
            <ol class="breadcrumb m-0">
                <li class="breadcrumb-item"><a href="{{ route('admin') }}">Dashboard</a></li>
                @yield('breadcrumb')
            </ol>
        </div>

        @yield('content')
    </div>

    <footer class="ws-footer container-fluid d-flex justify-content-between">
        <span>{{ date('Y') }} &copy; {{ config('app.name') }}</span>
        <span class="d-none d-sm-inline">Tim IT Internal</span>
    </footer>
</main>

<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('vendor/apexcharts/apexcharts.min.js') }}"></script>
<script src="{{ asset('js/winscan-admin.js') }}?v={{ filemtime(public_path('js/winscan-admin.js')) }}"></script>
@stack('scripts')
</body>
</html>
