<?php

namespace Tests\Feature;

use App\Enums\IdeaStatus;
use App\Enums\UserRole;
use App\Models\BusinessCategory;
use App\Models\BusinessIdea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessIdeaAndCategoryTest extends TestCase
{
    use RefreshDatabase;

    private BusinessCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = BusinessCategory::create([
            'name' => 'Food & Beverage',
            'slug' => 'food-beverage',
            'description' => 'Food ventures',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_entrepreneur_can_update_profile(): void
    {
        $user = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', [
            'phone' => '09171234567',
            'barangay' => 'Baluarte',
            'skills' => ['Cooking', 'Sales'],
            'interests' => ['Food'],
            'available_capital' => 25000,
        ])
            ->assertOk()
            ->assertJsonPath('profile.barangay', 'Baluarte')
            ->assertJsonPath('profile.available_capital', 25000);
    }

    public function test_entrepreneur_can_crud_and_archive_own_business_idea(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        Sanctum::actingAs($owner);

        $created = $this->postJson('/api/v1/ideas', [
            'business_name' => 'Tagoloan Fresh Lumpia Cart',
            'category_id' => $this->category->id,
            'description' => 'A small neighborhood cart selling freshly wrapped vegetable lumpia and calamansi juice.',
            'products_services' => 'Fresh lumpia, fried lumpia, and freshly squeezed calamansi drinks.',
            'proposed_location' => 'Barangay Poblacion, Tagoloan',
            'estimated_capital' => 20000,
            'target_customers' => 'Daily market visitors, commuters, and nearby office workers.',
            'business_goals' => 'Reach steady daily sales and build regular pre-order customers.',
        ])->assertCreated();

        $ideaId = $created->json('data.id');

        $this->putJson("/api/v1/ideas/{$ideaId}", [
            'business_name' => 'Tagoloan Fresh Lumpia & Juice Hub',
            'estimated_capital' => 25000,
        ])->assertOk()->assertJsonPath('data.business_name', 'Tagoloan Fresh Lumpia & Juice Hub');

        $this->postJson("/api/v1/ideas/{$ideaId}/archive")
            ->assertOk()
            ->assertJsonPath('data.status', IdeaStatus::Archived->value);

        $this->deleteJson("/api/v1/ideas/{$ideaId}")->assertOk();
        $this->assertSoftDeleted('business_ideas', ['id' => $ideaId]);
    }

    public function test_entrepreneur_cannot_view_or_modify_another_users_idea(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        $other = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);

        $idea = BusinessIdea::create([
            'user_id' => $owner->id,
            'category_id' => $this->category->id,
            'business_name' => 'Private Bakery Idea',
            'description' => 'Neighborhood pandesal bakery serving morning commuters in Gracia.',
            'products_services' => 'Pandesal, ensaymada, and spanish bread.',
            'proposed_location' => 'Barangay Gracia, Tagoloan',
            'estimated_capital' => 45000,
            'target_customers' => 'Morning commuters and families in Gracia.',
            'business_goals' => 'Sell 500 pandesal daily within 2 months.',
            'status' => IdeaStatus::Submitted,
        ]);

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/ideas/{$idea->id}")->assertForbidden();
        $this->putJson("/api/v1/ideas/{$idea->id}", ['business_name' => 'Hijacked'])->assertForbidden();
        $this->deleteJson("/api/v1/ideas/{$idea->id}")->assertForbidden();
    }

    public function test_only_admin_can_manage_business_categories(): void
    {
        $entrepreneur = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        Sanctum::actingAs($entrepreneur);
        $this->postJson('/api/v1/admin/categories', ['name' => 'Tourism'])->assertForbidden();

        Sanctum::actingAs($admin);
        $created = $this->postJson('/api/v1/admin/categories', [
            'name' => 'Tourism & Hospitality',
            'description' => 'Local homestays and tour services',
        ])->assertCreated();

        $catId = $created->json('data.id');
        $this->putJson("/api/v1/admin/categories/{$catId}", ['is_active' => false])->assertOk();
        $this->deleteJson("/api/v1/admin/categories/{$catId}")->assertOk();
    }
}
