<?php

namespace Tests\Feature;

use App\Enums\IdeaStatus;
use App\Enums\PlanStatus;
use App\Enums\RegistrationStatus;
use App\Enums\ReviewStatus;
use App\Enums\UserRole;
use App\Models\BusinessCategory;
use App\Models\BusinessIdea;
use App\Models\BusinessPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MunicipalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_municipal_personnel_can_review_submitted_plan_and_notify_entrepreneur(): void
    {
        $entrepreneur = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        $officer = User::factory()->create(['role' => UserRole::MunicipalPersonnel, 'is_active' => true]);
        $category = BusinessCategory::create(['name' => 'Agriculture', 'slug' => 'agriculture', 'is_active' => true]);

        $idea = BusinessIdea::create([
            'user_id' => $entrepreneur->id,
            'category_id' => $category->id,
            'business_name' => 'Santa Ana Hydroponic Lettuce',
            'description' => 'Small urban greenhouse supplying fresh lettuce to Tagoloan households.',
            'products_services' => 'Hydroponic lettuce packs.',
            'proposed_location' => 'Barangay Santa Ana, Tagoloan',
            'estimated_capital' => 60000,
            'target_customers' => 'Local markets and eateries.',
            'business_goals' => 'Harvest weekly batches consistently.',
            'status' => IdeaStatus::PlanGenerated,
        ]);

        $plan = BusinessPlan::create([
            'business_idea_id' => $idea->id,
            'user_id' => $entrepreneur->id,
            'title' => 'Hydroponic Lettuce Draft Plan',
            'status' => PlanStatus::SubmittedForGuidance,
            'current_version' => 1,
            'submitted_at' => now(),
        ]);

        // Entrepreneur cannot access municipal review endpoints
        Sanctum::actingAs($entrepreneur);
        $this->getJson('/api/v1/municipal/reviews')->assertForbidden();
        $this->postJson("/api/v1/municipal/reviews/{$plan->id}", [
            'status' => ReviewStatus::GuidanceProvided->value,
            'comments' => 'Self-approving should fail.',
        ])->assertForbidden();

        // Municipal personnel reviews and requests revision
        Sanctum::actingAs($officer);
        $this->getJson('/api/v1/municipal/reviews')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/municipal/reviews/{$plan->id}", [
            'status' => ReviewStatus::RevisionRequested->value,
            'comments' => 'Please clarify water pump backup plan and itemized nutrient costs.',
            'recommendations' => 'Attend the upcoming farm costing workshop.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', PlanStatus::RevisionRequested->value);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'plan_reviewed',
        ]);
    }

    public function test_training_announcement_registration_and_attendance_flow(): void
    {
        $entrepreneur = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        $officer = User::factory()->create(['role' => UserRole::MunicipalPersonnel, 'is_active' => true]);

        Sanctum::actingAs($officer);
        $created = $this->postJson('/api/v1/trainings', [
            'title' => 'Pricing & Inventory Management Seminar',
            'description' => 'Hands-on training for local sari-sari store and food stall owners in Tagoloan.',
            'trainer_name' => 'Engr. L. Morales',
            'location' => 'Tagoloan Livelihood Center',
            'schedule_start' => now()->addDays(5)->toIso8601String(),
            'schedule_end' => now()->addDays(5)->addHours(3)->toIso8601String(),
            'capacity' => 25,
            'status' => 'published',
        ])->assertCreated();

        $trainingId = $created->json('data.id');
        $this->assertDatabaseHas('notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'training_announced',
        ]);

        // Entrepreneur registers
        Sanctum::actingAs($entrepreneur);
        $reg = $this->postJson("/api/v1/trainings/{$trainingId}/register")->assertCreated();
        $regId = $reg->json('data.id');

        // Officer marks attendance
        Sanctum::actingAs($officer);
        $this->putJson("/api/v1/trainings/{$trainingId}/registrations/{$regId}", [
            'status' => RegistrationStatus::Attended->value,
            'notes' => 'Completed workshop exercises.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', RegistrationStatus::Attended->value);

        // Entrepreneur views notifications and marks all read
        Sanctum::actingAs($entrepreneur);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.unread_count', 2);
        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.unread_count', 0);
    }

    public function test_assistance_request_lifecycle(): void
    {
        $entrepreneur = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        $officer = User::factory()->create(['role' => UserRole::MunicipalPersonnel, 'is_active' => true]);

        Sanctum::actingAs($entrepreneur);
        $req = $this->postJson('/api/v1/assistance-requests', [
            'request_type' => 'business_guidance',
            'subject' => 'Help reviewing startup capital breakdown',
            'details' => 'I need guidance on separating initial equipment cost from monthly operating expenses.',
        ])->assertCreated();

        $reqId = $req->json('data.id');

        Sanctum::actingAs($officer);
        $this->putJson("/api/v1/assistance-requests/{$reqId}", [
            'status' => 'resolved',
            'response_notes' => 'Shared sample budgeting template and invited to Friday mentoring hour.',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'assistance_updated',
        ]);
    }
}
