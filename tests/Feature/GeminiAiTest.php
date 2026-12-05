<?php

namespace Tests\Feature;

use App\Enums\IdeaStatus;
use App\Enums\UserRole;
use App\Models\AiEvaluation;
use App\Models\BusinessCategory;
use App\Models\BusinessIdea;
use App\Models\EntrepreneurProfile;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GeminiAiTest extends TestCase
{
    use RefreshDatabase;

    private User $entrepreneur;

    private BusinessIdea $idea;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('gemini.api_key', 'test-secret-key');
        config()->set('gemini.max_retries', 0);

        $this->entrepreneur = User::factory()->create([
            'name' => 'Secret Personal Name',
            'email' => 'private.email@example.com',
            'role' => UserRole::Entrepreneur,
            'is_active' => true,
        ]);

        EntrepreneurProfile::create([
            'user_id' => $this->entrepreneur->id,
            'phone' => '09998887777',
            'barangay' => 'Poblacion',
        ]);

        $category = BusinessCategory::create([
            'name' => 'Food & Beverage',
            'slug' => 'food-beverage',
            'is_active' => true,
        ]);

        $this->idea = BusinessIdea::create([
            'user_id' => $this->entrepreneur->id,
            'category_id' => $category->id,
            'business_name' => 'Tagoloan Bibingka Corner',
            'description' => 'Freshly baked bibingka and native coffee stall serving early morning commuters.',
            'products_services' => 'Special bibingka, salted egg bibingka, and barako coffee.',
            'proposed_location' => 'Near Poblacion Market, Tagoloan',
            'estimated_capital' => 30000,
            'target_customers' => 'Morning commuters, market vendors, and nearby families.',
            'business_goals' => 'Build consistent daily sales and weekend pre-orders.',
            'status' => IdeaStatus::Submitted,
        ]);
    }

    public function test_ai_idea_evaluation_saves_structured_output_and_excludes_pii(): void
    {
        $fakeEvaluation = [
            'overall_summary' => 'Advisory summary: Practical small-scale food venture needing verified ingredient costing.',
            'strengths' => ['Modest capital requirement', 'Popular local product'],
            'weaknesses' => ['No verified supplier pricing yet'],
            'opportunities' => ['Holiday and weekend pre-order bundles'],
            'risks' => ['Perishable inventory waste'],
            'target_market_suggestions' => ['Morning commuters near market'],
            'missing_information' => ['Stall rental cost', 'Exact unit cost per bibingka'],
            'improvement_recommendations' => ['Validate ingredient costs locally before launch'],
            'potential_challenges' => ['Weather-sensitive foot traffic'],
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => json_encode($fakeEvaluation)]],
                    ],
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 250,
                    'candidatesTokenCount' => 180,
                    'totalTokenCount' => 430,
                ],
            ], 200),
        ]);

        Sanctum::actingAs($this->entrepreneur);

        $response = $this->postJson("/api/v1/ideas/{$this->idea->id}/evaluate");

        $response
            ->assertCreated()
            ->assertJsonPath('data.overall_summary', $fakeEvaluation['overall_summary'])
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonCount(2, 'data.strengths');

        $this->assertEquals(IdeaStatus::Evaluated, $this->idea->fresh()->status);

        // Verify PII was NOT sent to Gemini
        Http::assertSent(function (HttpClientRequest $request) {
            $body = json_encode($request->data());
            return str_contains($body, 'Tagoloan Bibingka Corner')
                && ! str_contains($body, 'Secret Personal Name')
                && ! str_contains($body, 'private.email@example.com')
                && ! str_contains($body, '09998887777');
        });
    }

    public function test_ai_business_plan_generation_creates_editable_plan_and_version_1(): void
    {
        $fakePlan = [
            'title' => 'Initial Business Plan — Tagoloan Bibingka Corner',
            'executive_summary' => 'Editable draft summary for a small bibingka venture.',
            'business_description' => 'Sole proprietorship food stall.',
            'products_services' => 'Special bibingka and brewed coffee.',
            'target_market' => 'Commuters and households in Poblacion.',
            'marketing_plan' => 'Local signage and pre-order messaging.',
            'operational_plan' => 'Early morning baking and counter sales.',
            'startup_cost_estimates' => [
                ['item' => 'Baking pans and oven (Estimate)', 'amount' => 12000, 'notes' => 'Verify local prices'],
                ['item' => 'Initial ingredients (Estimate)', 'amount' => 8000, 'notes' => 'First 2 weeks'],
            ],
            'financial_projections' => [
                'disclaimer' => 'Illustrative estimates only — verify locally.',
                'assumptions' => ['24 operating days per month'],
                'monthly_estimates' => [
                    ['period' => 'Month 1', 'estimated_revenue' => 28000, 'estimated_expenses' => 21000, 'estimated_net' => 7000],
                ],
            ],
            'risk_analysis' => 'Ingredient price volatility and daily spoilage.',
            'assumptions_notes' => 'All numbers are estimates requiring verification.',
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode($fakePlan)]]],
                ]],
            ], 200),
        ]);

        Sanctum::actingAs($this->entrepreneur);

        $response = $this->postJson("/api/v1/ideas/{$this->idea->id}/generate-plan", [
            'additional_context' => 'Plan to start on weekends first.',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.title', $fakePlan['title'])
            ->assertJsonPath('data.current_version', 1)
            ->assertJsonCount(1, 'data.versions');

        $this->assertEquals(IdeaStatus::PlanGenerated, $this->idea->fresh()->status);
        $this->assertDatabaseHas('business_plan_versions', ['version_number' => 1]);
    }

    public function test_malformed_gemini_json_returns_safe_502_and_logs_failed_evaluation(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'NOT VALID JSON {{{']]],
                ]],
            ], 200),
        ]);

        Sanctum::actingAs($this->entrepreneur);

        $this->postJson("/api/v1/ideas/{$this->idea->id}/evaluate")
            ->assertStatus(502)
            ->assertJsonPath('code', 'AI_MALFORMED_JSON');

        $this->assertDatabaseHas('ai_evaluations', [
            'business_idea_id' => $this->idea->id,
            'status' => 'failed',
        ]);
    }

    public function test_missing_api_key_returns_503(): void
    {
        config()->set('gemini.api_key', '');
        Sanctum::actingAs($this->entrepreneur);

        $this->postJson("/api/v1/ideas/{$this->idea->id}/evaluate")
            ->assertStatus(503)
            ->assertJsonPath('code', 'AI_NOT_CONFIGURED');
    }

    public function test_unauthorized_user_cannot_evaluate_other_users_idea(): void
    {
        $otherUser = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        Sanctum::actingAs($otherUser);

        $this->postJson("/api/v1/ideas/{$this->idea->id}/evaluate")->assertForbidden();
    }

    public function test_gemini_timeout_returns_504_safely(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        Sanctum::actingAs($this->entrepreneur);

        $this->postJson("/api/v1/ideas/{$this->idea->id}/evaluate")
            ->assertStatus(504)
            ->assertJsonPath('code', 'AI_TIMEOUT');
    }

    public function test_gemini_provider_rate_limit_returns_429_safely(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'RESOURCE_EXHAUSTED'], 429),
        ]);

        Sanctum::actingAs($this->entrepreneur);

        $this->postJson("/api/v1/ideas/{$this->idea->id}/evaluate")
            ->assertStatus(429)
            ->assertJsonPath('code', 'AI_RATE_LIMITED');
    }

    public function test_daily_ai_usage_limit_is_enforced(): void
    {
        SystemSetting::updateOrCreate(
            ['key' => 'ai_daily_limit_per_user'],
            ['value' => '1', 'value_type' => 'integer', 'group' => 'ai', 'is_public' => false],
        );
        app(SystemSettingService::class)->clearCache();

        AiEvaluation::create([
            'business_idea_id' => $this->idea->id,
            'requested_by' => $this->entrepreneur->id,
            'advisory_disclaimer' => 'Advisory only.',
            'status' => 'completed',
        ]);

        Sanctum::actingAs($this->entrepreneur);

        $this->postJson("/api/v1/ideas/{$this->idea->id}/evaluate")
            ->assertStatus(429)
            ->assertJsonPath('code', 'AI_DAILY_LIMIT_REACHED');
    }
}
