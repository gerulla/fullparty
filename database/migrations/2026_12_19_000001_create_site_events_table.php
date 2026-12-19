<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_events', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('page_key', 100)->nullable();
            $table->json('translations');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->string('group_mode', 20);
            $table->json('group_ids');
            $table->boolean('public_only');
            $table->boolean('allow_external');
            $table->boolean('require_tag');
            $table->json('activity_type_ids');
            $table->json('tracking_sets');
            $table->json('images');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_events');
    }
};
