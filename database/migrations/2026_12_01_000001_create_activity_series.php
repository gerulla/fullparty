<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('activity_type_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('organized_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('organized_by_character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->json('run_settings');
            $table->string('frequency', 16);
            $table->string('timezone');
            $table->timestamp('first_starts_at');
            $table->unsignedInteger('total_occurrences')->nullable();
            $table->unsignedInteger('generated_count')->default(0);
            $table->timestamp('next_starts_at')->nullable()->index();
            $table->timestamp('stop_from')->nullable();
            $table->timestamps();
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->foreignId('activity_series_id')->nullable()->constrained('activity_series')->nullOnDelete();
            $table->unsignedInteger('occurrence_number')->nullable();
            $table->unique(['activity_series_id', 'occurrence_number']);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropUnique(['activity_series_id', 'occurrence_number']);
            $table->dropConstrainedForeignId('activity_series_id');
            $table->dropColumn('occurrence_number');
        });
        Schema::dropIfExists('activity_series');
    }
};
