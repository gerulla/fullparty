<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phantom_compositions', function (Blueprint $table): void {
            $table->json('editor_layout')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('phantom_compositions', function (Blueprint $table): void {
            $table->dropColumn('editor_layout');
        });
    }
};
