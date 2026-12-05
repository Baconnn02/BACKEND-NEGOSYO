<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateAccountRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\EntrepreneurProfile;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly SystemSettingService $settings,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated) {
            // Public registration ALWAYS assigns Entrepreneur role (prevents privilege escalation)
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'password' => Hash::make($validated['password']),
                'role' => UserRole::Entrepreneur,
                'is_active' => true,
                'last_login_at' => now(),
            ]);

            EntrepreneurProfile::create([
                'user_id' => $user->id,
                'barangay' => $validated['barangay'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'skills' => [],
                'interests' => [],
            ]);

            return $user;
        });

        $token = $user->createToken('auth-token')->plainTextToken;
        $user->load('entrepreneurProfile');
        $user->unread_notifications_count = 0;

        $this->activityLog->log(
            action: 'auth.registered',
            description: 'New entrepreneur account registered.',
            actor: $user,
            subject: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Registration successful.',
            'token' => $token,
            'user' => new UserResource($user),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $this->activityLog->log(
                action: 'auth.login_failed',
                description: 'Failed login attempt.',
                metadata: ['email_hash' => substr(hash('sha256', strtolower($validated['email'])), 0, 16)],
                request: $request,
            );

            return response()->json([
                'message' => 'The provided credentials are incorrect.',
            ], 422);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Your account has been deactivated. Please contact an administrator.',
            ], 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('auth-token')->plainTextToken;
        $user->load('entrepreneurProfile');
        $user->unread_notifications_count = $user->appNotifications()->whereNull('read_at')->count();

        $this->activityLog->log(
            action: 'auth.logged_in',
            description: 'User logged in.',
            actor: $user,
            subject: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Login successful.',
            'token' => $token,
            'user' => new UserResource($user),
            'settings' => $this->settings->publicSettings(),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load('entrepreneurProfile');
        $user->unread_notifications_count = $user->appNotifications()->whereNull('read_at')->count();

        return response()->json([
            'user' => new UserResource($user),
            'settings' => $this->settings->publicSettings(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        $this->activityLog->log(
            action: 'auth.logged_out',
            description: 'User logged out.',
            actor: $user,
            subject: $user,
            request: $request,
        );

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function updateAccount(UpdateAccountRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->update([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
        ]);

        $user->load('entrepreneurProfile');
        $user->unread_notifications_count = $user->appNotifications()->whereNull('read_at')->count();

        $this->activityLog->log(
            action: 'auth.account_updated',
            description: 'User updated account details.',
            actor: $user,
            subject: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Account details updated.',
            'user' => new UserResource($user),
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect.',
                'errors' => ['current_password' => ['The current password is incorrect.']],
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        $this->activityLog->log(
            action: 'auth.password_changed',
            description: 'User changed their password.',
            actor: $user,
            subject: $user,
            request: $request,
        );

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::sendResetLink(['email' => strtolower($validated['email'])]);

        $this->activityLog->log(
            action: 'auth.password_reset_requested',
            description: 'Password reset link requested.',
            request: $request,
        );

        // Generic response avoids leaking whether an email address is registered
        return response()->json([
            'message' => 'If an account matches that email address, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset(
            [
                'token' => $validated['token'],
                'email' => strtolower($validated['email']),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user, string $password) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Revoke existing Sanctum tokens after password reset
                $user->tokens()->delete();

                $this->activityLog->log(
                    action: 'auth.password_reset_completed',
                    description: 'User completed password reset.',
                    actor: $user,
                    subject: $user,
                    request: $request,
                );
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Unable to reset password. The reset token may be invalid or expired.',
            ], 422);
        }

        return response()->json([
            'message' => 'Password has been reset successfully. You may now log in.',
        ]);
    }
}
