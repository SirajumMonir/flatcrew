<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flat_id')->constrained('flats')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('date');
            $table->enum('meal_slot', ['morning_meal', 'noon_meal', 'night_meal']);
            $table->boolean('requested_state');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['flat_id', 'status', 'date'], 'meal_requests_flat_status_date_idx');
            $table->index(['user_id', 'date'], 'meal_requests_user_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_requests');
    }
};

