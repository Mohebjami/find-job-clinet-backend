<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('catalog:create-admin {email=admin@mb.local : Administrator email} {--name=MB Administrator : Display name}')]
#[Description('Create an administrator account with a generated password without changing existing accounts')]
class CreateAdminAccount extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $name = trim($this->option('name'));
        $validator = Validator::make(['email' => $email, 'name' => $name], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->error('An account with this email already exists. No account was changed.');

            return self::FAILURE;
        }

        $password = Str::password(24);
        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->is_admin = true;
        $user->save();
        $this->info('Administrator account created.');
        $this->line('Email: '.$email);
        $this->line('Temporary password: '.$password);

        return self::SUCCESS;
    }
}
