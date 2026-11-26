<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_reports', fn (Blueprint $table) => $table->index(['reporter_id', 'id'], 'account_report_feed_idx'));
    }

    public function down(): void
    {
        Schema::table('content_reports', fn (Blueprint $table) => $table->dropIndex('account_report_feed_idx'));
    }
};
