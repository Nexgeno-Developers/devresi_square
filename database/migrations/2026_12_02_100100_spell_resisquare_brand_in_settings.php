<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The public site name and meta text must read "ResiSquare", never "Resisquare". */
return new class extends Migration
{
    private const TYPES = ['website_name', 'site_name', 'system_name', 'meta_title', 'meta_description', 'site_motto'];

    public function up(): void
    {
        if (! Schema::hasTable('business_settings')) {
            return;
        }

        // Compared in PHP so the match is case-sensitive whatever the column collation.
        DB::table('business_settings')->whereIn('type', self::TYPES)->get(['id', 'value'])
            ->filter(fn ($row) => str_contains((string) $row->value, 'Resisquare'))
            ->each(fn ($row) => DB::table('business_settings')->where('id', $row->id)
                ->update(['value' => str_replace('Resisquare', 'ResiSquare', $row->value)]));

        Cache::forget('business_settings');
    }

    public function down(): void
    {
        // Spelling fix only: nothing to undo.
    }
};
