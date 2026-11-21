<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RegistrationApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['jwt.secret' => 'test-jwt-secret-at-least-32-bytes-long']);
    }

    public function test_registration_creates_an_account_and_returns_201_with_working_jwt_and_refresh_tokens(): void
    {
        Event::fake([Registered::class]);

        $response = $this->postJson('/api/v1/auth/register', $this->payload([
            'name' => ' New User ',
            'email' => ' NEW@EXAMPLE.COM ',
            'email_verified_at' => '2026-01-01 00:00:00',
            'id' => 999,
            'remember_token' => 'attacker-controlled',
        ]))->assertCreated()->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.name', 'New User')
            ->assertJsonPath('user.email', 'new@example.com')
            ->assertJsonPath('user.email_verified_at', null)
            ->assertJsonPath('expires_in', 900)
            ->assertJsonPath('refresh_expires_in', 604800)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.password_confirmation')
            ->assertJsonMissingPath('user.remember_token')
            ->assertHeader('Cache-Control', 'no-store, private');

        $response->assertPlainCookie('refresh_token', $response->json('refresh_token'));
        $user = User::query()->sole();
        $this->assertSame($user->id, $response->json('user.id'));
        $this->assertNotSame(999, $user->id);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->remember_token);
        $this->assertNotSame('new-password', $user->password);
        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertDatabaseHas('refresh_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $response->json('refresh_token')),
        ]);
        Event::assertDispatched(Registered::class, fn (Registered $event): bool => $event->user->is($user));

        Auth::forgetGuards();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$response->json('access_token')])
            ->assertOk()->assertJsonPath('data.id', $user->id);
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $response->json('refresh_token')])
            ->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_new_account_can_log_in_with_its_registered_password(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'new@example.com',
            'password' => 'new-password',
        ])->assertOk()->assertJsonPath('user.email', 'new@example.com');
    }

    #[TestWith(['new@example.com'])]
    #[TestWith(['NEW@EXAMPLE.COM'])]
    public function test_existing_email_is_rejected_with_422_regardless_of_case(string $existingEmail): void
    {
        $user = User::factory()->create(['email' => $existingEmail]);
        Event::fake([Registered::class]);

        $this->postJson('/api/v1/auth/register', $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('email')
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($existingEmail, $user->fresh()->email);
        $this->assertDatabaseCount('refresh_tokens', 0);
        Event::assertNotDispatched(Registered::class);
    }

    public function test_missing_required_fields_return_422_json_without_an_accept_header(): void
    {
        $this->post('/api/v1/auth/register')->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'password_confirmation'])
            ->assertJsonPath('errors.name.0', 'The name field is required.')
            ->assertJsonPath('errors.email.0', 'The email field is required.')
            ->assertJsonPath('errors.password.0', 'The password field is required.')
            ->assertJsonPath('errors.password_confirmation.0', 'The password confirmation field is required.');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_fields_return_422_without_creating_an_account(string $field, mixed $value, string $message): void
    {
        $payload = $this->payload([$field => $value]);

        $this->postJson('/api/v1/auth/register', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors($field)->assertJsonPath('errors.'.$field.'.0', $message);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public static function invalidFields(): array
    {
        return [
            'non-string name' => ['name', ['invalid'], 'The name field must be a string.'],
            'long name' => ['name', str_repeat('a', 256), 'The name field must not be greater than 255 characters.'],
            'non-string email' => ['email', ['invalid'], 'The email field must be a string.'],
            'invalid email' => ['email', 'invalid', 'The email field must be a valid email address.'],
            'non-string password' => ['password', ['invalid'], 'The password field must be a string.'],
            'short password' => ['password', 'short', 'The password field must be at least 8 characters.'],
            'non-string confirmation' => ['password_confirmation', ['invalid'], 'The password confirmation field must be a string.'],
        ];
    }

    public function test_mismatched_password_confirmation_returns_422(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload([
            'password_confirmation' => 'different-password',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', 'The password field confirmation does not match.');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    #[DataProvider('unsafePasswords')]
    public function test_passwords_exceeding_bcrypt_limits_return_422(string $password): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload([
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertUnprocessable()->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', 'The password must be at most 72 bytes and must not contain null characters.');

        $this->assertDatabaseCount('users', 0);
    }

    public static function unsafePasswords(): array
    {
        return [
            'long ASCII password' => [str_repeat('a', 73)],
            'long Unicode password' => [str_repeat('é', 37)],
            'null byte' => ["password\0value"],
        ];
    }

    public function test_password_of_exactly_72_bytes_is_accepted(): void
    {
        $password = str_repeat('é', 36);

        $this->postJson('/api/v1/auth/register', $this->payload([
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertCreated();

        $this->assertTrue(Hash::check($password, User::query()->sole()->password));
    }

    public function test_registration_limit_returns_429_without_creating_a_user(): void
    {
        config(['jwt.register_max_attempts' => 1]);

        $this->postJson('/api/v1/auth/register')->assertUnprocessable();
        $this->postJson('/api/v1/auth/register', $this->payload())
            ->assertTooManyRequests()->assertHeader('Retry-After');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_registration_limit_is_separate_for_each_ip(): void
    {
        config(['jwt.register_max_attempts' => 1]);

        $this->postJson('/api/v1/auth/register')->assertUnprocessable();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();
    }

    public function test_failed_token_issuance_rolls_back_account_creation(): void
    {
        Event::fake([Registered::class]);
        config(['jwt.secret' => 'too-short']);

        $this->postJson('/api/v1/auth/register', $this->payload())->assertServerError();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('refresh_tokens', 0);
        Event::assertNotDispatched(Registered::class);
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ], $overrides);
    }
}
