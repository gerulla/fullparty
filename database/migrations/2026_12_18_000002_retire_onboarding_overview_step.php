<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_onboarding_states')
            ->whereNull('completed_at')
            ->where('current_step', 'overview')
            ->update(['current_step' => 'next']);
    }

    public function down(): void
    {
        // The previous flow also accepts "next". Keep each user's progress.
    }
};
