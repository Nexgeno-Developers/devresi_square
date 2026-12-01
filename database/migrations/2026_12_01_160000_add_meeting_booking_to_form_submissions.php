<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('form_submissions') || Schema::hasColumn('form_submissions', 'meeting_booked_at')) {
            return;
        }

        Schema::table('form_submissions', function (Blueprint $table) {
            $table->timestamp('meeting_booked_at')->nullable();
            $table->string('calendly_event_uri')->nullable();
            $table->string('calendly_invitee_uri')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('form_submissions') && Schema::hasColumn('form_submissions', 'meeting_booked_at')) {
            Schema::table('form_submissions', function (Blueprint $table) {
                $table->dropColumn(['meeting_booked_at', 'calendly_event_uri', 'calendly_invitee_uri']);
            });
        }
    }
};
