<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Anything else you'd like to tell us?" on the early-access form. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('form_submissions') && ! Schema::hasColumn('form_submissions', 'message')) {
            Schema::table('form_submissions', function (Blueprint $table) {
                $table->text('message')->nullable()->after('property_count');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('form_submissions') && Schema::hasColumn('form_submissions', 'message')) {
            Schema::table('form_submissions', function (Blueprint $table) {
                $table->dropColumn('message');
            });
        }
    }
};
