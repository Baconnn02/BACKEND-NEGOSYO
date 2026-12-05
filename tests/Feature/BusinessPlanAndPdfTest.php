<?php

namespace Tests\Feature;

use App\Enums\IdeaStatus;
use App\Enums\PlanStatus;
use App\Enums\UserRole;
use App\Models\BusinessCategory;
use App\Models\BusinessIdea;
use App\Models\BusinessPlan;
use App\Models\BusinessPlanVersion;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessPlanAndPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private BusinessPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        $category = BusinessCategory::create(['name' => 'Retail', 'slug' => 'retail', 'is_active' => true]);

        $idea = BusinessIdea::create([
            'user_id' => $this->owner->id,
            'category_id' => $category->id,
            'business_name' => 'Mohon Sari-Sari Essentials',
            'description' => 'Neighborhood convenience store focusing on basic household goods and load services.',
            'products_services' => 'Groceries, rice, beverages, and prepaid load.',
            'proposed_location' => 'Barangay Mohon, Tagoloan',
            'estimated_capital' => 40000,
            'target_customers' => 'Nearby residents and commuters.',
            'business_goals' => 'Maintain healthy daily turnover and reliable stock.',
            'status' => IdeaStatus::PlanGenerated,
        ]);

        $this->plan = BusinessPlan::create([
            'business_idea_id' => $idea->id,
            'user_id' => $this->owner->id,
            'title' => 'Business Plan — Mohon Sari-Sari Essentials',
            'executive_summary' => 'Version 1 executive summary.',
            'business_description' => 'Local retail convenience store.',
            'products_services' => 'Daily essentials.',
            'target_market' => 'Mohon households.',
            'marketing_plan' => 'Signage and friendly service.',
            'operational_plan' => 'Open 6AM to 9PM daily.',
            'startup_cost_estimates' => [
                ['item' => 'Initial inventory', 'amount' => 25000, 'notes' => 'Estimate'],
            ],
            'financial_projections' => [
                'disclaimer' => 'Illustrative estimates only.',
                'assumptions' => ['30 operating days'],
                'monthly_estimates' => [
                    ['period' => 'Month 1', 'estimated_revenue' => 45000, 'estimated_expenses' => 38000, 'estimated_net' => 7000],
                ],
            ],
            'risk_analysis' => 'Credit/utang management.',
            'status' => PlanStatus::Draft,
            'current_version' => 1,
        ]);

        BusinessPlanVersion::create([
            'business_plan_id' => $this->plan->id,
            'version_number' => 1,
            'snapshot' => $this->plan->toSnapshot(),
            'change_summary' => 'Initial version',
            'created_by' => $this->owner->id,
            'created_at' => now(),
        ]);
    }

    public function test_owner_can_edit_version_and_restore_business_plan(): void
    {
        Sanctum::actingAs($this->owner);

        // Save with new version (v2)
        $this->putJson("/api/v1/plans/{$this->plan->id}", [
            'executive_summary' => 'Version 2 revised summary.',
            'create_version' => true,
            'change_summary' => 'Refined summary',
        ])
            ->assertOk()
            ->assertJsonPath('data.current_version', 2)
            ->assertJsonPath('data.executive_summary', 'Version 2 revised summary.');

        $v1 = BusinessPlanVersion::where('business_plan_id', $this->plan->id)
            ->where('version_number', 1)
            ->firstOrFail();

        // Restore v1 -> creates v3 with v1 contents
        $this->postJson("/api/v1/plans/{$this->plan->id}/versions/{$v1->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.current_version', 3)
            ->assertJsonPath('data.executive_summary', 'Version 1 executive summary.');
    }

    public function test_owner_can_export_valid_pdf_and_unauthorized_user_gets_403(): void
    {
        Sanctum::actingAs($this->owner);

        $pdfResponse = $this->get("/api/v1/plans/{$this->plan->id}/pdf");
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        $stranger = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        Sanctum::actingAs($stranger);

        $this->getJson("/api/v1/plans/{$this->plan->id}/pdf")->assertForbidden();
    }

    public function test_optional_submission_respects_system_setting_toggle(): void
    {
        $municipalUser = User::factory()->create(['role' => UserRole::MunicipalPersonnel, 'is_active' => true]);
        Sanctum::actingAs($this->owner);

        // Disable municipal review via system settings
        SystemSetting::updateOrCreate(
            ['key' => 'municipal_review_enabled'],
            ['value' => 'false', 'value_type' => 'boolean', 'group' => 'workflow', 'is_public' => true],
        );
        app(SystemSettingService::class)->clearCache();

        $this->postJson("/api/v1/plans/{$this->plan->id}/submit-guidance", [
            'disclaimer_acknowledged' => true,
        ])->assertStatus(422);

        // Re-enable municipal review
        SystemSetting::where('key', 'municipal_review_enabled')->update(['value' => 'true']);
        app(SystemSettingService::class)->clearCache();

        $this->postJson("/api/v1/plans/{$this->plan->id}/submit-guidance", [
            'notes' => 'Please review my startup budget estimates.',
            'disclaimer_acknowledged' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', PlanStatus::SubmittedForGuidance->value);

        $this->assertDatabaseHas('municipal_reviews', ['business_plan_id' => $this->plan->id]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $municipalUser->id,
            'type' => 'plan_submitted',
        ]);
    }
}
