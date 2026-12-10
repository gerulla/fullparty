<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_squads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('normalized_name');
            $table->unique(['activity_id', 'normalized_name']);
        });

        // Add the reference inline so SQLite keeps the partial indexes for withdrawn applications.
        DB::statement('ALTER TABLE activity_applications ADD COLUMN squad_id BIGINT NULL REFERENCES activity_squads(id) ON DELETE SET NULL');
        Schema::table('activity_applications', function (Blueprint $table) {
            $table->index('squad_id');
        });
    }

    public function down(): void
    {
        Schema::table('activity_applications', function (Blueprint $table) {
            $table->dropIndex(['squad_id']);
        });
        DB::statement('ALTER TABLE activity_applications DROP COLUMN squad_id');
        Schema::dropIfExists('activity_squads');
    }
};
