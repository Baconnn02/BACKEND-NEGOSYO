<?php

use App\Enums\TrainingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 180);
            $table->text('description');
            $table->string('trainer_name', 140)->nullable();
            $table->string('location', 180);
            $table->dateTime('schedule_start');
            $table->dateTime('schedule_end');
            $table->unsignedInteger('capacity')->default(30);
            $table->string('status', 32)->default(TrainingStatus::Published->value);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'schedule_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_programs');
    }
};
