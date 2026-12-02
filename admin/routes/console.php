<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

Artisan::command('revampfy:admin {email} {--name=Revampfy Admin}', function () {
    $data = ['email' => $this->argument('email'), 'username' => 'superadmin', 'name' => $this->option('name'), 'password' => $this->secret('Admin password (10–72 bytes)')];
    $validator = Validator::make($data, [
        'email' => 'required|email|max:255|unique:users,email',
        'username' => 'unique:users,username',
        'name' => 'required|string|max:255',
        'password' => ['required', 'string', 'min:10', 'regex:/\A[^\x00]{1,72}\z/'],
    ]);

    if ($validator->fails()) {
        $this->error($validator->errors()->first());
        return 1;
    }

    User::create(['name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'], 'role' => 'super_admin', 'password' => Hash::make($data['password'])]);
    $this->info('Admin account created.');
    return 0;
})->purpose('Create an administrator for Revampfy Attendance');

