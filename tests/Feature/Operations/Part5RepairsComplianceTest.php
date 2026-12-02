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
use App\Services\Contractors\RepairJobPaymentService;
use App\Services\Saas\PortalAccessService;
use App\Services\SendSmsService;
use App\Support\PostcodeGeo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 5: repairs, the contractor job a landlord sends and pays, tenant visit
 * confirmations, compliance records and bookings, work orders and the Resisquare repair desk.
 * See docs/qa/ops-data-part5-repairs-compliance.md.
 */
class Part5RepairsComplianceTest extends TestCase
{
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part5';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->spy(SendSmsService::class);
        config(['contractor_marketplace.geocode.enabled' => false]);
        $this->seedRoles();
        Role::findOrCreate('Contractor', 'web');
        $this->pin('M1 1AA', 53.4808, -2.2426);
        $this->pin('M1 2AB', 53.4795, -2.2440);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * A landlord with one let property in Manchester and its tenant.
     *
     * @return array{0: User, 1: Account, 2: Property, 3: Tenancy, 4: User}
     */
    private function letWithTenant(): array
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

    private function category(): RepairCategory
    {
        return RepairCategory::create(['name' => 'Plumbing '.uniqid(), 'level' => 0, 'description' => 'Ops', 'status' => 0]);
    }

    private function repair(Account $account, Property $property, User $tenant, array $overrides = []): RepairIssue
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

    private function pin(string $postcode, float $lat, float $lng): void
    {
        PostcodeLocation::query()->updateOrCreate(['postcode' => PostcodeGeo::normalise($postcode)], ['latitude' => $lat, 'longitude' => $lng]);
    }

    /** An approved marketplace contractor near M1, with bank details for invoices. */
    private function contractor(string $label = 'Ada', array $trades = ['plumbing', 'general']): User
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

    private function offerFor(RepairIssue $repair, User $contractor): RepairJobOffer
    {
        return RepairJobOffer::query()->where('repair_issue_id', $repair->id)->where('contractor_user_id', $contractor->id)->firstOrFail();
    }

    // ------------------------------------------------------------------ repairs

    public function test_raising_editing_closing_and_deleting_repairs(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner');
        $editor = $this->portalUser($account, $property, 'owner', 'edit');
        $category = $this->category();

        [$tenantRaise, $changes] = $this->operation('Tenant reports a repair with a photo', 'tenant', fn () => $this->as($tenant, $account)->post(route('tenant.maintenance.store'), [
            'property_id' => $property->id, 'description' => 'Kitchen tap leaking onto the floor.', 'priority' => 'high',
            'photo' => UploadedFile::fake()->image('leak.jpg', 640, 480),
        ]));
        $tenantRaise->assertRedirect(route('tenant.maintenance'));
        $reported = RepairIssue::query()->where('account_id', $account->id)->where('description', 'Kitchen tap leaking onto the floor.')->firstOrFail();
        $this->assertSame((int) $tenant->id, (int) $reported->tenant_id);
        $this->assertChanges(['notification_logs' => '+8', 'notifications' => '+4', 'repair_issues' => '+1', 'repair_photos' => '+1', 'uploads' => '+1'], $changes);

        $notTheirs = $this->property($account, $owner);
        [$foreign, $changes] = $this->operation('Tenant reports a repair on a property that is not theirs', 'tenant', fn () => $this->as($tenant, $account)->post(route('tenant.maintenance.store'), [
            'property_id' => $notTheirs->id, 'description' => 'Not my flat', 'priority' => 'low',
        ]));
        $this->assertContains($foreign->getStatusCode(), [302, 403, 404]);
        $this->assertFalse(RepairIssue::query()->where('description', 'Not my flat')->exists());
        $this->assertNoDataChanged($changes);

        $raisePayload = fn (array $extra = []) => $extra + [
            'property_id' => $property->id, 'repair_category_id' => $category->id,
            'repair_navigation' => json_encode(['level_1' => (string) $category->id]),
            'description' => 'Bathroom fan is stuck.', 'priority' => 'high', 'tenant_id' => $tenant->id,
        ];

        [$raise, $changes] = $this->operation('Landlord raises a repair', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.store'), $raisePayload()));
        $raise->assertRedirect();
        $raised = RepairIssue::query()->where('account_id', $account->id)->where('description', 'Bathroom fan is stuck.')->firstOrFail();
        $this->assertChanges(['notification_logs' => '+8', 'notifications' => '+4', 'repair_issues' => '+1'], $changes);

        [$crossRaise, $changes] = $this->operation("Another landlord raises a repair on this landlord's property", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.property_repairs.store'), $raisePayload(['description' => 'Cross raise'])));
        $this->assertContains($crossRaise->getStatusCode(), [302, 403, 404]);
        $this->assertFalse(RepairIssue::query()->where('description', 'Cross raise')->exists(), 'Another account must not raise repairs on this property.');
        $this->assertNoDataChanged($changes);

        $close = fn (User $user, Account $as) => $this->as($user, $as)->post(route('admin.property_repairs.close', $raised));
        $delete = fn (User $user, Account $as, RepairIssue $repair) => $this->as($user, $as)->delete(route('admin.property_repairs.delete', $repair->id));

        foreach ([
            ['View-only co-owner closes a repair', 'portal co-owner (view)', fn () => $close($coOwner, $account)],
            ['Tenant closes a repair', 'tenant', fn () => $close($tenant, $account)],
            ['Another landlord closes the repair', 'other landlord', fn () => $close($other, $otherAccount)],
            ['View-only co-owner deletes a repair', 'portal co-owner (view)', fn () => $delete($coOwner, $account, $raised)],
            ['Tenant deletes a repair', 'tenant', fn () => $delete($tenant, $account, $raised)],
            ['Another landlord deletes the repair', 'other landlord', fn () => $delete($other, $otherAccount, $raised)],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [302, 403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }
        $this->assertSame('Pending', $raised->fresh()->status);

        [$edited, $changes] = $this->operation('Co-owner with edit access closes a repair', 'portal co-owner (edit)', fn () => $close($editor, $account));
        $edited->assertRedirect(route('admin.property_repairs.index'));
        $this->assertSame('Closed', $raised->fresh()->status);
        $this->assertChanges(['notification_logs' => '+6', 'notifications' => '+3', 'repair_histories' => '+1', 'repair_issues' => '~1'], $changes);

        [$closeOwn, $changes] = $this->operation('Landlord closes the tenant\'s repair', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.close', $reported)));
        $closeOwn->assertRedirect(route('admin.property_repairs.index'));
        $this->assertChanges(['notification_logs' => '+6', 'notifications' => '+3', 'repair_histories' => '+1', 'repair_issues' => '~1'], $changes);

        [$destroy, $changes] = $this->operation('Landlord deletes a repair', 'landlord', fn () => $delete($owner, $account, $reported));
        $destroy->assertRedirect(route('admin.property_repairs.index'));
        $this->assertNull(RepairIssue::find($reported->id));
        $this->assertChanges(['repair_histories' => '-1', 'repair_issues' => '-1', 'repair_photos' => '-1'], $changes);
    }

    // ------------------------------------------------------------------ contractor job (landlord side)

    public function test_sending_a_job_to_contractors_and_who_may_award_it(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner');
        $repair = $this->repair($account, $property, $tenant);
        $ada = $this->contractor('Ada');
        $bob = $this->contractor('Bob');
        $send = fn (User $user, Account $as, array $ids) => $this->as($user, $as)->post(route('admin.property_repairs.job_offers.store', $repair), ['contractor_ids' => $ids, 'urgency' => 'routine']);

        foreach ([
            ['View-only co-owner sends the job to contractors', 'portal co-owner (view)', fn () => $send($coOwner, $account, [$ada->id])],
            ['Tenant sends the job to contractors', 'tenant', fn () => $send($tenant, $account, [$ada->id])],
            ['Another landlord sends the job to contractors', 'other landlord', fn () => $send($other, $otherAccount, [$ada->id])],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }

        [$sent, $changes] = $this->operation('Landlord sends the job to two contractors', 'landlord', fn () => $send($owner, $account, [$ada->id, $bob->id]));
        $sent->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+6', 'notifications' => '+3', 'repair_contractor_requests' => '+1', 'repair_job_offer_events' => '+2', 'repair_job_offers' => '+2'], $changes);
        $adaOffer = $this->offerFor($repair, $ada);
        $bobOffer = $this->offerFor($repair, $bob);
        $slot = $repair->fresh()->tenant_availability->toIso8601String();

        foreach ([[$ada, $adaOffer, 100], [$bob, $bobOffer, 120]] as [$contractor, $offer, $amount]) {
            $this->actingAs($contractor)->post(route('contractor.jobs.quote', $offer), [
                'pricing_type' => 'fixed', 'amount' => $amount, 'materials' => 'included', 'visit_slots' => [$slot],
            ])->assertSessionHas('success');
            $this->app['auth']->forgetGuards();
        }

        $accept = fn (User $user, Account $as, RepairJobOffer $offer) => $this->as($user, $as)->post(route('admin.property_repairs.job_offers.accept', $offer), ['revision' => (int) $offer->fresh()->revision]);
        foreach ([
            ['View-only co-owner accepts a quote', 'portal co-owner (view)', fn () => $accept($coOwner, $account, $adaOffer)],
            ['Tenant accepts a quote', 'tenant', fn () => $accept($tenant, $account, $adaOffer)],
            ['Another landlord accepts a quote', 'other landlord', fn () => $accept($other, $otherAccount, $adaOffer)],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }
        $this->assertNull($repair->fresh()->awarded_offer_id);

        [$message, $changes] = $this->operation('Landlord messages a contractor before awarding', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.message', $bobOffer), ['body' => 'Can you do Tuesday?']));
        $message->assertRedirect();
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_messages' => '+1'], $changes);

        [$coMessage, $changes] = $this->operation('View-only co-owner messages a contractor', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.property_repairs.job_offers.message', $bobOffer), ['body' => 'Co-owner here']));
        $this->assertContains($coMessage->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$award, $changes] = $this->operation("Landlord accepts Ada's quote", 'landlord', fn () => $accept($owner, $account, $adaOffer));
        $award->assertSessionHas('success');
        $this->assertSame($adaOffer->id, (int) $repair->fresh()->awarded_offer_id);
        $this->assertSame(RepairJobOffer::NOT_SELECTED, $bobOffer->fresh()->status);
        $this->assertChanges(['conversation_participants' => '+3', 'conversations' => '+1', 'messages' => '+1', 'notification_logs' => '+7', 'notifications' => '+7', 'repair_contractor_requests' => '~1', 'repair_issues' => '~1', 'repair_job_offer_events' => '+2', 'repair_job_offers' => '~2'], $changes);

        [$second, $changes] = $this->operation("Landlord accepts Bob's quote after Ada was awarded", 'landlord', fn () => $accept($owner, $account, $bobOffer));
        $this->assertSame($adaOffer->id, (int) $repair->fresh()->awarded_offer_id);
        $this->assertNoDataChanged($changes);

        [$cancelCo, $changes] = $this->operation('View-only co-owner cancels the awarded job', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.property_repairs.job_offers.cancel', $adaOffer), ['reason' => 'No']));
        $this->assertContains($cancelCo->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$reschedule, $changes] = $this->operation('Landlord asks to move the visit', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.reschedule', $adaOffer), [
            'slots' => [now()->addDays(4)->setTime(14, 0)->format('Y-m-d\TH:i')],
        ]));
        $reschedule->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$cancel, $changes] = $this->operation('Landlord cancels the awarded job', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.cancel', $adaOffer), ['reason' => 'Tenant fixed it']));
        $cancel->assertSessionHas('success');
        $this->assertChanges(['conversations' => '~1', 'messages' => '+1', 'notification_logs' => '+2', 'notifications' => '+1', 'repair_contractor_requests' => '~1', 'repair_issues' => '~1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);
    }

    public function test_finishing_paying_rating_and_disputing_a_job(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner');
        $repair = $this->repair($account, $property, $tenant);
        $ada = $this->contractor('Ada');
        $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.store', $repair), ['contractor_ids' => [$ada->id], 'urgency' => 'routine'])->assertSessionHas('success');
        $offer = $this->offerFor($repair, $ada);
        $this->app['auth']->forgetGuards();
        $this->actingAs($ada)->post(route('contractor.jobs.quote', $offer), [
            'pricing_type' => 'fixed', 'amount' => 100, 'materials' => 'included', 'visit_slots' => [$repair->tenant_availability->toIso8601String()],
        ])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.accept', $offer), ['revision' => 0])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        $this->actingAs($ada)->post(route('contractor.jobs.variation', $offer), ['net_amount' => 50, 'reason' => 'Corroded valve'])->assertSessionHas('success');
        $variation = $offer->fresh()->variations()->firstOrFail();
        $this->app['auth']->forgetGuards();

        [$coVariation, $changes] = $this->operation('View-only co-owner approves extra work', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.property_repairs.job_offers.variation', [$offer, $variation]), ['decision' => 'approve']));
        $this->assertContains($coVariation->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$approve, $changes] = $this->operation('Landlord approves £50 of extra work', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.variation', [$offer, $variation]), ['decision' => 'approve']));
        $approve->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_variations' => '~1'], $changes);
        $this->app['auth']->forgetGuards();

        $this->actingAs($ada)->post(route('contractor.jobs.progress', $offer), [
            'step' => 'complete', 'completion_note' => 'Replaced valve', 'photos' => [UploadedFile::fake()->image('after.jpg')],
        ])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$coComplete, $changes] = $this->operation('View-only co-owner signs the job off', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.property_repairs.job_offers.complete', $offer)));
        $this->assertContains($coComplete->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$tenantComplete, $changes] = $this->operation('Tenant signs the job off through the landlord route', 'tenant', fn () => $this->as($tenant, $account)->post(route('admin.property_repairs.job_offers.complete', $offer)));
        $this->assertContains($tenantComplete->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$complete, $changes] = $this->operation('Landlord signs the job off', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.complete', $offer)));
        $complete->assertSessionHas('success');
        $this->assertSame(RepairJobOffer::JOB_CONFIRMED, $offer->fresh()->job_status);
        $this->assertChanges(['conversations' => '~1', 'messages' => '+1', 'notification_logs' => '+2', 'notifications' => '+1', 'repair_contractor_requests' => '~1', 'repair_issues' => '~1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$rate, $changes] = $this->operation('Landlord rates the contractor', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.rate', $offer), ['rating' => 5, 'rating_comment' => 'Tidy']));
        $rate->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$rateAgain, $changes] = $this->operation('Landlord rates the same job again', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.rate', $offer), ['rating' => 1]));
        $rateAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        $this->actingAs($ada)->post(route('contractor.jobs.invoice.store', $offer))->assertRedirect();
        $this->assertNotNull($offer->fresh()->invoice);
        $this->app['auth']->forgetGuards();

        $this->mock(RepairJobPaymentService::class, fn ($mock) => $mock->shouldReceive('createCheckoutUrl')->andReturn('https://checkout.stripe.test/pay'));

        [$coPay, $changes] = $this->operation("View-only co-owner opens card payment for the contractor's invoice", 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.property_repairs.job_offers.invoice.pay', $offer)));
        $this->assertContains($coPay->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$crossPay, $changes] = $this->operation("Another landlord opens card payment for the invoice", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.property_repairs.job_offers.invoice.pay', $offer)));
        $this->assertContains($crossPay->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$pay, $changes] = $this->operation("Landlord opens card payment for the contractor's invoice", 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.invoice.pay', $offer)));
        $pay->assertRedirect('https://checkout.stripe.test/pay');
        $this->assertNoDataChanged($changes);

        [$coDispute, $changes] = $this->operation('View-only co-owner disputes the job', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.property_repairs.job_offers.dispute', $offer), ['reason' => 'Leaks again']));
        $this->assertContains($coDispute->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$dispute, $changes] = $this->operation('Landlord disputes the job', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.dispute', $offer), ['reason' => 'Leaks again']));
        $this->assertContains($dispute->getStatusCode(), [302]);
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$deleteJob, $changes] = $this->operation('Landlord deletes a repair that has an invoiced contractor job', 'landlord', fn () => $this->as($owner, $account)->delete(route('admin.property_repairs.delete', $repair->id)));
        $deleteJob->assertRedirect(route('admin.property_repairs.show', $repair->id));
        $this->assertNoDataChanged($changes, 'Deleting would cascade away the contractor invoice and job history.');
        $this->assertNotNull($offer->fresh()?->invoice);
        $this->assertNotNull(RepairIssue::find($repair->id), 'A repair with a contractor job and invoice must not be deleted.');
    }

    // ------------------------------------------------------------------ compliance records

    public function test_compliance_records(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner', 'edit');
        $gas = (int) \DB::table('compliance_types')->where('alias', 'gas')->value('id');
        $record = fn (array $extra = []) => $extra + [
            'compliance_type_id' => $gas, 'property_id' => $property->id, 'issued_date' => '2026-08-01', 'expiry_date' => '2027-08-01',
        ];

        [$store, $changes] = $this->operation('Landlord adds a gas safety record with a certificate', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.store'), $record([
            'certificate' => UploadedFile::fake()->create('gas.pdf', 50, 'application/pdf'),
        ])));
        $store->assertOk()->assertJson(['success' => true]);
        $saved = \App\Models\ComplianceRecord::query()->where('property_id', $property->id)->latest('id')->firstOrFail();
        $this->assertChanges(['compliance_records' => '+1', 'notification_logs' => '+6', 'notifications' => '+3', 'uploads' => '+1'], $changes);

        [$crossStore, $changes] = $this->operation("Another landlord adds a record, with a certificate, to this landlord's property", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.compliance.store'), $record([
            'certificate' => UploadedFile::fake()->create('cross.pdf', 50, 'application/pdf'),
        ])));
        $this->assertContains($crossStore->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes, 'A refused upload must not leave a stored certificate behind.');

        [$foreignPerson, $changes] = $this->operation('Landlord names a user from another account as responsible', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.store'), $record([
            'responsible_user_id' => $other->id,
        ])));
        $this->assertContains($foreignPerson->getStatusCode(), [302, 422]);
        $this->assertNoDataChanged($changes, 'Someone outside the account must not be made responsible (and emailed) for this property.');

        [$junk, $changes] = $this->operation('Landlord adds a record with an unexpected extra field', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.store'), $record([
            'account_id' => $otherAccount->id, 'injected_field' => 'x',
        ])));
        $junk->assertOk();
        $junkRecord = \App\Models\ComplianceRecord::query()->where('property_id', $property->id)->latest('id')->firstOrFail();
        $this->assertFalse(\DB::table('compliance_details')->where('compliance_record_id', $junkRecord->id)->whereIn('key', ['account_id', 'injected_field'])->exists(), 'Only the compliance type\'s own fields are stored as details.');
        $this->assertChanges(['compliance_records' => '+1', 'notification_logs' => '+6', 'notifications' => '+3'], $changes);

        foreach ([
            ['Co-owner (edit) adds a compliance record', 'portal co-owner (edit)', fn () => $this->as($coOwner, $account)->post(route('admin.compliance.store'), $record())],
            ['Tenant adds a compliance record', 'tenant', fn () => $this->as($tenant, $account)->post(route('admin.compliance.store'), $record())],
            ['Another landlord updates the record', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.compliance.update'), $record(['record_id' => $saved->id]))],
            ['Co-owner (edit) deletes the record', 'portal co-owner (edit)', fn () => $this->as($coOwner, $account)->delete(route('admin.compliance.delete', $saved->id))],
            ['Tenant deletes the record', 'tenant', fn () => $this->as($tenant, $account)->delete(route('admin.compliance.delete', $saved->id))],
            ['Another landlord deletes the record', 'other landlord', fn () => $this->as($other, $otherAccount)->delete(route('admin.compliance.delete', $saved->id))],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [302, 403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }

        [$update, $changes] = $this->operation('Landlord renews the record (new expiry date)', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.update'), $record(['record_id' => $saved->id, 'expiry_date' => '2027-09-01'])));
        $update->assertOk();
        $this->assertSame('2027-09-01', $saved->fresh()->expiry_date->format('Y-m-d'));
        $this->assertChanges(['compliance_records' => '~1', 'notification_logs' => '+6', 'notifications' => '+3'], $changes);

        [$share, $changes] = $this->operation('Landlord uploads and shares a new gas certificate with the tenant', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.share'), [
            'property_id' => $property->id, 'compliance_type_id' => $gas, 'issued_date' => '2026-09-01', 'expiry_date' => '2027-09-01',
            'certificate' => UploadedFile::fake()->create('gas-2026.pdf', 50, 'application/pdf'),
        ]));
        $share->assertRedirect();
        $this->assertChanges(['compliance_records' => '~1', 'documents' => '+1', 'notification_logs' => '+2', 'notifications' => '+1', 'uploads' => '+1'], $changes);

        [$crossShare, $changes] = $this->operation("Another landlord shares a certificate on this landlord's property", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.compliance.share'), [
            'property_id' => $property->id, 'compliance_type_id' => $gas, 'issued_date' => '2026-09-01', 'expiry_date' => '2027-09-01',
            'certificate' => UploadedFile::fake()->create('x.pdf', 50, 'application/pdf'),
        ]));
        $this->assertContains($crossShare->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$delete, $changes] = $this->operation('Landlord deletes the record', 'landlord', fn () => $this->as($owner, $account)->delete(route('admin.compliance.delete', $saved->id)));
        $delete->assertOk();
        $this->assertNull(\App\Models\ComplianceRecord::find($saved->id));
        $this->assertChanges(['compliance_records' => '~1'], $changes);
    }

    // ------------------------------------------------------------------ compliance bookings

    public function test_booking_a_gas_safety_check_through_the_marketplace(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner', 'edit');
        $gas = (int) \DB::table('compliance_types')->where('alias', 'gas')->value('id');
        $engineer = $this->contractor('Gus', ['gas']);
        $open = fn (User $user, Account $as) => $this->as($user, $as)->post(route('admin.compliance.bookings.store'), ['property_id' => $property->id, 'compliance_type_id' => $gas]);

        foreach ([
            ['Another landlord opens a booking on this property', 'other landlord', fn () => $open($other, $otherAccount)],
            ['Co-owner (edit) opens a booking', 'portal co-owner (edit)', fn () => $open($coOwner, $account)],
            ['Tenant opens a booking', 'tenant', fn () => $open($tenant, $account)],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }

        [$opened, $changes] = $this->operation('Landlord opens a gas safety booking', 'landlord', fn () => $open($owner, $account));
        $opened->assertRedirect();
        $booking = \App\Models\ComplianceBooking::query()->where('property_id', $property->id)->firstOrFail();
        $this->assertChanges(['compliance_bookings' => '+1'], $changes);

        [$again, $changes] = $this->operation('Landlord opens the same booking again', 'landlord', fn () => $open($owner, $account));
        $again->assertRedirect();
        $this->assertNoDataChanged($changes, 'A second click returns to the open booking.');

        [$crossSend, $changes] = $this->operation('Another landlord sends the booking to an engineer', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.compliance.bookings.send', $booking), ['contractor_ids' => [$engineer->id]]));
        $this->assertContains($crossSend->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$send, $changes] = $this->operation('Landlord sends the booking to a gas engineer', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.bookings.send', $booking), ['contractor_ids' => [$engineer->id]]));
        $send->assertSessionHas('success');
        $this->assertChanges(['compliance_bookings' => '~1', 'compliance_job_offers' => '+1', 'notifications' => '+1'], $changes);
        $offer = \App\Models\ComplianceJobOffer::query()->where('compliance_booking_id', $booking->id)->firstOrFail();

        $this->app['auth']->forgetGuards();
        $this->actingAs($engineer)->post(route('contractor.jobs.compliance.quote', $offer), [
            'pricing_type' => 'fixed', 'amount' => 120, 'materials' => 'included', 'visit_slots' => [now()->addDays(3)->setTime(9, 30)->format('Y-m-d\TH:i')],
        ])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$msg, $changes] = $this->operation('Landlord asks the engineer a question before accepting', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.bookings.message', [$booking, $offer]), ['body' => 'Is the flue check included?']));
        $msg->assertSessionHas('success');
        $this->assertChanges(['compliance_job_messages' => '+1', 'notifications' => '+1'], $changes);

        [$crossAccept, $changes] = $this->operation("Another landlord accepts the engineer's quote", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.compliance.bookings.accept', [$booking, $offer]), ['revision' => 0]));
        $this->assertContains($crossAccept->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$accept, $changes] = $this->operation("Landlord accepts the engineer's £120 quote", 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.bookings.accept', [$booking, $offer]), ['revision' => 0]));
        $accept->assertSessionHas('success');
        $this->assertSame(\App\Models\ComplianceBooking::BOOKED, $booking->fresh()->status);
        $this->assertChanges(['compliance_bookings' => '~1', 'compliance_job_offers' => '~1', 'conversation_participants' => '+3', 'conversations' => '+1', 'messages' => '+1', 'notifications' => '+4'], $changes);

        // After award the job chat (landlord, engineer, tenants) takes over from booking messages.
        [$late, $changes] = $this->operation('Landlord uses the booking message box after accepting', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.bookings.message', [$booking, $offer]), ['body' => 'Boiler is in the loft']));
        $late->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$cancel, $changes] = $this->operation('Landlord cancels the booked check', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.compliance.bookings.cancel', [$booking, $offer]), ['reason' => 'Tenant moving out']));
        $cancel->assertRedirect();
        $this->assertChanges(['compliance_bookings' => '~1', 'compliance_job_offers' => '~1', 'conversations' => '~1', 'messages' => '+1', 'notifications' => '+1'], $changes);
    }

    // ------------------------------------------------------------------ tenant confirmations

    public function test_tenant_confirms_the_visit_and_the_fix(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        $neighbour = $this->makeUser('Tenant');
        $otherFlat = $this->property($account, $owner, ['city' => 'Manchester', 'postcode' => 'M1 2AB']);
        $otherLet = Tenancy::create([
            'account_id' => $account->id, 'property_id' => $otherFlat->id, 'status' => 'Active', 'move_in' => '2026-08-01',
            'rent' => 900, 'deposit' => 900, 'frequency' => 'Monthly', 'rent_due_day' => 1, 'term_months' => 12,
        ]);
        app(PortalAccessService::class)->inviteTenant($account, $otherFlat, $neighbour, $otherLet, $owner);
        $repair = $this->repair($account, $property, $tenant);
        $ada = $this->contractor('Ada');
        $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.store', $repair), ['contractor_ids' => [$ada->id], 'urgency' => 'routine'])->assertSessionHas('success');
        $offer = $this->offerFor($repair, $ada);
        $this->app['auth']->forgetGuards();
        $this->actingAs($ada)->post(route('contractor.jobs.quote', $offer), [
            'pricing_type' => 'fixed', 'amount' => 100, 'materials' => 'included', 'visit_slots' => [$repair->tenant_availability->toIso8601String()],
        ])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.accept', $offer), ['revision' => 0])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$neighbourConfirm, $changes] = $this->operation("Another tenant confirms this tenant's visit", 'other tenant', fn () => $this->as($neighbour, $account)->post(route('tenant.maintenance.visit', $repair)));
        $this->assertContains($neighbourConfirm->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$confirm, $changes] = $this->operation('Tenant confirms the visit time', 'tenant', fn () => $this->as($tenant, $account)->post(route('tenant.maintenance.visit', $repair)));
        $confirm->assertRedirect(route('tenant.maintenance'));
        $this->assertNoDataChanged($changes);

        [$move, $changes] = $this->operation('Tenant asks for another visit time', 'tenant', fn () => $this->as($tenant, $account)->post(route('tenant.maintenance.visit', $repair), [
            'action' => 'reschedule', 'date' => now()->addDays(5)->format('Y-m-d'), 'slot' => '09:00', 'note' => 'At work',
        ]));
        $move->assertRedirect(route('tenant.maintenance'));
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);
        $this->app['auth']->forgetGuards();

        $link = \Illuminate\Support\Facades\URL::temporarySignedRoute('repair_visit.confirm.store', now()->addDays(7), ['offer' => $offer->id]);
        $tamperedLink = str_replace('/repair-visits/'.$offer->id.'/', '/repair-visits/'.($offer->id + 1).'/', $link);
        [$tampered, $changes] = $this->operation('Someone posts to a visit link with a changed offer number', 'guest', fn () => $this->post($tamperedLink));
        $this->assertContains($tampered->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        $expiredLink = \Illuminate\Support\Facades\URL::temporarySignedRoute('repair_visit.confirm.store', now()->subMinute(), ['offer' => $offer->id]);
        [$expired, $changes] = $this->operation('Tenant uses an expired visit link', 'guest', fn () => $this->post($expiredLink));
        $expired->assertForbidden();
        $this->assertNoDataChanged($changes);

        [$fixedEarly, $changes] = $this->operation('Tenant says it is fixed before the job is done', 'tenant', fn () => $this->as($tenant, $account)->post(route('tenant.maintenance.fixed', $repair)));
        $this->assertContains($fixedEarly->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);
    }

    // ------------------------------------------------------------------ Resisquare repair desk and SLA

    public function test_the_resisquare_repair_desk_and_priority_complaint_times(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner');
        $admin = $this->makeUser('Super Admin');
        $repair = $this->repair($account, $property, $tenant, ['complaint_code' => 'gas_leak', 'priority' => 'high']);
        $desk = fn (User $user, Account $as) => $this->as($user, $as)->post(route('admin.property_repairs.desk.store', $repair), ['note' => 'Please handle']);

        foreach ([
            ['View-only co-owner hands the repair to Resisquare', 'portal co-owner (view)', fn () => $desk($coOwner, $account)],
            ['Tenant hands the repair to Resisquare', 'tenant', fn () => $desk($tenant, $account)],
            ['Another landlord hands the repair to Resisquare', 'other landlord', fn () => $desk($other, $otherAccount)],
            ['View-only co-owner records "made safe"', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.property_repairs.sla.store', [$repair, 'made_safe']))],
            ['Another landlord records "made safe"', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.property_repairs.sla.store', [$repair, 'made_safe']))],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }

        [$safe, $changes] = $this->operation('Landlord records the gas leak as made safe', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.sla.store', [$repair, 'made_safe']), ['note' => 'Supply capped']));
        $safe->assertRedirect();
        $this->assertChanges(['repair_histories' => '+1', 'repair_issues' => '~1', 'repair_sla_events' => '+1'], $changes);

        [$sent, $changes] = $this->operation('Landlord hands the repair to Resisquare', 'landlord', fn () => $desk($owner, $account));
        $sent->assertRedirect();
        $request = \App\Models\RepairDeskRequest::query()->where('repair_issue_id', $repair->id)->first();
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_desk_events' => '+1', 'repair_desk_requests' => '+1'], $changes);
        $this->assertNotNull($request, 'The desk request should exist: '.session('error'));
        $this->app['auth']->forgetGuards();

        [$landlordTake, $changes] = $this->operation('Landlord takes their own desk request as staff', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.saas.repair_desk.take', $request)));
        $landlordTake->assertForbidden();
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$take, $changes] = $this->operation('Super Admin takes the desk request', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.repair_desk.take', $request), ['note' => 'On it']));
        $take->assertRedirect();
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_desk_events' => '+1', 'repair_desk_requests' => '~1', 'repair_issues' => '~1'], $changes);

        [$progress, $changes] = $this->operation('Super Admin posts progress', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.repair_desk.progress', $request), ['note' => 'Engineer booked for 9am']));
        $progress->assertRedirect();
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_desk_events' => '+1', 'repair_desk_requests' => '~1'], $changes);

        [$done, $changes] = $this->operation('Super Admin marks the desk request complete', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.repair_desk.complete', $request), ['note' => 'Boiler repaired']));
        $done->assertRedirect();
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_desk_events' => '+1', 'repair_desk_requests' => '~1', 'repair_issues' => '~1'], $changes);
        $this->app['auth']->forgetGuards();

        [$withdrawLate, $changes] = $this->operation('Landlord takes back a completed desk request', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.desk.withdraw', $repair)));
        $this->assertNoDataChanged($changes);
    }

    // ------------------------------------------------------------------ work orders and the old contractor module

    public function test_work_orders_and_the_old_contractor_module_are_closed_on_landlord_accounts(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        $repair = $this->repair($account, $property, $tenant);
        $jobType = (int) \DB::table('job_types')->value('id');

        [$workOrder, $changes] = $this->operation('Landlord creates a work order', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.work_orders.store'), [
            'repair_issue_id' => $repair->id, 'job_type_id' => $jobType, 'job_status' => 'Open', 'invoice_to' => 'Landlord', 'payment_by' => 'Landlord', 'status' => 'Open', 'items' => [],
        ]));
        $workOrder->assertForbidden();
        $this->assertNoDataChanged($changes);

        [$legacy, $changes] = $this->operation('Landlord sends old-style quote requests', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.property_repairs.quote_requests.store', $repair), ['contractor_ids' => [1]]));
        $this->assertContains($legacy->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        $quoteLink = \Illuminate\Support\Facades\URL::signedRoute('repair-quotes.submit', ['assignment' => 1, 'token' => 'abc']);
        [$quote, $changes] = $this->operation('Contractor submits an old-style quote link', 'guest', fn () => $this->post($quoteLink, ['amount' => 10]));
        $quote->assertNotFound();
        $this->assertNoDataChanged($changes);
    }
}
