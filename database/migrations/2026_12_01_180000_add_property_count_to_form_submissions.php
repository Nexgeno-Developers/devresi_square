<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Approximate number of properties" on the Book a demo form.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('form_submissions') && ! Schema::hasColumn('form_submissions', 'property_count')) {
            Schema::table('form_submissions', function (Blueprint $table) {
                $table->string('property_count', 20)->nullable()->after('user_role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('form_submissions') && Schema::hasColumn('form_submissions', 'property_count')) {
            Schema::table('form_submissions', function (Blueprint $table) {
                $table->dropColumn('property_count');
            });
        }
    }
};
