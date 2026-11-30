<?php

use App\Models\ScanSession;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('admin:create {email} {--name=Administrator}', function (string $email) {
    $password = $this->secret('Password (min. 12 karakter)');

    $validator = Validator::make(
        ['email' => $email, 'password' => $password],
        ['email' => ['required', 'email', 'unique:users,email'], 'password' => ['required', Password::min(12)]],
    );

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    User::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);

    $this->info("Admin {$email} dibuat.");

    return 0;
})->purpose('Create an admin account for the /admin panel');

Artisan::command('admin:bootstrap', function () {
    if (User::exists()) {
        return 0;
    }

    $email = config('scanner.initial_admin.email');
    $password = config('scanner.initial_admin.password');
    $generated = blank($password);

    if ($generated) {
        $password = Str::password(16, symbols: false);
    }

    if (Str::length($password) < 12) {
        $this->error('ADMIN_PASSWORD minimal 12 karakter. Admin awal tidak dibuat.');

        return 1;
    }

    User::create(['name' => 'Administrator', 'email' => $email, 'password' => $password]);

    $this->info("Admin awal dibuat: {$email}");

    if ($generated) {
        $this->warn("Password awal: {$password}");
        $this->warn('Simpan password ini sekarang; tidak akan ditampilkan lagi.');
    }

    return 0;
})->purpose('Create the first admin account when no user exists yet');

Schedule::command('model:prune', ['--model' => [ScanSession::class]])->daily();
