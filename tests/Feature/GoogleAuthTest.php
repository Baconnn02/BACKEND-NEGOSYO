<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.google.client_id', 'test-google-client-id');
        config()->set('services.google.client_secret', 'test-google-client-secret');
        config()->set('services.google.redirect', 'https://api.example.com/api/v1/auth/google/callback');
        config()->set('negosyo.frontend_url', 'https://app.example.com');
    }

    private function seedValidState(string $state = 'valid-test-state-token-1234567890', string $intent = 'login'): string
    {
        Cache::put('google_oauth_state:'.hash('sha256', $state), ['intent' => $intent], now()->addMinutes(10));
        return $state;
    }

    private function mockGoogleUser(
        string $id,
        string $email,
        string $name,
        bool $emailVerified = true,
    ): void {
        $socialiteUser = new SocialiteUser();
        $socialiteUser->id = $id;
        $socialiteUser->email = $email;
        $socialiteUser->name = $name;
        $socialiteUser->user = [
            'sub' => $id,
            'email' => $email,
            'email_verified' => $emailVerified,
            'name' => $name,
        ];

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_existing_active_account_can_sign_in_and_exchange_single_use_code(): void
    {
        $existing = User::factory()->create([
            'name' => 'Municipal Officer',
            'email' => 'officer@tagoloan.example.com',
            'role' => UserRole::MunicipalPersonnel,
            'is_active' => true,
        ]);

        $state = $this->seedValidState();
        $this->mockGoogleUser('google-sub-1001', 'officer@tagoloan.example.com', 'Municipal Officer', true);

        $callback = $this->get("/api/v1/auth/google/callback?state={$state}&code=google-auth-code");
        $callback->assertRedirect();

        $location = (string) $callback->headers->get('Location');
        $this->assertStringStartsWith('https://app.example.com/auth/google/callback?code=', $location);
        // Never expose Sanctum token in redirect URL
        $this->assertStringNotContainsString('|', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $exchangeCode = $query['code'] ?? '';
        $this->assertNotEmpty($exchangeCode);

        // Exchange single-use code for Sanctum token
        $exchange = $this->postJson('/api/v1/auth/google/exchange', ['code' => $exchangeCode]);
        $exchange
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'role'], 'settings'])
            ->assertJsonPath('user.id', $existing->id)
            ->assertJsonPath('user.role', UserRole::MunicipalPersonnel->value);

        // Replaying the same code must fail
        $this->postJson('/api/v1/auth/google/exchange', ['code' => $exchangeCode])->assertUnprocessable();

        // No duplicate user created
        $this->assertDatabaseCount('users', 1);
        $this->assertEquals('google-sub-1001', $existing->fresh()->google_id);
    }

    public function test_new_google_user_registers_strictly_as_entrepreneur_and_never_admin_or_municipal(): void
    {
        $state = $this->seedValidState('new-user-state-12345', 'register');
        $this->mockGoogleUser('google-sub-2002', 'new.entrepreneur@example.com', 'Maria Entrepreneur', true);

        $callback = $this->get("/api/v1/auth/google/callback?state={$state}&role=admin");
        $callback->assertRedirect();

        $location = (string) $callback->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $exchange = $this->postJson('/api/v1/auth/google/exchange', ['code' => $query['code']]);
        $exchange
            ->assertOk()
            ->assertJsonPath('user.email', 'new.entrepreneur@example.com')
            ->assertJsonPath('user.role', UserRole::Entrepreneur->value);

        $this->assertDatabaseHas('users', [
            'email' => 'new.entrepreneur@example.com',
            'role' => UserRole::Entrepreneur->value,
            'google_id' => 'google-sub-2002',
        ]);
        $this->assertDatabaseCount('entrepreneur_profiles', 1);
    }

    public function test_unverified_google_email_is_rejected(): void
    {
        $state = $this->seedValidState('unverified-state-123');
        $this->mockGoogleUser('google-sub-3003', 'unverified@example.com', 'Unverified User', false);

        $response = $this->get("/api/v1/auth/google/callback?state={$state}");
        $response->assertRedirect('https://app.example.com/auth/google/callback?error=email_unverified');

        $this->assertDatabaseMissing('users', ['email' => 'unverified@example.com']);
    }

    public function test_disabled_account_cannot_sign_in_with_google(): void
    {
        User::factory()->create([
            'email' => 'disabled@example.com',
            'role' => UserRole::Entrepreneur,
            'is_active' => false,
        ]);

        $state = $this->seedValidState('disabled-state-123');
        $this->mockGoogleUser('google-sub-4004', 'disabled@example.com', 'Disabled User', true);

        $response = $this->get("/api/v1/auth/google/callback?state={$state}");
        $response->assertRedirect('https://app.example.com/auth/google/callback?error=account_disabled');
    }

    public function test_cancelled_google_oauth_is_handled_gracefully(): void
    {
        $response = $this->get('/api/v1/auth/google/callback?error=access_denied');
        $response->assertRedirect('https://app.example.com/auth/google/callback?error=cancelled');
    }

    public function test_invalid_or_missing_oauth_state_is_rejected(): void
    {
        $response = $this->get('/api/v1/auth/google/callback?state=forged-invalid-state');
        $response->assertRedirect('https://app.example.com/auth/google/callback?error=invalid_state');
    }

    public function test_google_id_conflict_prevents_account_takeover(): void
    {
        User::factory()->create([
            'email' => 'conflict@example.com',
            'google_id' => 'original-google-sub',
            'role' => UserRole::Entrepreneur,
            'is_active' => true,
        ]);

        $state = $this->seedValidState('conflict-state-123');
        $this->mockGoogleUser('different-google-sub', 'conflict@example.com', 'Impostor', true);

        $response = $this->get("/api/v1/auth/google/callback?state={$state}");
        $response->assertRedirect('https://app.example.com/auth/google/callback?error=account_conflict');
    }

    public function test_existing_admin_preserves_role_name_and_password_on_google_login(): void
    {
        $admin = User::factory()->create([
            'name' => 'Original Admin Name',
            'email' => 'admin.keep@example.com',
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);
        $originalPasswordHash = $admin->password;

        $state = $this->seedValidState('admin-preserve-state');
        $this->mockGoogleUser('google-admin-sub', 'ADMIN.KEEP@example.com', 'Different Google Display Name', true);

        $callback = $this->get("/api/v1/auth/google/callback?state={$state}");
        $callback->assertRedirect();
        parse_str((string) parse_url((string) $callback->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->postJson('/api/v1/auth/google/exchange', ['code' => $query['code']])
            ->assertOk()
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.role', UserRole::Admin->value)
            ->assertJsonPath('user.name', 'Original Admin Name');

        $fresh = $admin->fresh();
        $this->assertEquals(UserRole::Admin, $fresh->role);
        $this->assertEquals('Original Admin Name', $fresh->name);
        $this->assertEquals($originalPasswordHash, $fresh->password);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_repeat_google_sign_in_does_not_create_duplicate_accounts(): void
    {
        $state1 = $this->seedValidState('repeat-state-1');
        $this->mockGoogleUser('google-repeat-sub', 'repeat.user@example.com', 'Repeat User', true);
        $this->get("/api/v1/auth/google/callback?state={$state1}")->assertRedirect();

        $state2 = $this->seedValidState('repeat-state-2');
        $this->mockGoogleUser('google-repeat-sub', 'REPEAT.USER@example.com', 'Repeat User', true);
        $cb2 = $this->get("/api/v1/auth/google/callback?state={$state2}");
        $cb2->assertRedirect();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('entrepreneur_profiles', 1);
    }
}
