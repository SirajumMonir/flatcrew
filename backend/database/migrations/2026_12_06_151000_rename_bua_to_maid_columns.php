<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('monthly_bills') && Schema::hasColumn('monthly_bills', 'bua_bill') && !Schema::hasColumn('monthly_bills', 'maid_bill')) {
            Schema::table('monthly_bills', function (Blueprint $table) {
                $table->renameColumn('bua_bill', 'maid_bill');
            });
        }

        if (Schema::hasTable('mess_settings') && Schema::hasColumn('mess_settings', 'cooking_type')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE mess_settings MODIFY COLUMN cooking_type ENUM('bua', 'maid', 'self') NOT NULL DEFAULT 'maid'");
                DB::table('mess_settings')->where('cooking_type', 'bua')->update(['cooking_type' => 'maid']);
                DB::statement("ALTER TABLE mess_settings MODIFY COLUMN cooking_type ENUM('maid', 'self') NOT NULL DEFAULT 'maid'");
            } else {
                Schema::table('mess_settings', function (Blueprint $table) {
                    $table->string('cooking_type')->default('maid')->change();
                });
                DB::table('mess_settings')->where('cooking_type', 'bua')->update(['cooking_type' => 'maid']);
                Schema::table('mess_settings', function (Blueprint $table) {
                    $table->enum('cooking_type', ['maid', 'self'])->default('maid')->change();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('monthly_bills') && Schema::hasColumn('monthly_bills', 'maid_bill') && !Schema::hasColumn('monthly_bills', 'bua_bill')) {
            Schema::table('monthly_bills', function (Blueprint $table) {
                $table->renameColumn('maid_bill', 'bua_bill');
            });
        }

        if (Schema::hasTable('mess_settings') && Schema::hasColumn('mess_settings', 'cooking_type')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE mess_settings MODIFY COLUMN cooking_type ENUM('bua', 'maid', 'self') NOT NULL DEFAULT 'bua'");
                DB::table('mess_settings')->where('cooking_type', 'maid')->update(['cooking_type' => 'bua']);
                DB::statement("ALTER TABLE mess_settings MODIFY COLUMN cooking_type ENUM('bua', 'self') NOT NULL DEFAULT 'bua'");
            } else {
                Schema::table('mess_settings', function (Blueprint $table) {
                    $table->string('cooking_type')->default('bua')->change();
                });
                DB::table('mess_settings')->where('cooking_type', 'maid')->update(['cooking_type' => 'bua']);
                Schema::table('mess_settings', function (Blueprint $table) {
                    $table->enum('cooking_type', ['bua', 'self'])->default('bua')->change();
                });
            }
        }
    }
};

