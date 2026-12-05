<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            // যদি body কলামটি না থাকে তবে সেটি যোগ করবে
            if (!Schema::hasColumn('messages', 'body')) {
                $table->text('body')->nullable()->after('user_id');
            }
            // যদি media_url কলামটি না থাকে তবে সেটি যোগ করবে
            if (!Schema::hasColumn('messages', 'media_url')) {
                $table->string('media_url')->nullable()->after('body');
            }
            // যদি media_type কলামটি না থাকে তবে সেটি যোগ করবে
            if (!Schema::hasColumn('messages', 'media_type')) {
                $table->string('media_type')->default('text')->after('media_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['body', 'media_url', 'media_type']);
        });
    }
};