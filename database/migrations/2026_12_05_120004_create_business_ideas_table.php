<?php

use App\Enums\IdeaStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_ideas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('business_categories')->restrictOnDelete();
            $table->string('business_name', 160);
            $table->text('description');
            $table->text('products_services');
            $table->string('proposed_location', 180);
            $table->decimal('estimated_capital', 14, 2);
            $table->text('target_customers');
            $table->text('business_goals');
            $table->string('status', 32)->default(IdeaStatus::Draft->value);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['category_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_ideas');
    }
};
