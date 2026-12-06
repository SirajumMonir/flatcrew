<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meals', function (Blueprint $table) {
            $table->boolean('morning_meal')->default(false)->change();
            $table->boolean('noon_meal')->default(false)->change();
            $table->boolean('night_meal')->default(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('meals', function (Blueprint $table) {
            $table->boolean('morning_meal')->default(true)->change();
            $table->boolean('noon_meal')->default(true)->change();
            $table->boolean('night_meal')->default(true)->change();
        });
    }
};

