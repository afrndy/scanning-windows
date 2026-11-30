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
        <a class="ws-nav-link" href="{{ route('home') }}" target="_blank" rel="noopener">
            <i class="ri-radar-line"></i> Halaman Scan
        </a>
    </nav>
</aside>
<div class="ws-overlay" data-sidebar-toggle></div>

<header class="ws-topbar">
    <button type="button" class="btn btn-sm fs-22 px-2 d-lg-none" data-sidebar-toggle aria-label="Menu">
        <i class="ri-menu-2-line"></i>
    </button>
    <div class="d-none d-lg-block"></div>

    <div class="dropdown">
        <button type="button" class="btn d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="avatar-xs">
                <span class="avatar-title rounded-circle bg-primary-subtle text-primary">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
            </span>
            <span class="text-start d-none d-md-block">
                <span class="d-block fw-medium">{{ auth()->user()->name }}</span>
                <span class="d-block fs-12 text-muted">{{ auth()->user()->username }}</span>
            </span>
        </button>
        <div class="dropdown-menu dropdown-menu-end">
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="dropdown-item"><i class="ri-logout-box-r-line text-muted me-1"></i> Logout</button>
            </form>
        </div>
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
<script src="{{ asset('js/winscan-admin.js') }}"></script>
</body>
</html>
