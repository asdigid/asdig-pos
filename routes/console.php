<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('pos:create-admin', function (): int {
    $validator = Validator::make([
        'name' => $this->ask('Name'),
        'email' => $this->ask('Email'),
        'password' => $this->secret('Password'),
        'password_confirmation' => $this->secret('Confirm password'),
    ], [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:254', 'unique:users,email'],
        'password' => ['required', 'confirmed', 'max:72', Password::min(12)],
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    $user = new User($validator->safe()->only(['name', 'email', 'password']));
    $user->is_admin = true;
    $user->is_manager = false;
    $user->is_supervisor = false;
    $user->save();

    $this->info('Administrator created.');

    return 0;
})->purpose('Create an ASDIG POS administrator');
