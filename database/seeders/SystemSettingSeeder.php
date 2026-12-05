<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'key' => 'municipality_name',
                'value' => config('negosyo.municipality_name', 'Municipality of Tagoloan'),
                'value_type' => 'string',
                'group' => 'general',
                'description' => 'Display name of the target municipality.',
                'is_public' => true,
            ],
            [
                'key' => 'municipal_review_enabled',
                'value' => config('negosyo.municipal_review_enabled', true) ? 'true' : 'false',
                'value_type' => 'boolean',
                'group' => 'workflow',
                'description' => 'Enable optional entrepreneur submission of business plans for municipal guidance.',
                'is_public' => true,
            ],
            [
                'key' => 'assistance_requests_enabled',
                'value' => 'true',
                'value_type' => 'boolean',
                'group' => 'workflow',
                'description' => 'Allow entrepreneurs to submit general entrepreneurship assistance requests.',
                'is_public' => true,
            ],
            [
                'key' => 'advisory_disclaimer',
                'value' => config('negosyo.advisory_disclaimer'),
                'value_type' => 'string',
                'group' => 'ai',
                'description' => 'Advisory disclaimer shown alongside AI idea evaluations and generated business plans.',
                'is_public' => true,
            ],
            [
                'key' => 'municipal_disclaimer',
                'value' => config('negosyo.municipal_disclaimer'),
                'value_type' => 'string',
                'group' => 'workflow',
                'description' => 'Clarification that municipal review is advisory and not an official permit or loan approval.',
                'is_public' => true,
            ],
            [
                'key' => 'support_notice',
                'value' => 'NegosyoConnect AI is an entrepreneurship planning support platform for Tagoloan. Municipal guidance workflows are optional and configurable.',
                'value_type' => 'string',
                'group' => 'general',
                'description' => 'General transparency notice displayed on public pages.',
                'is_public' => true,
            ],
            [
                'key' => 'ai_daily_limit_per_user',
                'value' => '15',
                'value_type' => 'integer',
                'group' => 'ai',
                'description' => 'Maximum AI evaluation and plan generation calls per user per day.',
                'is_public' => false,
            ],
        ];

        foreach ($settings as $setting) {
            SystemSetting::updateOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
