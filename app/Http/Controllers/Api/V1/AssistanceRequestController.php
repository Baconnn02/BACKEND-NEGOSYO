<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssistanceStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\AssistanceRequestResource;
use App\Models\AssistanceRequest;
use App\Models\BusinessPlan;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\NotificationService;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssistanceRequestController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly NotificationService $notifications,
        private readonly SystemSettingService $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = AssistanceRequest::query()
            ->with(['user.entrepreneurProfile', 'assignee', 'businessPlan'])
            ->latest();

        if ($user->isEntrepreneur()) {
            $query->where('user_id', $user->id);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        return AssistanceRequestResource::collection($query->paginate($perPage))->response();
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->settings->getBool('assistance_requests_enabled', true)) {
            return response()->json([
                'message' => 'Assistance request submissions are currently disabled in system settings.',
            ], 422);
        }

        $validated = $request->validate([
            'business_plan_id' => ['nullable', 'integer', 'exists:business_plans,id'],
            'request_type' => ['required', 'string', Rule::in(['business_guidance', 'plan_review', 'training_inquiry', 'other'])],
            'subject' => ['required', 'string', 'min:5', 'max:180'],
            'details' => ['required', 'string', 'min:15', 'max:3000'],
        ]);

        if (! empty($validated['business_plan_id'])) {
            $plan = BusinessPlan::findOrFail($validated['business_plan_id']);
            if ($plan->user_id !== $request->user()->id && ! $request->user()->isAdmin()) {
                return response()->json(['message' => 'You can only link your own business plans.'], 403);
            }
        }

        $assistance = AssistanceRequest::create([
            'user_id' => $request->user()->id,
            'business_plan_id' => $validated['business_plan_id'] ?? null,
            'request_type' => $validated['request_type'],
            'subject' => $validated['subject'],
            'details' => $validated['details'],
            'status' => AssistanceStatus::Pending,
        ]);

        $personnel = User::where('role', UserRole::MunicipalPersonnel->value)
            ->where('is_active', true)
            ->get();

        $this->notifications->notifyMany(
            recipients: $personnel,
            type: 'assistance_requested',
            title: 'New Assistance Request',
            message: "{$request->user()->name} submitted an assistance request: '{$assistance->subject}'.",
            actionUrl: '/municipal/assistance',
            data: ['assistance_request_id' => $assistance->id],
        );

        $this->activityLog->log(
            action: 'assistance.created',
            description: "Submitted assistance request '{$assistance->subject}'.",
            actor: $request->user(),
            subject: $assistance,
            request: $request,
        );

        $assistance->load(['user.entrepreneurProfile', 'businessPlan']);

        return response()->json([
            'message' => 'Assistance request submitted successfully.',
            'data' => new AssistanceRequestResource($assistance),
        ], 201);
    }

    public function update(Request $request, AssistanceRequest $assistanceRequest): JsonResponse
    {
        if (! $request->user()->hasRole(UserRole::MunicipalPersonnel, UserRole::Admin)) {
            return response()->json(['message' => 'Only authorized personnel can update assistance requests.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(AssistanceStatus::values())],
            'response_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $assistanceRequest->update([
            'status' => $validated['status'],
            'response_notes' => $validated['response_notes'] ?? $assistanceRequest->response_notes,
            'assigned_to' => $assistanceRequest->assigned_to ?? $request->user()->id,
            'resolved_at' => in_array($validated['status'], [AssistanceStatus::Resolved->value, AssistanceStatus::Closed->value], true)
                ? now()
                : $assistanceRequest->resolved_at,
        ]);

        $statusLabel = ucwords(str_replace('_', ' ', $validated['status']));
        $this->notifications->notify(
            recipient: $assistanceRequest->user_id,
            type: 'assistance_updated',
            title: "Assistance Request Update: {$statusLabel}",
            message: "Your request '{$assistanceRequest->subject}' is now marked as {$statusLabel}.",
            actionUrl: '/entrepreneur/assistance',
            data: ['assistance_request_id' => $assistanceRequest->id, 'status' => $validated['status']],
        );

        $this->activityLog->log(
            action: 'assistance.updated',
            description: "Updated assistance request '{$assistanceRequest->subject}' to {$validated['status']}.",
            actor: $request->user(),
            subject: $assistanceRequest,
            request: $request,
        );

        $assistanceRequest->load(['user.entrepreneurProfile', 'assignee', 'businessPlan']);

        return response()->json([
            'message' => 'Assistance request updated.',
            'data' => new AssistanceRequestResource($assistanceRequest),
        ]);
    }
}
