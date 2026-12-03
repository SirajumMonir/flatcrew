<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mess_settings', function (Blueprint $table) {
            $table->id();
            $table->string('flat_name')->default('FlatCrew');
            $table->enum('mess_mode', ['normal', 'ramadan'])->default('normal');
            $table->enum('cooking_type', ['bua', 'self'])->default('bua');
            $table->boolean('has_breakfast')->default(true);
            $table->decimal('breakfast_weight', 3, 2)->default(1.00);
            $table->integer('min_monthly_meals')->default(0);
            $table->time('meal_cutoff_time')->default('21:00:00');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mess_settings');
    }
};
