<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_idea_id')->constrained('business_ideas')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('overall_summary')->nullable();
            $table->json('strengths')->nullable();
            $table->json('weaknesses')->nullable();
            $table->json('opportunities')->nullable();
            $table->json('risks')->nullable();
            $table->json('target_market_suggestions')->nullable();
            $table->json('missing_information')->nullable();
            $table->json('improvement_recommendations')->nullable();
            $table->json('potential_challenges')->nullable();
            $table->text('advisory_disclaimer');
            $table->string('model_name', 100)->nullable();
            $table->string('prompt_version', 32)->nullable();
            $table->json('token_usage')->nullable();
            $table->string('status', 24)->default('completed');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['business_idea_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_evaluations');
    }
};
