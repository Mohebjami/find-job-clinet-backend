<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:admin {email : Email of an existing user} {--revoke : Remove catalog administrator access}')]
#[Description('Grant or revoke catalog administrator access for an existing account')]
class SetCatalogAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($this->argument('email')))])->first();

        if ($user === null) {
            $this->error('No account exists with this email address.');

            return self::FAILURE;
        }

        $user->is_admin = ! $this->option('revoke');
        $user->save();
        $this->info($user->is_admin ? 'Catalog administrator access granted.' : 'Catalog administrator access revoked.');

        return self::SUCCESS;
    }
}
