<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\EntrepreneurProfileResource;
use App\Models\EntrepreneurProfile;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $profile = EntrepreneurProfile::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['skills' => [], 'interests' => []],
        );

        return response()->json([
            'profile' => new EntrepreneurProfileResource($profile),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $profile = EntrepreneurProfile::updateOrCreate(
            ['user_id' => $user->id],
            $request->validated(),
        );

        $this->activityLog->log(
            action: 'profile.updated',
            description: 'Entrepreneur updated profile details.',
            actor: $user,
            subject: $profile,
            request: $request,
        );

        return response()->json([
            'message' => 'Profile updated successfully.',
            'profile' => new EntrepreneurProfileResource($profile),
        ]);
    }
}
