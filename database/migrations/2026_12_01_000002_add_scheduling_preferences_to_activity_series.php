<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_series', function (Blueprint $table) {
            $table->unsignedSmallInteger('scheduled_ahead')->nullable();
            $table->boolean('auto_schedule')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('activity_series', function (Blueprint $table) {
            $table->dropColumn(['scheduled_ahead', 'auto_schedule']);
        });
    }
};
