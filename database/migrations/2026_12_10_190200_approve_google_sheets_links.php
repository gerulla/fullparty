<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $globalSites = DB::table('approved_application_sites')->whereNull('group_id');
            $rule = ['host' => 'docs.google.com', 'path' => '/spreadsheets'];
            if (DB::table('approved_application_urls')->where($rule)
                ->whereIn('site_id', (clone $globalSites)->select('id'))->exists()) {
                return;
            }

            $siteId = $globalSites->where('label', 'Google Sheets')->orderBy('id')->value('id')
                ?? DB::table('approved_application_sites')->insertGetId([
                    'label' => 'Google Sheets', 'created_at' => now(), 'updated_at' => now(),
                ]);
            DB::table('approved_application_urls')->insert(['site_id' => $siteId] + $rule);
        });
    }

    public function down(): void
    {
        // Administrators may have edited the approval since this migration ran.
    }
};
