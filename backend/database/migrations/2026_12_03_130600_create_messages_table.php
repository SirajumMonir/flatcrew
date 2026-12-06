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
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->text('body')->nullable(); // message_text এর বদলে body করা হলো
            $table->string('media_url')->nullable();
            // audio এবং gif দুটোই ENUM লিস্টে যুক্ত করা হলো
            $table->enum('media_type', ['text', 'image', 'gif', 'video', 'audio'])->default('text');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};