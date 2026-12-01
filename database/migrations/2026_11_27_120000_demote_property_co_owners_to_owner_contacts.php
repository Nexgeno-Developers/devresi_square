<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Co-owners invited to a property were saved as workspace owners (account_users.member_type = 'owner'),
 * which let a view-only co-owner manage the whole account. They become owner contacts: portal users
 * limited to the properties they were given.
 *
 * Only memberships that are not the account's owner and that came from a property invite (an
 * 'owner' property_participants row) are changed. The account owner and anyone else is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('account_users as au')
            ->join('accounts as a', 'a.id', '=', 'au.account_id')
            ->where('au.member_type', 'owner')
            ->whereColumn('au.user_id', '!=', 'a.owner_user_id')
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('property_participants as pp')
                ->whereColumn('pp.account_id', 'au.account_id')
                ->whereColumn('pp.user_id', 'au.user_id')
                ->where('pp.participant_type', 'owner'))
            ->get(['au.id', 'au.account_id', 'au.user_id']);

        foreach ($rows as $row) {
            DB::table('account_users')->where('id', $row->id)->update(['member_type' => 'owner_contact', 'updated_at' => now()]);
        }

        if ($rows->isNotEmpty()) {
            Log::warning('Co-owners demoted from workspace owner to owner contact', [
                'account_user_ids' => $rows->pluck('id')->all(),
            ]);
        }
    }

    public function down(): void
    {
        // Not reversed: restoring workspace-owner access for these people would reopen the hole.
    }
};
