<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('mode', 16)->default('development');
            $table->timestamp('production_activated_at')->nullable();
            $table->json('scopes');
            $table->char('dev_key_hash', 64)->nullable()->unique();
            $table->char('prod_key_hash', 64)->nullable()->unique();
            $table->timestamps();
            $table->index(['group_id', 'mode']);
        });

        Schema::create('group_integration_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_integration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('granted');
            $table->timestamp('decided_at');
            $table->string('wording_version', 32);
            $table->timestamps();
            $table->unique(['group_integration_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_integration_consents');
        Schema::dropIfExists('group_integrations');
    }
};
