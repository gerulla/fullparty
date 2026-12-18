<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('scheduled_runs', 'archived_scheduled_runs');
    }

    public function down(): void
    {
        Schema::rename('archived_scheduled_runs', 'scheduled_runs');
    }
};
