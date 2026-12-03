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
        Schema::create('monthly_bills', function (Blueprint $table) {
            $table->id();
            $table->string('month_year');
            $table->decimal('electricity_bill', 10, 2)->default(0.00);
            $table->decimal('gas_bill', 10, 2)->default(0.00);
            $table->decimal('wifi_bill', 10, 2)->default(0.00);
            $table->decimal('bua_bill', 10, 2)->default(0.00);
            $table->decimal('other_fixed', 10, 2)->default(0.00);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monthly_bills');
    }
};
