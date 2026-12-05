<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BusinessCategoryResource;
use App\Models\BusinessCategory;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BusinessCategoryController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = BusinessCategory::query()
            ->withCount('businessIdeas')
            ->orderBy('sort_order')
            ->orderBy('name');

        if (! ($request->boolean('include_inactive') && $request->user()?->isAdmin())) {
            $query->where('is_active', true);
        }

        return response()->json([
            'data' => BusinessCategoryResource::collection($query->get()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120', 'unique:business_categories,name'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        $slug = Str::slug($validated['name']);
        if (BusinessCategory::where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $category = BusinessCategory::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        $this->activityLog->log(
            action: 'category.created',
            description: "Created business category '{$category->name}'.",
            actor: $request->user(),
            subject: $category,
            request: $request,
        );

        return response()->json([
            'message' => 'Business category created.',
            'data' => new BusinessCategoryResource($category),
        ], 201);
    }

    public function update(Request $request, BusinessCategory $category): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120', Rule::unique('business_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        if (isset($validated['name']) && $validated['name'] !== $category->name) {
            $slug = Str::slug($validated['name']);
            if (BusinessCategory::where('slug', $slug)->where('id', '!=', $category->id)->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $validated['slug'] = $slug;
        }

        $category->update($validated);
        $category->loadCount('businessIdeas');

        $this->activityLog->log(
            action: 'category.updated',
            description: "Updated business category '{$category->name}'.",
            actor: $request->user(),
            subject: $category,
            request: $request,
        );

        return response()->json([
            'message' => 'Business category updated.',
            'data' => new BusinessCategoryResource($category),
        ]);
    }

    public function destroy(Request $request, BusinessCategory $category): JsonResponse
    {
        if ($category->businessIdeas()->withTrashed()->exists()) {
            return response()->json([
                'message' => 'This category is linked to existing business ideas. Deactivate it instead of deleting.',
            ], 422);
        }

        $name = $category->name;
        $category->delete();

        $this->activityLog->log(
            action: 'category.deleted',
            description: "Deleted business category '{$name}'.",
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['message' => 'Business category deleted.']);
    }
}
