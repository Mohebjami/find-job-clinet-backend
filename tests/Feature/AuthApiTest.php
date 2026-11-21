<?php

namespace Tests\Feature;

use App\Models\RefreshToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const SECRET = 'test-jwt-secret-at-least-32-bytes-long';

    protected function setUp(): void
    {
        parent::setUp();

        config(['jwt.secret' => self::SECRET, 'jwt.cookie_secure' => true]);
    }

    protected function tearDown(): void
    {
        JWT::$timestamp = null;

        parent::tearDown();
    }

    public function test_login_returns_a_signed_jwt_refresh_token_and_secure_cookie(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['email' => 'person@example.com']);

        $response = $this->api('POST', 'login', [
            'email' => ' PERSON@EXAMPLE.COM ',
            'password' => 'password',
            'user_id' => 999,
        ])->assertOk()->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 900)
            ->assertJsonPath('refresh_expires_in', 604800)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token')
            ->assertHeader('Cache-Control', 'no-store, private');

        $claims = JWT::decode($response->json('access_token'), new Key(self::SECRET, 'HS256'));
        $this->assertSame((string) $user->id, $claims->sub);
        $this->assertSame(config('jwt.issuer'), $claims->iss);
        $this->assertSame('access', $claims->type);
        $this->assertDatabaseHas('refresh_tokens', [
            'id' => $claims->sid,
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $response->json('refresh_token')),
        ]);
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $response->json('refresh_token')]);

        $cookie = $response->getCookie('refresh_token', decrypt: false);
        $this->assertSame($response->json('refresh_token'), $cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/api/v1/auth', $cookie->getPath());
    }

    public function test_valid_bearer_token_returns_only_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $tokens = $this->loginUser($user);

        $this->api('GET', 'me', token: $tokens['access_token'])->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at->toISOString(),
            ]])->assertHeader('Cache-Control', 'no-store, private');
    }

    #[TestWith([null])]
    #[TestWith(['invalid-token'])]
    #[TestWith(['e30.bm90LWpzb24.c2lnbmF0dXJl'])]
    #[TestWith(['eyJhbGciOiJub25lIn0.eyJzdWIiOiIxIn0.'])]
    #[TestWith(['eyJhbGciOlsiSFMyNTYiXX0.eyJzdWIiOiIxIn0.c2lnbmF0dXJl'])]
    public function test_protected_endpoint_returns_401_for_missing_or_malformed_tokens(?string $token): void
    {
        $this->api('GET', 'me', token: $token)->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_tampered_signature_returns_401(): void
    {
        $tokens = $this->loginUser(User::factory()->create());
        $parts = explode('.', $tokens['access_token']);
        $parts[2] = str_repeat('a', 43);

        $this->api('GET', 'me', token: implode('.', $parts))->assertUnauthorized();
    }

    #[TestWith(['iss', 'https://untrusted.example'])]
    #[TestWith(['aud', 'https://untrusted.example'])]
    #[TestWith(['type', 'refresh'])]
    #[TestWith(['sub', '999'])]
    #[TestWith(['exp', null])]
    public function test_incorrect_or_missing_claims_return_401(string $claim, mixed $value): void
    {
        $tokens = $this->loginUser(User::factory()->create());
        $payload = (array) JWT::decode($tokens['access_token'], new Key(self::SECRET, 'HS256'));
        $payload[$claim] = $value;
        $invalidToken = JWT::encode($payload, self::SECRET, 'HS256');

        $this->api('GET', 'me', token: $invalidToken)->assertUnauthorized();
    }

    public function test_expired_access_token_returns_401_but_refresh_still_works(): void
    {
        $this->freezeTime();
        $tokens = $this->loginUser(User::factory()->create());
        $this->travel(15)->minutes();

        $this->api('GET', 'me', token: $tokens['access_token'])->assertUnauthorized();
        $newTokens = $this->api('POST', 'refresh', ['refresh_token' => $tokens['refresh_token']])
            ->assertOk()->json();

        $this->api('GET', 'me', token: $newTokens['access_token'])->assertOk();
    }

    public function test_refresh_rotates_tokens_and_rejects_reuse_with_401(): void
    {
        $user = User::factory()->create();
        $tokens = $this->loginUser($user);

        $response = $this->api('POST', 'refresh', ['refresh_token' => $tokens['refresh_token']])
            ->assertOk()->assertJsonPath('user.id', $user->id);

        $this->assertNotSame($tokens['access_token'], $response->json('access_token'));
        $this->assertNotSame($tokens['refresh_token'], $response->json('refresh_token'));
        $this->assertDatabaseCount('refresh_tokens', 1);
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => hash('sha256', $tokens['refresh_token'])]);
        $this->assertDatabaseHas('refresh_tokens', ['token_hash' => hash('sha256', $response->json('refresh_token'))]);
        $this->api('POST', 'refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
    }

    public function test_refresh_automatically_reads_the_http_only_cookie(): void
    {
        $tokens = $this->loginUser(User::factory()->create());

        $this->withCredentials()->withUnencryptedCookie('refresh_token', $tokens['refresh_token']);
        $this->api('POST', 'refresh')->assertOk()->assertCookie('refresh_token');
    }

    public function test_explicit_invalid_refresh_token_does_not_fall_back_to_cookie(): void
    {
        $tokens = $this->loginUser(User::factory()->create());
        $this->withCredentials()->withUnencryptedCookie('refresh_token', $tokens['refresh_token']);

        $this->api('POST', 'refresh', ['refresh_token' => str_repeat('a', 64)])->assertUnauthorized();
        $this->assertDatabaseHas('refresh_tokens', ['token_hash' => hash('sha256', $tokens['refresh_token'])]);
    }

    public function test_expired_refresh_token_returns_401_and_does_not_extend_the_session(): void
    {
        $this->freezeTime();
        $tokens = $this->loginUser(User::factory()->create());
        $this->travel(7)->days();

        $this->api('POST', 'refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
        $this->assertDatabaseCount('refresh_tokens', 1);
    }

    public function test_refresh_preserves_absolute_expiry_and_caps_access_token_lifetime(): void
    {
        $this->freezeTime();
        $tokens = $this->loginUser(User::factory()->create());
        $this->travel(10079)->minutes();

        $this->api('POST', 'refresh', ['refresh_token' => $tokens['refresh_token']])
            ->assertOk()->assertJsonPath('expires_in', 60)->assertJsonPath('refresh_expires_in', 60);
    }

    public function test_logout_revokes_access_and_refresh_tokens_and_clears_cookie(): void
    {
        $tokens = $this->loginUser(User::factory()->create());

        $this->api('POST', 'logout', token: $tokens['access_token'])->assertOk()
            ->assertJsonPath('message', 'Successfully logged out.')->assertCookieExpired('refresh_token');

        $this->assertNotNull(RefreshToken::query()->sole()->revoked_at);
        $this->api('GET', 'me', token: $tokens['access_token'])->assertUnauthorized();
        $this->api('POST', 'refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
    }

    public function test_logout_leaves_other_login_sessions_active(): void
    {
        $user = User::factory()->create();
        $firstSession = $this->loginUser($user);
        $secondSession = $this->loginUser($user);

        $this->api('POST', 'logout', token: $firstSession['access_token'])->assertOk();
        $this->api('GET', 'me', token: $secondSession['access_token'])->assertOk();
    }

    public function test_deleted_user_cannot_use_existing_tokens(): void
    {
        $user = User::factory()->create();
        $tokens = $this->loginUser($user);
        $user->delete();

        $this->api('GET', 'me', token: $tokens['access_token'])->assertUnauthorized();
        $this->api('POST', 'refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
    }

    public function test_wrong_password_and_unknown_email_return_the_same_401_message(): void
    {
        Sleep::fake();
        $user = User::factory()->create();

        $known = $this->api('POST', 'login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnauthorized()->assertExactJson(['message' => 'Invalid email or password.']);
        $unknown = $this->api('POST', 'login', ['email' => 'missing@example.com', 'password' => 'wrong'])
            ->assertUnauthorized();

        $this->assertSame($known->json(), $unknown->json());
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_five_failed_attempts_block_login_with_429_until_lockout_expires(): void
    {
        Sleep::fake();
        $this->freezeTime();
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->api('POST', 'login', ['email' => $user->email, 'password' => 'wrong'])->assertUnauthorized();
        }

        $this->api('POST', 'login', ['email' => strtoupper($user->email), 'password' => 'password'])
            ->assertTooManyRequests()->assertHeader('Retry-After', '60')->assertJsonPath('retry_after', 60);
        $this->assertDatabaseCount('refresh_tokens', 0);

        $this->travel(61)->seconds();
        $this->api('POST', 'login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    }

    public function test_successful_login_resets_failed_attempt_counter(): void
    {
        Sleep::fake();
        config(['jwt.login_max_attempts' => 2]);
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'wrong'];

        $this->api('POST', 'login', $credentials)->assertUnauthorized();
        $this->loginUser($user);
        $this->api('POST', 'login', $credentials)->assertUnauthorized();
        $this->api('POST', 'login', $credentials)->assertUnauthorized();
        $this->api('POST', 'login', $credentials)->assertTooManyRequests();
    }

    public function test_failed_attempt_limit_is_specific_to_email_and_ip(): void
    {
        Sleep::fake();
        config(['jwt.login_max_attempts' => 1]);
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->api('POST', 'login', ['email' => $firstUser->email, 'password' => 'wrong'])->assertUnauthorized();
        $this->api('POST', 'login', ['email' => $secondUser->email, 'password' => 'password'])->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->api('POST', 'login', ['email' => $firstUser->email, 'password' => 'password'])->assertOk();
    }

    public function test_ip_login_limit_prevents_bypassing_lockout_with_different_emails(): void
    {
        Sleep::fake();
        config(['jwt.login_ip_max_attempts' => 2]);

        foreach (['first@example.com', 'second@example.com'] as $email) {
            $this->api('POST', 'login', ['email' => $email, 'password' => 'wrong'])->assertUnauthorized();
        }

        $this->api('POST', 'login', ['email' => 'third@example.com', 'password' => 'wrong'])
            ->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_refresh_requests_are_rate_limited_with_429(): void
    {
        config(['jwt.refresh_max_attempts' => 1]);
        $token = str_repeat('a', 64);

        $this->api('POST', 'refresh', ['refresh_token' => $token])->assertUnauthorized();
        $this->api('POST', 'refresh', ['refresh_token' => $token])->assertTooManyRequests();
    }

    public function test_missing_credentials_return_422_json_without_accept_header(): void
    {
        $this->post('/api/v1/auth/login')->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password'])
            ->assertJsonPath('errors.email.0', 'The email field is required.')
            ->assertJsonPath('errors.password.0', 'The password field is required.');
    }

    #[TestWith(['email', 'invalid', 'The email field must be a valid email address.'])]
    #[TestWith(['password', ['invalid'], 'The password field must be a string.'])]
    public function test_invalid_credentials_return_422(string $field, mixed $value, string $message): void
    {
        $credentials = ['email' => 'person@example.com', 'password' => 'password', $field => $value];

        $this->api('POST', 'login', $credentials)->assertUnprocessable()
            ->assertJsonValidationErrors($field)->assertJsonPath('errors.'.$field.'.0', $message);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    #[TestWith([[]])]
    #[TestWith([['refresh_token' => 'invalid']])]
    #[TestWith([['refresh_token' => ['invalid']]])]
    public function test_missing_or_malformed_refresh_token_returns_422(array $payload): void
    {
        $this->api('POST', 'refresh', $payload)->assertUnprocessable()->assertJsonValidationErrors('refresh_token');
    }

    public function test_app_key_can_sign_tokens_when_no_dedicated_jwt_secret_is_set(): void
    {
        config(['jwt.secret' => null]);
        $tokens = $this->loginUser(User::factory()->create());

        $this->api('GET', 'me', token: $tokens['access_token'])->assertOk();
    }

    public function test_refresh_cookie_alone_does_not_authenticate_protected_endpoints(): void
    {
        $tokens = $this->loginUser(User::factory()->create());
        $this->withCredentials()->withUnencryptedCookie('refresh_token', $tokens['refresh_token']);

        $this->api('GET', 'me')->assertUnauthorized();
        $this->api('POST', 'logout')->assertUnauthorized();
        $this->api('GET', 'me', token: $tokens['refresh_token'])->assertUnauthorized();
    }

    public function test_a_token_with_a_different_users_session_id_returns_401(): void
    {
        $first = $this->loginUser(User::factory()->create());
        $second = $this->loginUser(User::factory()->create());
        $claims = (array) JWT::decode($first['access_token'], new Key(self::SECRET, 'HS256'));
        $otherClaims = JWT::decode($second['access_token'], new Key(self::SECRET, 'HS256'));
        $claims['sid'] = $otherClaims->sid;

        $this->api('GET', 'me', token: JWT::encode($claims, self::SECRET, 'HS256'))->assertUnauthorized();
    }

    /** @return array<string, mixed> */
    private function loginUser(User $user): array
    {
        return $this->api('POST', 'login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->json();
    }

    /** @param array<string, mixed> $data */
    private function api(string $method, string $endpoint, array $data = [], ?string $token = null): TestResponse
    {
        Auth::forgetGuards();
        JWT::$timestamp = now()->timestamp;

        return $this->json($method, '/api/v1/auth/'.$endpoint, $data,
            $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }
}
