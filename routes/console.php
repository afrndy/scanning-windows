<?php

use App\Models\ScanSession;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('admin:create {username} {--name=Administrator}', function (string $username) {
    $password = $this->secret('Password (min. 12 karakter)');

    $validator = Validator::make(
        ['username' => $username, 'password' => $password],
        ['username' => ['required', 'alpha_dash:ascii', 'max:50', 'unique:users,username'], 'password' => ['required', Password::min(12)]],
    );

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    User::create(['name' => $this->option('name'), 'username' => $username, 'password' => $password]);

    $this->info("Admin {$username} dibuat.");

    return 0;
})->purpose('Create an admin account for the /admin panel');

Artisan::command('admin:password {username}', function (string $username) {
    $user = User::firstWhere('username', $username);

    if ($user === null) {
        $this->error("Username {$username} tidak ditemukan.");

        return 1;
    }

    $password = $this->secret('Password baru (min. 12 karakter)');

    $validator = Validator::make(['password' => $password], ['password' => ['required', Password::min(12)]]);

    if ($validator->fails()) {
        $this->error($validator->errors()->first('password'));

        return 1;
    }

    $user->update(['password' => $password]);

    $this->info("Password {$username} diganti.");

    return 0;
})->purpose('Reset the password of an admin account');

Artisan::command('admin:bootstrap', function () {
    if (User::exists()) {
        return 0;
    }

    $username = config('scanner.initial_admin.username');
    $password = config('scanner.initial_admin.password');
    $generated = blank($password);

    if ($generated) {
        $password = Str::password(16, symbols: false);
    }

    if (Str::length($password) < 12) {
        $this->error('ADMIN_PASSWORD minimal 12 karakter. Admin awal tidak dibuat.');

        return 1;
    }

    User::create(['name' => 'Administrator', 'username' => $username, 'password' => $password]);

    $this->info("Admin awal dibuat, username: {$username}");

    if ($generated) {
        $this->warn("Password awal: {$password}");
        $this->warn('Simpan password ini sekarang; tidak akan ditampilkan lagi.');
    }

    return 0;
})->purpose('Create the first admin account when no user exists yet');

Schedule::command('model:prune', ['--model' => [ScanSession::class]])->daily();
