<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->json('platforms')->nullable());

        DB::table('user_onboarding_states')->whereNull('completed_at')
            ->whereIn('current_step', ['discord', 'discord_warning', 'notifications', 'next'])
            ->update(['current_step' => 'profile']);
    }

    public function down(): void
    {
        DB::table('user_onboarding_states')->whereNull('completed_at')
            ->whereIn('current_step', ['profile', 'platforms', 'email', 'overview', 'next'])
            ->update(['current_step' => 'welcome']);
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('platforms'));
    }
};
