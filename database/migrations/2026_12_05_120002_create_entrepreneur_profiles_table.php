<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entrepreneur_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('phone', 30)->nullable();
            $table->string('barangay', 100)->nullable()->index();
            $table->string('address_details', 255)->nullable();
            $table->json('skills')->nullable();
            $table->json('interests')->nullable();
            $table->text('business_experience')->nullable();
            $table->decimal('available_capital', 14, 2)->nullable();
            $table->string('education_level', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entrepreneur_profiles');
    }
};
