<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_access_admin_endpoints(): void
    {
        $entrepreneur = User::factory()->create(['role' => UserRole::Entrepreneur, 'is_active' => true]);
        $officer = User::factory()->create(['role' => UserRole::MunicipalPersonnel, 'is_active' => true]);

        Sanctum::actingAs($entrepreneur);
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/activity-logs')->assertForbidden();
        $this->getJson('/api/v1/reports/summary')->assertForbidden();

        Sanctum::actingAs($officer);
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->getJson('/api/v1/dashboard/municipal')->assertOk();
        $this->getJson('/api/v1/reports/summary')->assertOk();
    }

    public function test_admin_can_manage_users_ai_references_settings_and_view_logs(): void
    {
        $this->seed(SystemSettingSeeder::class);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        Sanctum::actingAs($admin);

        // Create municipal personnel account
        $created = $this->postJson('/api/v1/admin/users', [
            'name' => 'Elena Cruz',
            'email' => 'elena.officer@example.com',
            'password' => 'Officer123!',
            'role' => UserRole::MunicipalPersonnel->value,
        ])->assertCreated();

        $userId = $created->json('data.id');
        $this->putJson("/api/v1/admin/users/{$userId}", ['is_active' => false])->assertOk();

        // Admin cannot deactivate self
        $this->putJson("/api/v1/admin/users/{$admin->id}", ['is_active' => false])->assertStatus(422);

        // AI Reference CRUD
        $ref = $this->postJson('/api/v1/admin/ai-references', [
            'title' => 'Approved Local MSME Checklist',
            'category' => 'planning',
            'content' => 'Entrepreneurs should verify barangay clearance and DTI business name requirements directly with local offices.',
            'source_reference' => 'Internal Advisory Note',
        ])->assertCreated();

        $refId = $ref->json('data.id');
        $this->putJson("/api/v1/admin/ai-references/{$refId}", ['is_active' => false])->assertOk();
        $this->deleteJson("/api/v1/admin/ai-references/{$refId}")->assertOk();

        // System Settings update
        $this->putJson('/api/v1/admin/settings', [
            'settings' => [
                ['key' => 'municipal_review_enabled', 'value' => false],
            ],
        ])->assertOk()->assertJsonPath('public_settings.municipal_review_enabled', false);

        $this->assertEquals('false', SystemSetting::where('key', 'municipal_review_enabled')->value('value'));

        // Activity Logs
        $this->getJson('/api/v1/admin/activity-logs')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['total']]);

        // Reports Export (CSV & PDF)
        $csv = $this->get('/api/v1/reports/export?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));

        $pdf = $this->get('/api/v1/reports/export?format=pdf');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        // Invalid date query param returns 422 instead of 500
        $this->getJson('/api/v1/reports/summary?from=not-a-date')->assertUnprocessable();
    }
}
