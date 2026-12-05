<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlanStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BusinessPlanResource;
use App\Models\BusinessPlan;
use App\Models\MunicipalReview;
use App\Services\ActivityLogService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MunicipalReviewController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly NotificationService $notifications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = BusinessPlan::query()
            ->where('status', '!=', PlanStatus::Draft->value)
            ->with(['businessIdea.category', 'user.entrepreneurProfile', 'latestReview.reviewer'])
            ->latest('submitted_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($categoryId = $request->query('category_id')) {
            $query->whereHas('businessIdea', fn ($q) => $q->where('category_id', (int) $categoryId));
        }

        if ($barangay = $request->query('barangay')) {
            $query->whereHas('user.entrepreneurProfile', fn ($q) => $q->where('barangay', $barangay));
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('businessIdea', fn ($iq) => $iq->where('business_name', 'like', "%{$search}%"));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        return BusinessPlanResource::collection($query->paginate($perPage))->response();
    }

    public function show(BusinessPlan $plan): JsonResponse
    {
        $this->authorize('review', $plan);

        $plan->load([
            'businessIdea.category',
            'businessIdea.latestEvaluation',
            'user.entrepreneurProfile',
            'versions.creator',
            'municipalReviews.reviewer',
            'latestReview.reviewer',
        ]);

        return response()->json([
            'data' => new BusinessPlanResource($plan),
            'latest_evaluation' => $plan->businessIdea?->latestEvaluation,
        ]);
    }

    public function storeReview(Request $request, BusinessPlan $plan): JsonResponse
    {
        $this->authorize('review', $plan);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                ReviewStatus::UnderReview->value,
                ReviewStatus::RevisionRequested->value,
                ReviewStatus::GuidanceProvided->value,
                ReviewStatus::Closed->value,
            ])],
            'comments' => ['required', 'string', 'min:5', 'max:3000'],
            'recommendations' => ['nullable', 'string', 'max:3000'],
        ]);

        $planStatusMap = [
            ReviewStatus::UnderReview->value => PlanStatus::UnderReview,
            ReviewStatus::RevisionRequested->value => PlanStatus::RevisionRequested,
            ReviewStatus::GuidanceProvided->value => PlanStatus::GuidanceProvided,
            ReviewStatus::Closed->value => PlanStatus::Closed,
        ];

        $newPlanStatus = $planStatusMap[$validated['status']];

        $review = DB::transaction(function () use ($plan, $validated, $newPlanStatus, $request) {
            $plan->update(['status' => $newPlanStatus]);

            return MunicipalReview::create([
                'business_plan_id' => $plan->id,
                'reviewer_id' => $request->user()->id,
                'status' => $validated['status'],
                'comments' => $validated['comments'],
                'recommendations' => $validated['recommendations'] ?? null,
                'disclaimer_acknowledged' => true,
                'reviewed_at' => now(),
            ]);
        });

        $statusLabel = ucwords(str_replace('_', ' ', $validated['status']));
        $this->notifications->notify(
            recipient: $plan->user_id,
            type: 'plan_reviewed',
            title: "Plan Guidance Update: {$statusLabel}",
            message: "Advisory feedback has been recorded for '{$plan->title}' ({$statusLabel}). Please note this is guidance only and not an official permit or loan approval.",
            actionUrl: "/entrepreneur/plans/{$plan->id}",
            data: ['business_plan_id' => $plan->id, 'review_id' => $review->id, 'status' => $validated['status']],
        );

        $this->activityLog->log(
            action: 'municipal.plan_reviewed',
            description: "Updated advisory review for plan '{$plan->title}' to {$validated['status']}.",
            actor: $request->user(),
            subject: $review,
            metadata: ['business_plan_id' => $plan->id, 'status' => $validated['status']],
            request: $request,
        );

        $plan->load(['businessIdea.category', 'user.entrepreneurProfile', 'versions.creator', 'municipalReviews.reviewer', 'latestReview.reviewer']);

        return response()->json([
            'message' => 'Advisory review saved and entrepreneur notified.',
            'data' => new BusinessPlanResource($plan),
        ], 201);
    }
}
