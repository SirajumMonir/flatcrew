<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flats', function (Blueprint $table) {
            if (!Schema::hasColumn('flats', 'billing_start_date')) {
                $table->date('billing_start_date')->nullable()->after('created_by');
            }
            if (!Schema::hasColumn('flats', 'billing_end_date')) {
                $table->date('billing_end_date')->nullable()->after('billing_start_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('flats', function (Blueprint $table) {
            $cols = array_filter(['billing_start_date', 'billing_end_date'], fn ($c) => Schema::hasColumn('flats', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
