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
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->constrained()->restrictOnDelete();
            $table->string('slug')->unique();
            $table->string('status')->default('draft')->index();
            $table->string('groom_name');
            $table->string('groom_nickname')->nullable();
            $table->string('groom_parents')->nullable();
            $table->string('bride_name');
            $table->string('bride_nickname')->nullable();
            $table->string('bride_parents')->nullable();
            $table->text('couple_story_intro')->nullable();
            $table->json('gift_info')->nullable();
            $table->boolean('music_enabled')->default(false);
            $table->string('music_url')->nullable();
            $table->boolean('wishes_auto_approve')->default(true);
            $table->timestamp('last_autosaved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
