<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 14)->unique();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
        // Adding the reference inline preserves the existing partial unique indexes on SQLite.
        DB::statement('ALTER TABLE activity_applications ADD COLUMN guest_account_id BIGINT NULL REFERENCES guest_accounts(id) ON DELETE SET NULL');
        Schema::table('activity_applications', function (Blueprint $table) {
            $table->index(['guest_account_id', 'activity_id']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_applications', function (Blueprint $table) {
            $table->dropIndex(['guest_account_id', 'activity_id']);
        });
        DB::statement('ALTER TABLE activity_applications DROP COLUMN guest_account_id');
        Schema::dropIfExists('guest_accounts');
    }
};
