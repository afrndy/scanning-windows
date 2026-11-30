@extends('layouts.blank')

@section('title', 'Login Admin')
@section('subtitle', 'Panel Admin Windows Health Scanner')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6 col-xl-5">
        <div class="card mt-2">
            <div class="card-body p-4">
                <div class="text-center mt-2">
                    <h5 class="text-primary">Login Admin</h5>
                    <p class="text-muted">Masuk untuk melihat hasil scan semua PC.</p>
                </div>
                <div class="p-2 mt-4">
                    <form method="POST" action="{{ route('admin.login') }}">
                        @csrf
                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <input type="text" class="form-control @error('username') is-invalid @enderror" id="username" name="username"
                                   value="{{ old('username') }}" required autofocus autocomplete="username" autocapitalize="none">
                            @error('username')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="password">Password</label>
                            <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password"
                                   required autocomplete="current-password">
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="remember" name="remember">
                            <label class="form-check-label" for="remember">Ingat saya</label>
                        </div>

                        <div class="mt-4">
                            <button class="btn btn-success w-100" type="submit">Login</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
