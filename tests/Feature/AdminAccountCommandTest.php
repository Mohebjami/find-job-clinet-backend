<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class AdminAccountCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_command_creates_an_administrator_with_a_working_generated_password(): void
    {
        $output = new BufferedOutput;
        $this->assertSame(0, Artisan::call('catalog:create-admin', ['email' => ' ADMIN@MB.LOCAL '], $output));
        preg_match('/Temporary password: (.+)/', $output->fetch(), $matches);
        $user = User::query()->sole();

        $this->assertSame('admin@mb.local', $user->email);
        $this->assertTrue($user->is_admin);
        $this->assertGreaterThanOrEqual(24, strlen(trim($matches[1])));
        $this->assertTrue(Hash::check(trim($matches[1]), $user->password));
    }

    public function test_command_refuses_to_change_an_existing_customer_or_password(): void
    {
        $user = User::factory()->create(['email' => 'admin@mb.local']);
        $originalPassword = $user->password;
        $this->artisan('catalog:create-admin')->assertFailed();
        $this->assertDatabaseCount('users', 1);
        $this->assertFalse($user->fresh()->is_admin);
        $this->assertSame($originalPassword, $user->fresh()->password);
    }

    public function test_command_rejects_invalid_email_without_creating_a_user(): void
    {
        $this->artisan('catalog:create-admin', ['email' => 'invalid'])->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
