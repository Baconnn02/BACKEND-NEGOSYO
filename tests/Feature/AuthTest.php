<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_entrepreneur_can_register_and_cannot_escalate_role(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'barangay' => 'Poblacion',
            'role' => 'admin', // Must be ignored
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role', 'profile']])
            ->assertJsonPath('user.role', UserRole::Entrepreneur->value)
            ->assertJsonPath('user.profile.barangay', 'Poblacion');

        $this->assertDatabaseHas('users', [
            'email' => 'ana@example.com',
            'role' => UserRole::Entrepreneur->value,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'auth.registered',
        ]);
    }

    public function test_user_can_login_fetch_profile_and_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'juan@example.com',
            'password' => Hash::make('Password123'),
            'role' => UserRole::Entrepreneur,
            'is_active' => true,
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'juan@example.com',
            'password' => 'Password123',
        ]);

        $login->assertOk()->assertJsonStructure(['token', 'user', 'settings']);
        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', $user->email);

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'disabled@example.com',
            'password' => Hash::make('Password123'),
            'role' => UserRole::Entrepreneur,
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'disabled@example.com',
            'password' => 'Password123',
        ])->assertForbidden();
    }

    public function test_password_reset_flow_updates_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@example.com',
            'password' => Hash::make('OldPass123'),
            'role' => UserRole::Entrepreneur,
            'is_active' => true,
        ]);

        $user->createToken('existing-session');
        $token = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPass123!', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unauthenticated_access_returns_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_forgot_password_dispatches_reset_notification_with_configured_frontend_url(): void
    {
        Notification::fake();
        config()->set('negosyo.frontend_url', 'https://app.negosyoconnect.ph');

        $user = User::factory()->create([
            'email' => 'mailer@example.com',
            'role' => UserRole::Entrepreneur,
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'mailer@example.com',
        ])->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);
            return str_starts_with((string) $mail->actionUrl, 'https://app.negosyoconnect.ph/reset-password?token=');
        });
    }
}
