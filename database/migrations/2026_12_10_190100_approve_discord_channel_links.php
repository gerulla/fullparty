<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $globalSites = DB::table('approved_application_sites')->whereNull('group_id');
            $rule = ['host' => 'discord.com', 'path' => '/channels'];
            if (DB::table('approved_application_urls')->where($rule)
                ->whereIn('site_id', (clone $globalSites)->select('id'))->exists()) {
                return;
            }

            $siteId = $globalSites->where('label', 'Discord')->orderBy('id')->value('id')
                ?? DB::table('approved_application_sites')->insertGetId([
                    'label' => 'Discord', 'created_at' => now(), 'updated_at' => now(),
                ]);
            DB::table('approved_application_urls')->insert(['site_id' => $siteId] + $rule);
        });
    }

    public function down(): void
    {
        // This is editable admin data. Preserve existing entries and any subsequent edits.
    }
};
