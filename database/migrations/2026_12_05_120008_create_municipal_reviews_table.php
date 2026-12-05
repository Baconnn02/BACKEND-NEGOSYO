<?php

use App\Enums\ReviewStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('municipal_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_plan_id')->constrained('business_plans')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default(ReviewStatus::Submitted->value);
            $table->text('comments')->nullable();
            $table->text('recommendations')->nullable();
            $table->boolean('disclaimer_acknowledged')->default(true);
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'reviewer_id']);
            $table->index(['business_plan_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('municipal_reviews');
    }
};
