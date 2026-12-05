<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PlanStatus;
use App\Enums\ReviewStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Plan\UpdateBusinessPlanRequest;
use App\Http\Resources\BusinessPlanResource;
use App\Http\Resources\BusinessPlanVersionResource;
use App\Models\BusinessIdea;
use App\Models\BusinessPlan;
use App\Models\BusinessPlanVersion;
use App\Models\MunicipalReview;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\BusinessPlanPdfService;
use App\Services\NotificationService;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class BusinessPlanController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly NotificationService $notifications,
        private readonly SystemSettingService $settings,
        private readonly BusinessPlanPdfService $pdfService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorize('viewAny', BusinessPlan::class);

        $query = BusinessPlan::query()
            ->with(['businessIdea.category', 'user.entrepreneurProfile', 'latestReview.reviewer'])
            ->latest('updated_at');

        if ($user->isEntrepreneur()) {
            $query->where('user_id', $user->id);
        } elseif ($user->isMunicipalPersonnel()) {
            $query->where('status', '!=', PlanStatus::Draft->value);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($ideaId = $request->query('business_idea_id')) {
            $query->where('business_idea_id', (int) $ideaId);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('businessIdea', fn ($iq) => $iq->where('business_name', 'like', "%{$search}%"));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 50);

        return BusinessPlanResource::collection($query->paginate($perPage))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', BusinessPlan::class);

        $validated = $request->validate([
            'business_idea_id' => ['required', 'integer', 'exists:business_ideas,id'],
            'title' => ['nullable', 'string', 'min:3', 'max:180'],
        ]);

        $idea = BusinessIdea::findOrFail($validated['business_idea_id']);
        $this->authorize('update', $idea);

        $plan = DB::transaction(function () use ($idea, $validated, $request) {
            $plan = BusinessPlan::create([
                'business_idea_id' => $idea->id,
                'user_id' => $idea->user_id,
                'title' => $validated['title'] ?? "Business Plan — {$idea->business_name}",
                'business_description' => $idea->description,
                'products_services' => $idea->products_services,
                'target_market' => $idea->target_customers,
                'startup_cost_estimates' => [],
                'financial_projections' => [
                    'disclaimer' => 'Illustrative estimates only — verify all prices locally.',
                    'assumptions' => [],
                    'monthly_estimates' => [],
                ],
                'assumptions_notes' => (string) $this->settings->get('advisory_disclaimer', config('negosyo.advisory_disclaimer')),
                'status' => PlanStatus::Draft,
                'current_version' => 1,
            ]);

            BusinessPlanVersion::create([
                'business_plan_id' => $plan->id,
                'version_number' => 1,
                'snapshot' => $plan->toSnapshot(),
                'change_summary' => 'Initial manual business plan draft',
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);

            return $plan;
        });

        $plan->load(['businessIdea.category', 'versions.creator']);

        return response()->json([
            'message' => 'Draft business plan created.',
            'data' => new BusinessPlanResource($plan),
        ], 201);
    }

    public function show(BusinessPlan $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        $plan->load([
            'businessIdea.category',
            'user.entrepreneurProfile',
            'versions.creator',
            'municipalReviews.reviewer',
            'latestReview.reviewer',
        ]);

        return response()->json([
            'data' => new BusinessPlanResource($plan),
        ]);
    }

    public function update(UpdateBusinessPlanRequest $request, BusinessPlan $plan): JsonResponse
    {
        $this->authorize('update', $plan);

        $validated = $request->validated();
        $createVersion = (bool) ($validated['create_version'] ?? true);
        $changeSummary = $validated['change_summary'] ?? 'Updated business plan sections';
        unset($validated['create_version'], $validated['change_summary']);

        DB::transaction(function () use ($plan, $validated, $createVersion, $changeSummary, $request) {
            $plan->fill($validated);

            if ($createVersion) {
                $nextVersion = ((int) $plan->versions()->max('version_number')) + 1;
                $plan->current_version = $nextVersion;
                $plan->save();

                BusinessPlanVersion::create([
                    'business_plan_id' => $plan->id,
                    'version_number' => $nextVersion,
                    'snapshot' => $plan->toSnapshot(),
                    'change_summary' => $changeSummary,
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                ]);
            } else {
                $plan->save();
            }
        });

        $plan->load(['businessIdea.category', 'versions.creator', 'municipalReviews.reviewer', 'latestReview.reviewer']);

        return response()->json([
            'message' => $createVersion ? 'Business plan saved and versioned.' : 'Draft changes autosaved.',
            'data' => new BusinessPlanResource($plan),
        ]);
    }

    public function versions(BusinessPlan $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        $versions = $plan->versions()->with('creator')->get();

        return response()->json([
            'data' => BusinessPlanVersionResource::collection($versions),
        ]);
    }

    public function restoreVersion(Request $request, BusinessPlan $plan, BusinessPlanVersion $version): JsonResponse
    {
        $this->authorize('update', $plan);

        if ($version->business_plan_id !== $plan->id) {
            return response()->json(['message' => 'Version does not belong to this business plan.'], 404);
        }

        DB::transaction(function () use ($plan, $version, $request) {
            $snapshot = $version->snapshot ?? [];
            $nextVersion = ((int) $plan->versions()->max('version_number')) + 1;

            $plan->fill([
                'title' => $snapshot['title'] ?? $plan->title,
                'executive_summary' => $snapshot['executive_summary'] ?? null,
                'business_description' => $snapshot['business_description'] ?? null,
                'products_services' => $snapshot['products_services'] ?? null,
                'target_market' => $snapshot['target_market'] ?? null,
                'marketing_plan' => $snapshot['marketing_plan'] ?? null,
                'operational_plan' => $snapshot['operational_plan'] ?? null,
                'startup_cost_estimates' => $snapshot['startup_cost_estimates'] ?? [],
                'financial_projections' => $snapshot['financial_projections'] ?? [],
                'risk_analysis' => $snapshot['risk_analysis'] ?? null,
                'assumptions_notes' => $snapshot['assumptions_notes'] ?? null,
                'current_version' => $nextVersion,
            ]);
            $plan->save();

            BusinessPlanVersion::create([
                'business_plan_id' => $plan->id,
                'version_number' => $nextVersion,
                'snapshot' => $plan->toSnapshot(),
                'change_summary' => "Restored content from version {$version->version_number}",
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        });

        $plan->load(['businessIdea.category', 'versions.creator', 'municipalReviews.reviewer', 'latestReview.reviewer']);

        $this->activityLog->log(
            action: 'plan.version_restored',
            description: "Restored business plan '{$plan->title}' from v{$version->version_number}.",
            actor: $request->user(),
            subject: $plan,
            request: $request,
        );

        return response()->json([
            'message' => "Restored version {$version->version_number} as version {$plan->current_version}.",
            'data' => new BusinessPlanResource($plan),
        ]);
    }

    public function submitForGuidance(Request $request, BusinessPlan $plan): JsonResponse
    {
        $this->authorize('submitForGuidance', $plan);

        if (! $this->settings->getBool('municipal_review_enabled', true)) {
            return response()->json([
                'message' => 'Optional municipal guidance submissions are currently disabled in system settings.',
            ], 422);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'disclaimer_acknowledged' => ['required', 'accepted'],
        ]);

        DB::transaction(function () use ($plan, $validated) {
            $plan->update([
                'status' => PlanStatus::SubmittedForGuidance,
                'submitted_at' => now(),
            ]);

            MunicipalReview::create([
                'business_plan_id' => $plan->id,
                'status' => ReviewStatus::Submitted,
                'comments' => $validated['notes'] ?? 'Submitted by entrepreneur for optional advisory guidance.',
                'disclaimer_acknowledged' => true,
            ]);
        });

        $personnel = User::where('role', UserRole::MunicipalPersonnel->value)
            ->where('is_active', true)
            ->get();

        $this->notifications->notifyMany(
            recipients: $personnel,
            type: 'plan_submitted',
            title: 'New Business Plan Submitted for Guidance',
            message: "{$request->user()->name} submitted '{$plan->title}' for optional advisory review.",
            actionUrl: "/municipal/reviews/{$plan->id}",
            data: ['business_plan_id' => $plan->id],
        );

        $this->activityLog->log(
            action: 'plan.submitted_for_guidance',
            description: "Submitted business plan '{$plan->title}' for optional municipal guidance.",
            actor: $request->user(),
            subject: $plan,
            request: $request,
        );

        $plan->load(['businessIdea.category', 'versions.creator', 'municipalReviews.reviewer', 'latestReview.reviewer']);

        return response()->json([
            'message' => 'Business plan submitted for optional municipal guidance.',
            'data' => new BusinessPlanResource($plan),
        ]);
    }

    public function exportPdf(Request $request, BusinessPlan $plan): Response
    {
        $this->authorize('exportPdf', $plan);

        $this->activityLog->log(
            action: 'plan.pdf_exported',
            description: "Exported PDF for business plan '{$plan->title}' (v{$plan->current_version}).",
            actor: $request->user(),
            subject: $plan,
            request: $request,
        );

        return $this->pdfService->download($plan);
    }

    public function destroy(Request $request, BusinessPlan $plan): JsonResponse
    {
        $this->authorize('delete', $plan);

        $title = $plan->title;
        $plan->delete();

        $this->activityLog->log(
            action: 'plan.deleted',
            description: "Deleted business plan '{$title}'.",
            actor: $request->user(),
            subject: $plan,
            request: $request,
        );

        return response()->json(['message' => 'Business plan deleted.']);
    }
}
