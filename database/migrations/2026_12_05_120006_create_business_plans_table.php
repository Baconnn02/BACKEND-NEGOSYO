<?php

use App\Enums\PlanStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_idea_id')->constrained('business_ideas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 180);
            $table->longText('executive_summary')->nullable();
            $table->longText('business_description')->nullable();
            $table->longText('products_services')->nullable();
            $table->longText('target_market')->nullable();
            $table->longText('marketing_plan')->nullable();
            $table->longText('operational_plan')->nullable();
            $table->json('startup_cost_estimates')->nullable();
            $table->json('financial_projections')->nullable();
            $table->longText('risk_analysis')->nullable();
            $table->text('assumptions_notes')->nullable();
            $table->string('status', 32)->default(PlanStatus::Draft->value);
            $table->unsignedInteger('current_version')->default(1);
            $table->string('model_name', 100)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['business_idea_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_plans');
    }
};
