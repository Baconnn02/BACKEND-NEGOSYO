<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSettingService
{
    private const CACHE_KEY = 'negosyoconnect.system_settings';

    public function all(): array
    {
        if (! Schema::hasTable('system_settings')) {
            return $this->defaults();
        }

        return Cache::remember(self::CACHE_KEY, 300, function () {
            $settings = $this->defaults();
            foreach (SystemSetting::all() as $row) {
                $settings[$row->key] = $row->typedValue();
            }
            return $settings;
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key, $default), FILTER_VALIDATE_BOOL);
    }

    public function publicSettings(): array
    {
        $all = $this->all();

        return [
            'municipality_name' => (string) ($all['municipality_name'] ?? config('negosyo.municipality_name')),
            'municipal_review_enabled' => filter_var($all['municipal_review_enabled'] ?? config('negosyo.municipal_review_enabled'), FILTER_VALIDATE_BOOL),
            'assistance_requests_enabled' => filter_var($all['assistance_requests_enabled'] ?? true, FILTER_VALIDATE_BOOL),
            'advisory_disclaimer' => (string) ($all['advisory_disclaimer'] ?? config('negosyo.advisory_disclaimer')),
            'municipal_disclaimer' => (string) ($all['municipal_disclaimer'] ?? config('negosyo.municipal_disclaimer')),
            'support_notice' => (string) ($all['support_notice'] ?? 'Independent entrepreneurship support prototype for Tagoloan. Municipal guidance is optional and advisory.'),
            'barangays' => config('negosyo.barangays', []),
        ];
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function defaults(): array
    {
        return [
            'municipality_name' => config('negosyo.municipality_name'),
            'municipal_review_enabled' => config('negosyo.municipal_review_enabled'),
            'assistance_requests_enabled' => true,
            'advisory_disclaimer' => config('negosyo.advisory_disclaimer'),
            'municipal_disclaimer' => config('negosyo.municipal_disclaimer'),
            'support_notice' => 'Independent entrepreneurship support prototype for the Municipality of Tagoloan. Municipal review is optional and advisory.',
            'ai_daily_limit_per_user' => 15,
        ];
    }
}
