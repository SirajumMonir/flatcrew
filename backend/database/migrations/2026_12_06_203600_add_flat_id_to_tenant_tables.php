<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'users',
            'mess_settings',
            'meals',
            'deposits',
            'bazar_expenses',
            'monthly_bills',
            'messages',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'flat_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('flat_id')->nullable()->after('id')->constrained('flats')->cascadeOnDelete();
                });
            }
        }

        // Backfill any pre-existing single-tenant data into a default flat
        $hasOrphanRows = false;
        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && DB::table($tableName)->whereNull('flat_id')->exists()) {
                $hasOrphanRows = true;
                break;
            }
        }

        if ($hasOrphanRows) {
            $firstManagerId = DB::table('users')->where('role', 'manager')->value('id')
                ?? DB::table('users')->value('id');
            $flatName = DB::table('mess_settings')->value('flat_name') ?: 'FlatCrew Alpha';

            $existingFlatId = DB::table('flats')->where('flat_code', 'FC-0001')->value('id');
            if (!$existingFlatId) {
                $existingFlatId = DB::table('flats')->insertGetId([
                    'name' => $flatName,
                    'flat_code' => 'FC-0001',
                    'created_by' => $firstManagerId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($tables as $tableName) {
                if (Schema::hasTable($tableName)) {
                    DB::table($tableName)->whereNull('flat_id')->update(['flat_id' => $existingFlatId]);
                }
            }
        }

        // Add tenant scalability indexes
        Schema::table('users', fn (Blueprint $t) => $t->index(['flat_id', 'status'], 'users_flat_status_idx'));
        Schema::table('mess_settings', fn (Blueprint $t) => $t->unique('flat_id', 'mess_settings_flat_unique'));
        Schema::table('meals', fn (Blueprint $t) => $t->index(['flat_id', 'date'], 'meals_flat_date_idx'));
        Schema::table('deposits', fn (Blueprint $t) => $t->index(['flat_id', 'date'], 'deposits_flat_date_idx'));
        Schema::table('bazar_expenses', fn (Blueprint $t) => $t->index(['flat_id', 'date'], 'expenses_flat_date_idx'));
        Schema::table('monthly_bills', fn (Blueprint $t) => $t->unique(['flat_id', 'month_year'], 'bills_flat_month_unique'));
        Schema::table('messages', function (Blueprint $t) {
            $t->index(['flat_id', 'created_at'], 'messages_flat_created_idx');
            $t->index(['flat_id', 'is_pinned'], 'messages_flat_pinned_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $t) {
            $t->dropIndex('messages_flat_created_idx');
            $t->dropIndex('messages_flat_pinned_idx');
        });
        Schema::table('monthly_bills', fn (Blueprint $t) => $t->dropUnique('bills_flat_month_unique'));
        Schema::table('bazar_expenses', fn (Blueprint $t) => $t->dropIndex('expenses_flat_date_idx'));
        Schema::table('deposits', fn (Blueprint $t) => $t->dropIndex('deposits_flat_date_idx'));
        Schema::table('meals', fn (Blueprint $t) => $t->dropIndex('meals_flat_date_idx'));
        Schema::table('mess_settings', fn (Blueprint $t) => $t->dropUnique('mess_settings_flat_unique'));
        Schema::table('users', fn (Blueprint $t) => $t->dropIndex('users_flat_status_idx'));

        foreach (['messages', 'monthly_bills', 'bazar_expenses', 'deposits', 'meals', 'mess_settings', 'users'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'flat_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('flat_id');
                });
            }
        }
    }
};

