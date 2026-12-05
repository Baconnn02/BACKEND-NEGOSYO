<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\EntrepreneurProfile;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\SystemSettingService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    private const STATE_TTL_MINUTES = 10;

    private const CODE_TTL_SECONDS = 90;

    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly SystemSettingService $settings,
    ) {}

    /**
     * Step 1: Generate a single-use OAuth state token and redirect to Google OAuth 2.0.
     */
    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->isGoogleConfigured()) {
            return $this->redirectToFrontend(['error' => 'not_configured']);
        }

        $intent = $request->query('intent') === 'register' ? 'register' : 'login';
        $state = Str::random(64);

        Cache::put(
            $this->stateCacheKey($state),
            ['intent' => $intent, 'created_at' => now()->toIso8601String()],
            now()->addMinutes(self::STATE_TTL_MINUTES),
        );

        return Socialite::driver('google')
            ->stateless()
            ->with([
                'state' => $state,
                'prompt' => 'select_account',
            ])
            ->redirect();
    }

    /**
     * Step 2: Handle Google OAuth callback, validate state & verified email,
     * enforce account status & role rules, and redirect to frontend with a
     * short-lived single-use authorization code (never a Sanctum token).
     */
    public function callback(Request $request): RedirectResponse
    {
        if (! $this->isGoogleConfigured()) {
            return $this->redirectToFrontend(['error' => 'not_configured']);
        }

        // Handle user-cancelled or Google-returned OAuth error
        if ($request->filled('error')) {
            $oauthError = (string) $request->query('error');
            $this->activityLog->log(
                action: 'auth.google_cancelled',
                description: 'Google sign-in was cancelled or denied.',
                metadata: ['oauth_error' => mb_substr($oauthError, 0, 64)],
                request: $request,
            );

            return $this->redirectToFrontend([
                'error' => $oauthError === 'access_denied' ? 'cancelled' : 'oauth_failed',
            ]);
        }

        // Validate single-use OAuth state (CSRF protection)
        $state = (string) $request->query('state', '');
        $statePayload = $state !== '' ? Cache::pull($this->stateCacheKey($state)) : null;

        if (! is_array($statePayload)) {
            $this->activityLog->log(
                action: 'auth.google_invalid_state',
                description: 'Rejected Google OAuth callback with missing, expired, or invalid state.',
                request: $request,
            );

            return $this->redirectToFrontend(['error' => 'invalid_state']);
        }

        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Throwable $e) {
            Log::warning('Google OAuth callback exchange failed', [
                'exception' => class_basename($e),
            ]);

            $this->activityLog->log(
                action: 'auth.google_failed',
                description: 'Google OAuth identity exchange failed.',
                request: $request,
            );

            return $this->redirectToFrontend(['error' => 'oauth_failed']);
        }

        // Validate Google identity & verified email claim
        $googleId = trim((string) $googleUser->getId());
        $email = strtolower(trim((string) $googleUser->getEmail()));
        $rawUser = is_array($googleUser->user ?? null) ? $googleUser->user : [];
        $emailVerified = filter_var($rawUser['email_verified'] ?? $rawUser['verified_email'] ?? false, FILTER_VALIDATE_BOOL);

        if ($googleId === '' || $email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $emailVerified) {
            $this->activityLog->log(
                action: 'auth.google_unverified_email',
                description: 'Rejected Google sign-in because Google account email is missing or unverified.',
                request: $request,
            );

            return $this->redirectToFrontend(['error' => 'email_unverified']);
        }

        // Match existing account (including soft-deleted records to prevent duplicate/conflict bypass)
        $existingByGoogle = User::withTrashed()->where('google_id', $googleId)->first();
        $existingByEmail = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existingByGoogle && $existingByEmail && $existingByGoogle->id !== $existingByEmail->id) {
            return $this->redirectToFrontend(['error' => 'account_conflict']);
        }

        $user = $existingByGoogle ?? $existingByEmail;

        if ($user) {
            // Do not allow Google sign-in to bypass soft-deletion or deactivation
            if ($user->trashed() || ! $user->is_active) {
                $this->activityLog->log(
                    action: 'auth.google_blocked_inactive',
                    description: 'Blocked Google sign-in for disabled or deactivated account.',
                    actor: $user->trashed() ? null : $user,
                    request: $request,
                );

                return $this->redirectToFrontend(['error' => 'account_disabled']);
            }

            // Prevent linking if email belongs to a user already linked to a different Google ID
            if ($user->google_id !== null && $user->google_id !== $googleId) {
                return $this->redirectToFrontend(['error' => 'account_conflict']);
            }

            $updates = ['last_login_at' => now()];
            if ($user->google_id === null) {
                $updates['google_id'] = $googleId;
            }
            if ($user->email_verified_at === null) {
                $updates['email_verified_at'] = now();
            }
            $user->forceFill($updates)->save();
        } else {
            // Automatic Google Entrepreneur Registration:
            // New account ALWAYS receives Entrepreneur role only, inside a transaction,
            // with safe recovery if a concurrent request creates the same email simultaneously.
            $name = trim((string) $googleUser->getName());
            if ($name === '') {
                $name = Str::before($email, '@');
            }

            try {
                $user = DB::transaction(function () use ($name, $email, $googleId) {
                    $created = User::create([
                        'name' => mb_substr($name, 0, 120),
                        'email' => $email,
                        'google_id' => $googleId,
                        'password' => Hash::make(Str::random(40)),
                        'role' => UserRole::Entrepreneur,
                        'is_active' => true,
                        'email_verified_at' => now(),
                        'last_login_at' => now(),
                    ]);

                    EntrepreneurProfile::firstOrCreate(
                        ['user_id' => $created->id],
                        ['skills' => [], 'interests' => []],
                    );

                    return $created;
                });

                $this->activityLog->log(
                    action: 'auth.google_registered',
                    description: 'New entrepreneur account automatically registered via Google OAuth.',
                    actor: $user,
                    subject: $user,
                    request: $request,
                );
            } catch (QueryException $e) {
                // Handle duplicate-email race condition gracefully without overwriting existing data
                $racedUser = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();
                if (! $racedUser) {
                    throw $e;
                }
                if ($racedUser->trashed() || ! $racedUser->is_active) {
                    return $this->redirectToFrontend(['error' => 'account_disabled']);
                }
                if ($racedUser->google_id !== null && $racedUser->google_id !== $googleId) {
                    return $this->redirectToFrontend(['error' => 'account_conflict']);
                }
                $user = $racedUser;
            }
        }

        // Issue a short-lived, single-use authorization code (never put Sanctum token in URL)
        $code = Str::random(64);
        Cache::put(
            $this->codeCacheKey($code),
            ['user_id' => $user->id],
            now()->addSeconds(self::CODE_TTL_SECONDS),
        );

        return $this->redirectToFrontend(['code' => $code]);
    }

    /**
     * Step 3: Exchange the single-use authorization code for a Sanctum Bearer token.
     */
    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:32', 'max:128'],
        ]);

        $payload = Cache::pull($this->codeCacheKey($validated['code']));

        if (! is_array($payload) || empty($payload['user_id'])) {
            return response()->json([
                'message' => 'The Google sign-in session has expired or was already used. Please try signing in again.',
            ], 422);
        }

        $user = User::find((int) $payload['user_id']);

        if (! $user || ! $user->is_active) {
            return response()->json([
                'message' => 'Your account has been deactivated. Please contact an administrator.',
            ], 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('google-oauth-token')->plainTextToken;
        $user->load('entrepreneurProfile');
        $user->unread_notifications_count = $user->appNotifications()->whereNull('read_at')->count();

        $this->activityLog->log(
            action: 'auth.google_logged_in',
            description: 'User authenticated via Google OAuth.',
            actor: $user,
            subject: $user,
            request: $request,
        );

        return response()->json([
            'message' => 'Signed in with Google successfully.',
            'token' => $token,
            'user' => new UserResource($user),
            'settings' => $this->settings->publicSettings(),
        ]);
    }

    private function isGoogleConfigured(): bool
    {
        return trim((string) config('services.google.client_id')) !== ''
            && trim((string) config('services.google.client_secret')) !== ''
            && trim((string) config('services.google.redirect')) !== '';
    }

    private function stateCacheKey(string $state): string
    {
        return 'google_oauth_state:'.hash('sha256', $state);
    }

    private function codeCacheKey(string $code): string
    {
        return 'google_oauth_code:'.hash('sha256', $code);
    }

    private function redirectToFrontend(array $query): RedirectResponse
    {
        $frontendUrl = rtrim((string) config('negosyo.frontend_url', config('app.url')), '/');
        $qs = http_build_query($query);

        return redirect()->away("{$frontendUrl}/auth/google/callback?{$qs}");
    }
}
