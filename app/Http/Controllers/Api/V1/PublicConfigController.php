<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BusinessCategory;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;

class PublicConfigController extends Controller
{
    public function __construct(
        private readonly SystemSettingService $settings,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'settings' => $this->settings->publicSettings(),
            'categories' => BusinessCategory::where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description']),
        ]);
    }
}
