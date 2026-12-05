<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiReferenceDocument;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAiReferenceController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = AiReferenceDocument::query()->latest('updated_at');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'category' => ['required', 'string', 'max:80'],
            'content' => ['required', 'string', 'min:20', 'max:5000'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $doc = AiReferenceDocument::create([
            ...$validated,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->activityLog->log(
            action: 'admin.ai_reference_created',
            description: "Added AI reference document '{$doc->title}'.",
            actor: $request->user(),
            subject: $doc,
            request: $request,
        );

        return response()->json([
            'message' => 'AI reference information created.',
            'data' => $doc,
        ], 201);
    }

    public function update(Request $request, AiReferenceDocument $reference): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:180'],
            'category' => ['sometimes', 'required', 'string', 'max:80'],
            'content' => ['sometimes', 'required', 'string', 'min:20', 'max:5000'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $reference->update([
            ...$validated,
            'updated_by' => $request->user()->id,
        ]);

        $this->activityLog->log(
            action: 'admin.ai_reference_updated',
            description: "Updated AI reference document '{$reference->title}'.",
            actor: $request->user(),
            subject: $reference,
            request: $request,
        );

        return response()->json([
            'message' => 'AI reference information updated.',
            'data' => $reference,
        ]);
    }

    public function destroy(Request $request, AiReferenceDocument $reference): JsonResponse
    {
        $title = $reference->title;
        $reference->delete();

        $this->activityLog->log(
            action: 'admin.ai_reference_deleted',
            description: "Deleted AI reference document '{$title}'.",
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['message' => 'AI reference information deleted.']);
    }
}
