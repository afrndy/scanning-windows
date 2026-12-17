<!doctype html>
<html lang="id">
<head>
    @include('partials.head')
</head>
<body>
<div class="ws-auth">
    <div class="ws-auth-bg"></div>

    @if (request()->routeIs('admin'))
        <a href="{{ route('home') }}" class="btn btn-light btn-sm ws-admin-link">
            <i class="ri-arrow-left-line me-1"></i> Halaman Scan
        </a>
    @else
        <a href="{{ route('admin') }}" class="btn btn-light btn-sm ws-admin-link">
            <i class="ri-shield-user-line me-1"></i> {{ auth()->check() ? 'Dashboard Admin' : 'Login Admin' }}
        </a>
    @endif

    <div class="ws-auth-content">
        <div class="container">
            <div class="text-center mb-4 text-white-50">
                <a href="{{ route('home') }}" class="ws-auth-brand"><i class="ri-windows-fill me-1"></i> {{ config('app.name') }}</a>
                <p class="mt-2 fs-15 fw-medium">@yield('subtitle')</p>
            </div>

            @yield('content')
        </div>
    </div>

    <footer class="py-3 text-center text-muted">
        {{ date('Y') }} &copy; {{ config('app.name') }} &middot; Tim IT Internal
    </footer>
</div>

<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
