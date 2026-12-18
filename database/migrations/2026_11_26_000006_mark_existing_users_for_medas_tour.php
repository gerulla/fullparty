<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('medas_tour_pending')->default(false));

        // The rollout defines the audience. Later registrations get the regular welcome tour.
        DB::table('users')->update(['medas_tour_pending' => true]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('medas_tour_pending'));
    }
};
