<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_integrations', function (Blueprint $table) {
            $table->uuid('public_id')->nullable();
        });

        DB::table('group_integrations')->whereNull('public_id')->select('id')->eachById(function (object $integration) {
            DB::table('group_integrations')->where('id', $integration->id)->update(['public_id' => (string) Str::uuid()]);
        });

        Schema::table('group_integrations', function (Blueprint $table) {
            $table->uuid('public_id')->change();
            $table->unique('public_id');
        });
    }

    public function down(): void
    {
        Schema::table('group_integrations', function (Blueprint $table) {
            $table->dropUnique(['public_id']);
            $table->dropColumn('public_id');
        });
    }
};
