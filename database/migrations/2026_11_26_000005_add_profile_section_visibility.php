<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('show_profile_achievements')->default(true);
            $table->boolean('show_profile_groups')->default(true);
            $table->boolean('show_profile_activity')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['show_profile_achievements', 'show_profile_groups', 'show_profile_activity']));
    }
};
