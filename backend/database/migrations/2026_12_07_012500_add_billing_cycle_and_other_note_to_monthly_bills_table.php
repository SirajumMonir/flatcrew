<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_bills', function (Blueprint $table) {
            if (!Schema::hasColumn('monthly_bills', 'start_date')) {
                $table->date('start_date')->nullable()->after('month_year');
            }
            if (!Schema::hasColumn('monthly_bills', 'end_date')) {
                $table->date('end_date')->nullable()->after('start_date');
            }
            if (!Schema::hasColumn('monthly_bills', 'other_note')) {
                $table->string('other_note', 120)->nullable()->after('other_fixed');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monthly_bills', function (Blueprint $table) {
            $cols = array_filter(['start_date', 'end_date', 'other_note'], fn ($c) => Schema::hasColumn('monthly_bills', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

