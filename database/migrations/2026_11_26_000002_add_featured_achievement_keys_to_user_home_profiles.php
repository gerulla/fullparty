<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_home_profiles', fn (Blueprint $table) => $table->json('featured_achievement_keys')->nullable());
    }

    public function down(): void
    {
        Schema::table('user_home_profiles', fn (Blueprint $table) => $table->dropColumn('featured_achievement_keys'));
    }
};
