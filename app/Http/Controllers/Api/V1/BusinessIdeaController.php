<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IdeaStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Idea\StoreBusinessIdeaRequest;
use App\Http\Requests\Idea\UpdateBusinessIdeaRequest;
use App\Http\Resources\BusinessIdeaResource;
use App\Models\BusinessIdea;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessIdeaController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorize('viewAny', BusinessIdea::class);

        $query = BusinessIdea::query()
            ->with(['category', 'user.entrepreneurProfile', 'latestEvaluation'])
            ->withCount(['businessPlans', 'aiEvaluations'])
            ->latest();

        if ($user->isEntrepreneur()) {
            $query->where('user_id', $user->id);
        } elseif ($user->isMunicipalPersonnel()) {
            $query->where('status', '!=', IdeaStatus::Draft->value);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('proposed_location', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', (int) $categoryId);
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 50);
        $ideas = $query->paginate($perPage);

        return BusinessIdeaResource::collection($ideas)->response();
    }

    public function store(StoreBusinessIdeaRequest $request): JsonResponse
    {
        $this->authorize('create', BusinessIdea::class);
        $user = $request->user();
        $validated = $request->validated();

        $idea = BusinessIdea::create([
            ...$validated,
            'user_id' => $user->id,
            'status' => $validated['status'] ?? IdeaStatus::Submitted->value,
        ]);

        $idea->load(['category', 'latestEvaluation']);
        $idea->loadCount(['businessPlans', 'aiEvaluations']);

        $this->activityLog->log(
            action: 'idea.created',
            description: "Submitted business idea '{$idea->business_name}'.",
            actor: $user,
            subject: $idea,
            request: $request,
        );

        return response()->json([
            'message' => 'Business idea saved successfully.',
            'data' => new BusinessIdeaResource($idea),
        ], 201);
    }

    public function show(BusinessIdea $idea): JsonResponse
    {
        $this->authorize('view', $idea);

        $idea->load(['category', 'user.entrepreneurProfile', 'aiEvaluations', 'latestEvaluation']);
        $idea->loadCount(['businessPlans', 'aiEvaluations']);

        return response()->json([
            'data' => new BusinessIdeaResource($idea),
        ]);
    }

    public function update(UpdateBusinessIdeaRequest $request, BusinessIdea $idea): JsonResponse
    {
        $this->authorize('update', $idea);

        $idea->update($request->validated());
        $idea->load(['category', 'latestEvaluation']);
        $idea->loadCount(['businessPlans', 'aiEvaluations']);

        $this->activityLog->log(
            action: 'idea.updated',
            description: "Updated business idea '{$idea->business_name}'.",
            actor: $request->user(),
            subject: $idea,
            request: $request,
        );

        return response()->json([
            'message' => 'Business idea updated successfully.',
            'data' => new BusinessIdeaResource($idea),
        ]);
    }

    public function archive(Request $request, BusinessIdea $idea): JsonResponse
    {
        $this->authorize('update', $idea);

        $newStatus = $idea->status === IdeaStatus::Archived
            ? IdeaStatus::Submitted
            : IdeaStatus::Archived;

        $idea->update(['status' => $newStatus]);
        $idea->load(['category', 'latestEvaluation']);

        $this->activityLog->log(
            action: $newStatus === IdeaStatus::Archived ? 'idea.archived' : 'idea.restored',
            description: "Changed status of idea '{$idea->business_name}' to {$newStatus->value}.",
            actor: $request->user(),
            subject: $idea,
            request: $request,
        );

        return response()->json([
            'message' => $newStatus === IdeaStatus::Archived ? 'Business idea archived.' : 'Business idea restored.',
            'data' => new BusinessIdeaResource($idea),
        ]);
    }

    public function destroy(Request $request, BusinessIdea $idea): JsonResponse
    {
        $this->authorize('delete', $idea);

        $name = $idea->business_name;
        $idea->delete();

        $this->activityLog->log(
            action: 'idea.deleted',
            description: "Deleted business idea '{$name}'.",
            actor: $request->user(),
            subject: $idea,
            request: $request,
        );

        return response()->json(['message' => 'Business idea deleted.']);
    }
}
