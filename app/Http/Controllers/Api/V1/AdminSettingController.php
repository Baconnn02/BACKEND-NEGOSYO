<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\ActivityLogService;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSettingController extends Controller
{
    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(): JsonResponse
    {
        $items = SystemSetting::orderBy('group')->orderBy('key')->get()->map(fn ($row) => [
            'id' => $row->id,
            'key' => $row->key,
            'value' => $row->typedValue(),
            'raw_value' => $row->value,
            'value_type' => $row->value_type,
            'group' => $row->group,
            'description' => $row->description,
            'is_public' => (bool) $row->is_public,
            'updated_at' => $row->updated_at?->toIso8601String(),
        ]);

        return response()->json(['data' => $items]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.key' => ['required', 'string', 'max:100'],
            'settings.*.value' => ['nullable'],
        ]);

        $updatedKeys = [];
        foreach ($validated['settings'] as $entry) {
            $setting = SystemSetting::where('key', $entry['key'])->first();
            if (! $setting) {
                continue;
            }

            $rawValue = match ($setting->value_type) {
                'boolean' => filter_var($entry['value'], FILTER_VALIDATE_BOOL) ? 'true' : 'false',
                'integer' => (string) max(1, (int) $entry['value']),
                'json' => json_encode($entry['value']),
                default => trim((string) ($entry['value'] ?? '')),
            };

            $setting->update([
                'value' => $rawValue,
                'updated_by' => $request->user()->id,
            ]);
            $updatedKeys[] = $setting->key;
        }

        $this->settings->clearCache();

        $this->activityLog->log(
            action: 'admin.settings_updated',
            description: 'Administrator updated system settings.',
            actor: $request->user(),
            metadata: ['keys' => $updatedKeys],
            request: $request,
        );

        return response()->json([
            'message' => 'System settings saved.',
            'public_settings' => $this->settings->publicSettings(),
        ]);
    }
}
