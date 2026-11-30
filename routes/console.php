<?php

use App\Models\ScanSession;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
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

Schedule::command('model:prune', ['--model' => [ScanSession::class]])->daily();
