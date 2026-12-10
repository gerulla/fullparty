<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->text('external_signup_url')->nullable();
            $table->text('external_roster_url')->nullable();
            $table->text('external_roster_message')->nullable();
            $table->string('external_roster_image_path')->nullable();
        });
        Schema::create('activity_followers', function (Blueprint $table) {
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['activity_id', 'user_id']);
            $table->index(['user_id', 'activity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_followers');
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn([
            'external_signup_url', 'external_roster_url', 'external_roster_message', 'external_roster_image_path',
        ]));
    }
};
