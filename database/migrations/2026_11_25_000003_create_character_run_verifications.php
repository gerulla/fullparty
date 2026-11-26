<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->unsignedInteger('verification_generation')->default(0);
            $table->unsignedTinyInteger('qualifying_run_count')->default(0);
        });

        Schema::create('character_run_verifications', function (Blueprint $table) {
            $table->id();
            // Retain earned attendance when a group removes its run history.
            $table->unsignedBigInteger('activity_id');
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('generation');
            $table->timestamp('attended_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('evidence')->nullable();
            $table->string('status', 12)->default('invalid');
            $table->timestamp('pending_until')->nullable()->index();
            $table->unique(['activity_id', 'character_id']);
            $table->index(['user_id', 'activity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_run_verifications');
        Schema::table('characters', fn (Blueprint $table) => $table->dropColumn(['verification_generation', 'qualifying_run_count']));
    }
};
