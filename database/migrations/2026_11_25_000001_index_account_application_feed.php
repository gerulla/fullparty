<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX account_application_feed_idx ON activity_applications
            (user_id, (COALESCE(submitted_at, created_at, '1970-01-01 00:00:00')) DESC, id DESC)");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX account_application_feed_idx');
    }
};
