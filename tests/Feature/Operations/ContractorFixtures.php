<?php

namespace Tests\Feature\Operations;

use App\Models\Account;
use App\Models\ContractorDocument;
use App\Models\ContractorProfile;
use App\Models\ContractorTrade;
use App\Models\PostcodeLocation;
use App\Models\Property;
use App\Models\RepairCategory;
use App\Models\RepairIssue;
use App\Models\RepairJobOffer;
use App\Models\Tenancy;
use App\Models\User;
use App\Services\Saas\PortalAccessService;
use App\Support\PostcodeGeo;

/**
 * Lets, repairs and approved marketplace contractors shared by the Part 5 and Part 6 operations tests.
 * Needs OperationFixtures.
 */
trait ContractorFixtures
{
    /**
     * A landlord with one let property in Manchester and its tenant.
     *
     * @return array{0: User, 1: Account, 2: Property, 3: Tenancy, 4: User}
     */
    protected function letWithTenant(): array
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner, ['city' => 'Manchester', 'postcode' => 'M1 2AB']);
        $tenancy = Tenancy::create([
            'account_id' => $account->id, 'property_id' => $property->id, 'status' => 'Active', 'move_in' => '2026-08-01',
            'rent' => 1000, 'deposit' => 1000, 'frequency' => 'Monthly', 'rent_due_day' => 1, 'term_months' => 12,
        ]);
        $tenant = $this->makeUser('Tenant');
        app(PortalAccessService::class)->inviteTenant($account, $property, $tenant, $tenancy, $owner);

        return [$owner, $account, $property, $tenancy, $tenant];
    }

    protected function category(): RepairCategory
    {
        return RepairCategory::create(['name' => 'Plumbing '.uniqid(), 'level' => 0, 'description' => 'Ops', 'status' => 0]);
    }

    protected function repair(Account $account, Property $property, User $tenant, array $overrides = []): RepairIssue
    {
        return RepairIssue::create($overrides + [
            'account_id' => $account->id,
            'property_id' => $property->id,
            'repair_category_id' => $this->category()->id,
            'repair_navigation' => json_encode(['area' => 'kitchen']),
            'description' => 'Leaking tap under the sink',
            'tenant_id' => $tenant->id,
            'tenant_availability' => now()->addDay()->setTime(9, 0),
            'access_details' => 'Key in the lockbox',
            'priority' => 'medium',
            'status' => 'Pending',
            'sub_status' => 'Pending',
            'reference_number' => 'REP-'.uniqid(),
        ]);
    }

    protected function pin(string $postcode, float $lat, float $lng): void
    {
        PostcodeLocation::query()->updateOrCreate(['postcode' => PostcodeGeo::normalise($postcode)], ['latitude' => $lat, 'longitude' => $lng]);
    }

    /** An approved marketplace contractor near M1, with bank details for invoices. */
    protected function contractor(string $label = 'Ada', array $trades = ['plumbing', 'general']): User
    {
        $user = User::create([
            'name' => $label.' Contractor', 'email' => strtolower($label).'-'.uniqid().'@resisquare.test', 'phone' => '07123456789',
            'password' => bcrypt('Password123!'), 'status' => 1, 'can_login' => 1,
        ]);
        $user->assignRole('Contractor');
        $profile = ContractorProfile::create([
            'user_id' => $user->id, 'trading_type' => 'sole_trader', 'legal_name' => $label.' Plumbing', 'vat_registered' => false,
            'cis_status' => 'unverified', 'employs_staff' => false, 'postcode' => 'M1 1AA', 'latitude' => 53.4808, 'longitude' => -2.2426,
            'coverage_radius_miles' => 15, 'phone' => '07123456789', 'trades' => $trades,
            'bank_account_name' => $label.' Plumbing', 'bank_sort_code' => '112233', 'bank_account_number' => '12345678', 'bank_name' => 'Test Bank',
            'approval_status' => ContractorProfile::APPROVED, 'terms_accepted_at' => now(), 'marketplace_accepted_at' => now(),
            'marketplace_terms_version' => config('contractor_marketplace.marketplace_terms_version'), 'marketplace_commission_percent' => 0,
        ]);
        foreach ($trades as $trade) {
            ContractorTrade::create(['contractor_profile_id' => $profile->id, 'trade' => $trade, 'status' => ContractorTrade::APPROVED]);
        }
        if (in_array('gas', $trades, true)) {
            ContractorDocument::create([
                'contractor_profile_id' => $profile->id, 'type' => 'gas_safe', 'status' => ContractorDocument::APPROVED,
                'reference' => '123456', 'expires_at' => now()->addYear(), 'submitted_at' => now(),
            ]);
        }
        foreach (['photo_id', 'public_liability'] as $type) {
            ContractorDocument::create([
                'contractor_profile_id' => $profile->id, 'type' => $type, 'status' => ContractorDocument::APPROVED, 'disk' => 'local',
                'path' => 'contractor-documents/test/'.$type.'.bin', 'original_name' => $type.'.pdf',
                'cover_amount' => $type === 'public_liability' ? 2000000 : null, 'expires_at' => $type === 'public_liability' ? now()->addYear() : null,
                'submitted_at' => now(),
            ]);
        }

        return $user->fresh();
    }

    protected function offerFor(RepairIssue $repair, User $contractor): RepairJobOffer
    {
        return RepairJobOffer::query()->where('repair_issue_id', $repair->id)->where('contractor_user_id', $contractor->id)->firstOrFail();
    }
}
