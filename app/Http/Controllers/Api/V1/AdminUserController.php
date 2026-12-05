<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\EntrepreneurProfile;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = User::query()
            ->with('entrepreneurProfile')
            ->latest();

        if ($role = $request->query('role')) {
            $query->where('role', $role);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOL));
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        return UserResource::collection($query->paginate($perPage))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:160', 'unique:users,email'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'role' => ['required', 'string', Rule::in(UserRole::values())],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'is_active' => $validated['is_active'] ?? true,
            'email_verified_at' => now(),
        ]);

        if ($user->isEntrepreneur()) {
            EntrepreneurProfile::firstOrCreate(['user_id' => $user->id], ['skills' => [], 'interests' => []]);
        }

        $this->activityLog->log(
            action: 'admin.user_created',
            description: "Admin created {$validated['role']} account for {$user->email}.",
            actor: $request->user(),
            subject: $user,
            request: $request,
        );

        $user->load('entrepreneurProfile');

        return response()->json([
            'message' => 'User account created.',
            'data' => new UserResource($user),
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['sometimes', 'required', 'string', Rule::in(UserRole::values())],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', Password::min(8)->letters()->numbers()],
        ]);

        // Prevent administrator from locking out their own account
        if ($user->id === $request->user()->id) {
            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                return response()->json(['message' => 'You cannot deactivate your own administrator account.'], 422);
            }
            if (isset($validated['role']) && $validated['role'] !== UserRole::Admin->value) {
                return response()->json(['message' => 'You cannot remove your own administrator role.'], 422);
            }
        }

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        if (isset($validated['email'])) {
            $validated['email'] = strtolower($validated['email']);
        }

        $user->update($validated);

        if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            $user->tokens()->delete();
        }

        $this->activityLog->log(
            action: 'admin.user_updated',
            description: "Admin updated user account #{$user->id}.",
            actor: $request->user(),
            subject: $user,
            metadata: ['role' => $user->role?->value ?? (string) $user->role, 'is_active' => (bool) $user->is_active],
            request: $request,
        );

        $user->load('entrepreneurProfile');

        return response()->json([
            'message' => 'User account updated.',
            'data' => new UserResource($user),
        ]);
    }
}
