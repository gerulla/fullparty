<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', fn (Blueprint $table) => $table->json('joining_instructions')->nullable());
        Schema::table('groups', fn (Blueprint $table) => $table->json('default_joining_instructions')->nullable());
    }

    public function down(): void
    {
        Schema::table('groups', fn (Blueprint $table) => $table->dropColumn('default_joining_instructions'));
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('joining_instructions'));
    }
};
