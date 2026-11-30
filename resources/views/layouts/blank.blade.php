<!doctype html>
<html lang="id" data-layout="vertical" data-topbar="light" data-sidebar="dark" data-sidebar-size="lg" data-preloader="disable">
<head>
    @include('partials.velzon-head')
</head>
<body>
<div class="auth-page-wrapper pt-5">
    <div class="auth-one-bg-position auth-one-bg" id="auth-particles">
        <div class="bg-overlay"></div>
    </div>

    <div class="auth-page-content">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <div class="text-center mt-sm-5 mb-4 text-white-50">
                        <a href="{{ route('home') }}" class="d-inline-block fs-22 fw-semibold text-white">
                            <i class="ri-windows-fill me-1"></i> {{ config('app.name') }}
                        </a>
                        <p class="mt-2 fs-15 fw-medium">@yield('subtitle')</p>
                    </div>
                </div>
            </div>

            @yield('content')
        </div>
    </div>

    <footer class="footer">
        <div class="container">
            <div class="text-center">
                <p class="mb-0 text-muted">{{ date('Y') }} &copy; {{ config('app.name') }} &middot; Tim IT Internal</p>
            </div>
        </div>
    </footer>
</div>

<script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
