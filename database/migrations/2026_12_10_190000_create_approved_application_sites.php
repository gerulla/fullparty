<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approved_application_sites', function (Blueprint $table) {
            $table->id();
            $table->string('label', 80);
            $table->foreignId('group_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('approved_application_urls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('approved_application_sites')->cascadeOnDelete();
            $table->string('host', 253)->index();
            $table->string('path', 512);
            $table->unique(['site_id', 'host', 'path']);
        });
        $id = DB::table('approved_application_sites')->insertGetId(['label' => 'Google Forms', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('approved_application_urls')->insert([
            ['site_id' => $id, 'host' => 'forms.gle', 'path' => '/'],
            ['site_id' => $id, 'host' => 'docs.google.com', 'path' => '/forms'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('approved_application_urls');
        Schema::dropIfExists('approved_application_sites');
    }
};
