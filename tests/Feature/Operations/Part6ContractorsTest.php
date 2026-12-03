<?php

namespace Tests\Feature\Operations;

use App\Models\ComplianceBooking;
use App\Models\ComplianceJobOffer;
use App\Models\ComplianceJobPayment;
use App\Models\ContractorDocument;
use App\Models\ContractorProfile;
use App\Models\RepairContractorRequest;
use App\Models\RepairJobOffer;
use App\Models\RepairJobPayment;
use App\Models\User;
use App\Services\SendSmsService;
use App\Support\ContractorSettings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 6: contractors. Their own profile, documents and bank details; Super Admin
 * review, suspension and removal; old-module claim links; answering job invitations; running an awarded
 * repair job and a compliance check; disputes and payouts.
 * See docs/qa/ops-data-part6-contractors.md.
 */
class Part6ContractorsTest extends TestCase
{
    use ContractorFixtures;
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part6';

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

    private function business(array $overrides = []): array
    {
        return $overrides + [
            'trading_type' => 'sole_trader', 'trading_name' => 'Cal Plumbing', 'trades' => ['plumbing'], 'postcode' => 'M1 1AA',
            'coverage_radius_miles' => 15, 'vat_registered' => 0, 'phone' => '07123456789', 'employs_staff' => 0,
        ];
    }

    private function documents(): array
    {
        return ['docs' => [
            'photo_id' => ['file' => UploadedFile::fake()->create('passport.pdf', 40, 'application/pdf')],
            'public_liability' => [
                'file' => UploadedFile::fake()->create('insurance.pdf', 40, 'application/pdf'),
                'cover_amount' => 2000000, 'expires_at' => now()->addYear()->toDateString(),
            ],
        ]];
    }

    /** A contractor who signed up, filled in their business and documents and sent them for review. */
    private function applicant(): User
    {
        $user = $this->makeUser('Contractor');
        $this->actingAs($user)->post(route('contractor.profile.business'), $this->business())->assertRedirect(route('contractor.profile.edit'));
        $this->actingAs($user)->post(route('contractor.profile.documents'), $this->documents() + ['submit' => 1])->assertRedirect(route('contractor.jobs.index'));
        $this->app['auth']->forgetGuards();
        $this->assertSame(ContractorProfile::SUBMITTED, $user->contractorProfile()->first()->approval_status);

        return $user->fresh();
    }

    private function admin(): User
    {
        return $this->makeUser('Super Admin');
    }

    /** A landlord's repair sent to these contractors; returns [owner, account, repair, tenant]. */
    private function sentRepair(array $contractors, array $repairOverrides = []): array
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        $repair = $this->repair($account, $property, $tenant, $repairOverrides + ['tenant_availability' => now()->addDays(3)->setTime(9, 0)]);
        $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.store', $repair), [
            'contractor_ids' => array_map(fn (User $c) => $c->id, $contractors), 'urgency' => 'routine',
        ])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        return [$owner, $account, $repair, $tenant];
    }

    private function quote(User $contractor, RepairJobOffer $offer, float $amount = 100): void
    {
        $this->actingAs($contractor)->post(route('contractor.jobs.quote', $offer), [
            'pricing_type' => 'fixed', 'amount' => $amount, 'materials' => 'included',
            'visit_slots' => [$offer->repairIssue->tenant_availability->toIso8601String()],
        ])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
    }

    private function award($owner, $account, RepairJobOffer $offer): void
    {
        $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.accept', $offer), ['revision' => (int) $offer->fresh()->revision])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
    }

    // ------------------------------------------------------------------ profile

    public function test_contractor_fills_in_their_profile_and_sends_it_for_review(): void
    {
        $cal = $this->makeUser('Contractor');
        [$landlord, $account] = $this->freshLandlord();

        [$notContractor, $changes] = $this->operation('Landlord posts contractor business details', 'landlord', fn () => $this->as($landlord, $account)->post(route('contractor.profile.business'), $this->business()));
        $notContractor->assertForbidden();
        $this->assertNoDataChanged($changes);

        [$badPostcode, $changes] = $this->operation('Contractor saves business details with an invalid postcode', 'contractor (new)', fn () => $this->actingAs($cal)->post(route('contractor.profile.business'), $this->business(['postcode' => 'NOT A CODE'])));
        $badPostcode->assertSessionHasErrors('postcode');
        $this->assertSame(1, ContractorProfile::query()->where('user_id', $cal->id)->count(), 'Validation runs after the draft profile is opened.');
        $this->assertChanges(['contractor_profiles' => '+1'], $changes);

        [$vat, $changes] = $this->operation('Contractor says they are VAT registered without a VAT number', 'contractor (new)', fn () => $this->actingAs($cal)->post(route('contractor.profile.business'), $this->business(['vat_registered' => 1])));
        $vat->assertSessionHas('error');
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_trades' => '+1'], $changes);

        [$business, $changes] = $this->operation('Contractor saves business details', 'contractor (new)', fn () => $this->actingAs($cal)->post(route('contractor.profile.business'), $this->business()));
        $business->assertRedirect(route('contractor.profile.edit'));
        $profile = ContractorProfile::query()->where('user_id', $cal->id)->firstOrFail();
        $this->assertSame(['plumbing'], $profile->trades);
        $this->assertChanges(['contractor_profiles' => '~1'], $changes);

        [$early, $changes] = $this->operation('Contractor sends for review before uploading documents', 'contractor (new)', fn () => $this->actingAs($cal)->post(route('contractor.profile.documents'), ['submit' => 1]));
        $early->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$draft, $changes] = $this->operation('Contractor uploads photo ID and insurance and saves for later', 'contractor (new)', fn () => $this->actingAs($cal)->post(route('contractor.profile.documents'), $this->documents()));
        $draft->assertSessionHas('success');
        $this->assertSame(ContractorProfile::DRAFT, $profile->fresh()->approval_status);
        $this->assertChanges(['contractor_documents' => '+2', 'contractor_review_events' => '+2'], $changes);

        [$expired, $changes] = $this->operation('Contractor uploads insurance that has already expired', 'contractor (new)', fn () => $this->actingAs($cal)->post(route('contractor.profile.documents'), ['docs' => ['public_liability' => [
            'file' => UploadedFile::fake()->create('old.pdf', 40, 'application/pdf'), 'cover_amount' => 2000000, 'expires_at' => now()->subDay()->toDateString(),
        ]]]));
        $expired->assertSessionHasErrors();
        $this->assertNoDataChanged($changes);

        [$submit, $changes] = $this->operation('Contractor sends the profile for review', 'contractor (new)', fn () => $this->actingAs($cal)->post(route('contractor.profile.documents'), ['submit' => 1]));
        $submit->assertRedirect(route('contractor.jobs.index'));
        $this->assertSame(ContractorProfile::SUBMITTED, $profile->fresh()->approval_status);
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1'], $changes);

        [$again, $changes] = $this->operation('Contractor sends for review again while waiting', 'contractor (submitted)', fn () => $this->actingAs($cal)->post(route('contractor.profile.documents'), ['submit' => 1]));
        $again->assertRedirect(route('contractor.jobs.index'));
        $this->assertNoDataChanged($changes);

        [$bank, $changes] = $this->operation('Contractor saves bank details', 'contractor (submitted)', fn () => $this->actingAs($cal)->post(route('contractor.profile.bank.update'), [
            'bank_account_name' => 'Cal Plumbing', 'bank_sort_code' => '11-22-33', 'bank_account_number' => '12345678', 'bank_name' => 'Test Bank',
        ]));
        $bank->assertSessionHas('success');
        $this->assertSame('112233', $profile->fresh()->bank_sort_code);
        $this->assertChanges(['contractor_profiles' => '~1'], $changes);

        [$badBank, $changes] = $this->operation('Contractor saves a 5-digit sort code', 'contractor (submitted)', fn () => $this->actingAs($cal)->post(route('contractor.profile.bank.update'), [
            'bank_account_name' => 'Cal Plumbing', 'bank_sort_code' => '11223', 'bank_account_number' => '12345678',
        ]));
        $badBank->assertSessionHasErrors('bank_sort_code');
        $this->assertNoDataChanged($changes);

        [$landlordBank, $changes] = $this->operation('Landlord posts contractor bank details', 'landlord', fn () => $this->as($landlord, $account)->post(route('contractor.profile.bank.update'), [
            'bank_account_name' => 'X', 'bank_sort_code' => '112233', 'bank_account_number' => '12345678',
        ]));
        $landlordBank->assertForbidden();
        $this->assertNoDataChanged($changes);

        [$market, $changes] = $this->operation('Contractor joins the marketplace before approval', 'contractor (submitted)', fn () => $this->actingAs($cal)->post(route('contractor.marketplace.accept'), ['accept' => 1]));
        $market->assertForbidden();
        $this->assertNoDataChanged($changes);

        [$reapply, $changes] = $this->operation('Contractor re-applies without being rejected', 'contractor (submitted)', fn () => $this->actingAs($cal)->post(route('contractor.profile.reapply')));
        $reapply->assertForbidden();
        $this->assertNoDataChanged($changes);
    }

    // ------------------------------------------------------------------ Super Admin review

    public function test_super_admin_reviews_suspends_and_removes_contractors(): void
    {
        $admin = $this->admin();
        $cal = $this->applicant();
        $profile = $cal->contractorProfile()->firstOrFail();
        [$landlord, $account] = $this->freshLandlord();
        $photo = $profile->documents()->where('type', 'photo_id')->firstOrFail();

        foreach ([
            ['Landlord approves a contractor', 'landlord', fn () => $this->as($landlord, $account)->post(route('admin.registrations.contractors.pack', $profile), ['decision' => 'approve'])],
            ['Contractor approves their own application', 'contractor (submitted)', fn () => $this->actingAs($cal)->post(route('admin.registrations.contractors.pack', $profile), ['decision' => 'approve'])],
            ['Contractor approves their own photo ID', 'contractor (submitted)', fn () => $this->actingAs($cal)->post(route('admin.registrations.contractors.document.decide', [$profile, $photo]), ['decision' => 'approve'])],
            ['Landlord changes contractor settings', 'landlord', fn () => $this->as($landlord, $account)->post(route('admin.registrations.contractors.settings.save'), ['job_commission_percent' => 0])],
            ['Landlord sends old-module claim invitations', 'landlord', fn () => $this->as($landlord, $account)->post(route('admin.registrations.contractors.legacy'))],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [302, 403], $name);
            $this->assertNoDataChanged($changes, $name);
            $this->app['auth']->forgetGuards();
        }

        [$rejectDoc, $changes] = $this->operation('Super Admin rejects the photo ID', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.document.decide', [$profile, $photo]), ['decision' => 'reject', 'reason' => 'Blurry']));
        $rejectDoc->assertSessionHas('success');
        $this->assertChanges(['contractor_documents' => '~1', 'contractor_review_events' => '+1'], $changes);

        [$noReason, $changes] = $this->operation('Super Admin rejects a document without a reason', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.document.decide', [$profile, $photo]), ['decision' => 'reject']));
        $noReason->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$changesAsked, $changes] = $this->operation('Super Admin sends the application back for changes', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.changes', $profile), ['review_note' => 'New photo ID please']));
        $changesAsked->assertSessionHas('success');
        $this->assertSame(ContractorProfile::CHANGES, $profile->fresh()->approval_status);
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'notifications' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        [$fix, $changes] = $this->operation('Contractor uploads a new photo ID and sends it back', 'contractor (changes requested)', fn () => $this->actingAs($cal)->post(route('contractor.profile.documents'), [
            'docs' => ['photo_id' => ['file' => UploadedFile::fake()->create('passport-2.pdf', 40, 'application/pdf')]], 'submit' => 1,
        ]));
        $fix->assertRedirect(route('contractor.jobs.index'));
        $this->assertSame(ContractorProfile::SUBMITTED, $profile->fresh()->approval_status);
        $this->assertChanges(['contractor_documents' => '~1', 'contractor_profiles' => '~1', 'contractor_review_events' => '+2'], $changes);
        $this->app['auth']->forgetGuards();

        [$pack, $changes] = $this->operation('Super Admin approves the whole application', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.pack', $profile), ['decision' => 'approve']));
        $pack->assertSessionHas('success');
        $this->assertSame(ContractorProfile::APPROVED, $profile->fresh()->approval_status);
        $this->assertChanges(['audit_events' => '+1', 'contractor_documents' => '~2', 'contractor_profiles' => '~1', 'contractor_review_events' => '+4', 'contractor_trades' => '~1', 'notifications' => '+1'], $changes);

        [$reApprove, $changes] = $this->operation('Super Admin approves an already approved contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.approve', $profile), ['review_note' => 'Again']));
        $reApprove->assertSessionHas('error');
        $this->assertNoDataChanged($changes, 'Approve is for applications in review; it must not log a second approval.');
        $this->app['auth']->forgetGuards();

        [$market, $changes] = $this->operation('Contractor joins the marketplace', 'contractor', fn () => $this->actingAs($cal)->post(route('contractor.marketplace.accept'), ['accept' => 1]));
        $market->assertRedirect(route('contractor.jobs.index'));
        $this->assertTrue($profile->fresh()->onMarketplace());
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1'], $changes);

        [$marketAgain, $changes] = $this->operation('Contractor joins the marketplace again', 'contractor', fn () => $this->actingAs($cal)->post(route('contractor.marketplace.accept'), ['accept' => 1]));
        $marketAgain->assertRedirect(route('contractor.jobs.index'));
        $this->assertNoDataChanged($changes);

        [$addTrade, $changes] = $this->operation('Approved contractor adds a trade', 'contractor', fn () => $this->actingAs($cal)->post(route('contractor.profile.business'), $this->business(['trades' => ['plumbing', 'general']])));
        $addTrade->assertRedirect(route('contractor.profile.edit'));
        $this->assertSame(ContractorProfile::SUBMITTED, $profile->fresh()->approval_status, 'A new trade goes back to review.');
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'contractor_trades' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        [$trade, $changes] = $this->operation('Super Admin approves the new trade', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.trade.decide', [$profile, 'general']), ['decision' => 'approved']));
        $trade->assertSessionHas('success');
        $this->assertChanges(['contractor_review_events' => '+1', 'contractor_trades' => '~1'], $changes);

        [$approve, $changes] = $this->operation('Super Admin approves the changed profile', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.approve', $profile)));
        $approve->assertSessionHas('success');
        $this->assertChanges(['audit_events' => '+1', 'contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'notifications' => '+1'], $changes);

        [$suspend, $changes] = $this->operation('Super Admin suspends the contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.suspend', $profile), ['review_note' => 'Complaint under review']));
        $suspend->assertSessionHas('success');
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'notifications' => '+1'], $changes);

        [$suspendAgain, $changes] = $this->operation('Super Admin suspends a suspended contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.suspend', $profile), ['review_note' => 'Again']));
        $suspendAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$approveSuspended, $changes] = $this->operation('Super Admin uses Approve on a suspended contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.approve', $profile)));
        $approveSuspended->assertSessionHas('error');
        $this->assertSame(ContractorProfile::SUSPENDED, $profile->fresh()->approval_status, 'A suspension is lifted with Reinstate, not Approve.');
        $this->assertNoDataChanged($changes);

        [$reinstate, $changes] = $this->operation('Super Admin reinstates the contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.reinstate', $profile)));
        $reinstate->assertSessionHas('success');
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'notifications' => '+1'], $changes);

        [$remove, $changes] = $this->operation('Super Admin removes the contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.remove', $profile), ['review_note' => 'Fraud']));
        $remove->assertRedirect(route('admin.registrations.contractors.directory'));
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'notifications' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        [$removedDocs, $changes] = $this->operation('Removed contractor uploads a document', 'contractor (removed)', fn () => $this->actingAs($cal)->post(route('contractor.profile.documents'), [
            'docs' => ['photo_id' => ['file' => UploadedFile::fake()->create('again.pdf', 40, 'application/pdf')]],
        ]));
        $removedDocs->assertForbidden();
        $this->assertNoDataChanged($changes, 'A removed contractor must not store new documents.');

        [$removedBusiness, $changes] = $this->operation('Removed contractor changes business details', 'contractor (removed)', fn () => $this->actingAs($cal)->post(route('contractor.profile.business'), $this->business(['trades' => ['general']])));
        $removedBusiness->assertForbidden();
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$back, $changes] = $this->operation('Super Admin reinstates a removed contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.reinstate', $profile)));
        $back->assertSessionHas('success');
        $this->assertNull($profile->fresh()->removed_at);
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'notifications' => '+1'], $changes);

        // A second applicant is rejected and re-applies.
        $dee = $this->applicant();
        $deeProfile = $dee->contractorProfile()->firstOrFail();

        [$rejectNoNote, $changes] = $this->operation('Super Admin rejects an application without a note', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.reject', $deeProfile)));
        $rejectNoNote->assertSessionHasErrors('review_note');
        $this->assertNoDataChanged($changes);

        [$reject, $changes] = $this->operation('Super Admin rejects an application', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.reject', $deeProfile), ['review_note' => 'Not in our area yet']));
        $reject->assertSessionHas('success');
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'notifications' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        [$reapply, $changes] = $this->operation('Rejected contractor re-applies', 'contractor (rejected)', fn () => $this->actingAs($dee)->post(route('contractor.profile.reapply')));
        $reapply->assertRedirect(route('contractor.profile.edit'));
        $this->assertSame(ContractorProfile::DRAFT, $deeProfile->fresh()->approval_status);
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        // Settings
        $urgencies = array_keys(RepairContractorRequest::URGENCIES);
        $settings = fn (array $overrides = []) => $overrides + [
            'public_liability_minimum' => ContractorSettings::plMinimum(), 'employers_liability_minimum' => ContractorSettings::elMinimum(),
            'max_contractors_per_send' => 5, 'max_contractors_per_emergency_send' => 10, 'review_sla_working_days' => 3,
            'document_retention_days' => 365, 'digest_hours' => 4, 'reminder_days' => '30, 14, 7', 'emergency_sms' => 1,
            'invoice_due_days' => 14, 'job_commission_percent' => 5, 'job_commission_bearer' => 'contractor',
            'invite_hours' => array_fill_keys($urgencies, 24), 'offer_valid_hours' => array_fill_keys($urgencies, 48),
            'trade_documents' => config('contractor_marketplace.defaults.trade_documents'),
        ];

        [$save, $changes] = $this->operation('Super Admin saves contractor settings (5% commission)', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.settings.save'), $settings()));
        $save->assertSessionHas('success');
        $this->assertChanges(['business_settings' => '+15'], $changes);

        [$noGas, $changes] = $this->operation('Super Admin drops Gas Safe from gas work', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.settings.save'), $settings(['trade_documents' => ['gas' => []]])));
        $noGas->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        // Old-module contractors get a one-time claim link.
        $legacy = $this->makeUser('Contractor');
        [$invite, $changes] = $this->operation('Super Admin sends old-module claim invitations', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.legacy')));
        $invite->assertSessionHas('success');
        $legacyProfile = ContractorProfile::query()->where('user_id', $legacy->id)->firstOrFail();
        $this->assertTrue((bool) $legacyProfile->legacy_contractor);
        $this->assertChanges(['contractor_profiles' => '*', 'contractor_review_events' => '*'], $changes);

        [$inviteAgain, $changes] = $this->operation('Super Admin sends the invitations again while links are live', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.legacy')));
        $inviteAgain->assertSessionHas('success');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        $legacyProfile->forceFill(['claim_token_hash' => hash('sha256', 'known-token')])->save();
        $claim = fn (string $token) => $this->post(route('contractor.claim.store', ['user' => $legacy->id]), [
            'token' => $token, 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!', 'terms' => 1,
        ]);

        [$wrong, $changes] = $this->operation('Guest claims an old-module account with a wrong token', 'guest', fn () => $claim('wrong-token'));
        $wrong->assertNotFound();
        $this->assertNoDataChanged($changes);

        [$claimed, $changes] = $this->operation('Old-module contractor claims their account', 'guest (claim link)', fn () => $claim('known-token'));
        $claimed->assertRedirect(route('contractor.profile.edit', ['step' => 'business']));
        $this->assertChanges(['contractor_profiles' => '~1', 'contractor_review_events' => '+1', 'users' => '~1'], $changes);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        [$reuse, $changes] = $this->operation('Guest reuses the claim link', 'guest', fn () => $claim('known-token'));
        $reuse->assertNotFound();
        $this->assertNoDataChanged($changes);
    }

    // ------------------------------------------------------------------ invitations and offers

    public function test_contractor_answers_job_invitations(): void
    {
        $ada = $this->contractor('Ada');
        $bob = $this->contractor('Bob');
        [$owner, $account, $repair] = $this->sentRepair([$ada, $bob]);
        $adaOffer = $this->offerFor($repair, $ada);
        $bobOffer = $this->offerFor($repair, $bob);
        $quote = fn (User $user, RepairJobOffer $offer, float $amount = 100) => $this->actingAs($user)->post(route('contractor.jobs.quote', $offer), [
            'pricing_type' => 'fixed', 'amount' => $amount, 'materials' => 'included', 'visit_slots' => [$repair->tenant_availability->toIso8601String()],
        ]);

        [$cross, $changes] = $this->operation("Bob quotes on Ada's invitation", 'other contractor', fn () => $quote($bob, $adaOffer));
        $cross->assertForbidden();
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$landlordQuote, $changes] = $this->operation('Landlord posts a quote as the contractor', 'landlord', fn () => $this->as($owner, $account)->post(route('contractor.jobs.quote', $adaOffer), ['pricing_type' => 'fixed', 'amount' => 1, 'materials' => 'included']));
        $landlordQuote->assertForbidden();
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$ask, $changes] = $this->operation('Ada asks the landlord a question before quoting', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.message', $adaOffer), ['body' => 'Is there parking? Call me on 07700900123']));
        $ask->assertSessionHas('success');
        $this->assertStringNotContainsString('07700900123', (string) $adaOffer->messages()->latest('id')->value('body'), 'Phone numbers are hidden before award.');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_messages' => '+1'], $changes);

        [$sent, $changes] = $this->operation('Ada sends a £100 fixed quote', 'contractor', fn () => $quote($ada, $adaOffer));
        $sent->assertSessionHas('success');
        $this->assertSame(RepairJobOffer::OFFER_SENT, $adaOffer->fresh()->status);
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_contractor_requests' => '~1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$revised, $changes] = $this->operation('Ada revises the quote to £90', 'contractor', fn () => $quote($ada, $adaOffer, 90));
        $revised->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$withdraw, $changes] = $this->operation('Ada withdraws the quote', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.withdraw', $adaOffer), ['withdraw_reason' => 'Fully booked']));
        $withdraw->assertSessionHas('success');
        $this->assertSame(RepairJobOffer::OFFER_WITHDRAWN, $adaOffer->fresh()->status);
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$withdrawAgain, $changes] = $this->operation('Ada withdraws the withdrawn quote', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.withdraw', $adaOffer), ['withdraw_reason' => 'Again']));
        $withdrawAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$decline, $changes] = $this->operation('Bob declines the invitation', 'contractor', fn () => $this->actingAs($bob)->post(route('contractor.jobs.decline', $bobOffer), ['decline_code' => array_key_first(config('contractor_marketplace.decline_reasons')), 'decline_reason' => 'Too far']));
        $decline->assertRedirect(route('contractor.jobs.index'));
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$lateQuote, $changes] = $this->operation('Bob quotes after declining', 'contractor', fn () => $quote($bob, $bobOffer));
        $lateQuote->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        // An expired offer the landlord asks the contractor to reconfirm.
        [$owner2, $account2, $repair2] = $this->sentRepair([$ada]);
        $expired = $this->offerFor($repair2, $ada);
        $this->quote($ada, $expired);
        $expired->forceFill(['status' => RepairJobOffer::OFFER_EXPIRED, 'offer_expires_at' => now()->subHour()])->save();

        [$early, $changes] = $this->operation('Ada reconfirms before the landlord asked', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.reconfirm', $expired)));
        $early->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        $this->as($owner2, $account2)->post(route('admin.property_repairs.job_offers.reconfirm', $expired))->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$reconfirm, $changes] = $this->operation('Ada reconfirms her expired quote', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.reconfirm', $expired)));
        $reconfirm->assertSessionHas('success');
        $this->assertSame(RepairJobOffer::OFFER_SENT, $expired->fresh()->status);
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);
        $this->app['auth']->forgetGuards();

        // A suspended contractor cannot answer invitations.
        [, , $repair3] = $this->sentRepair([$bob]);
        $bobInvite = $this->offerFor($repair3, $bob);
        $bob->contractorProfile->forceFill(['approval_status' => ContractorProfile::SUSPENDED])->save();

        [$suspended, $changes] = $this->operation('Suspended contractor sends a quote', 'contractor (suspended)', fn () => $quote($bob, $bobInvite));
        $suspended->assertRedirect(route('contractor.profile.edit'));
        $this->assertNoDataChanged($changes);
    }

    // ------------------------------------------------------------------ awarded repair job

    public function test_contractor_runs_an_awarded_repair_job(): void
    {
        $admin = $this->admin();
        $ada = $this->contractor('Ada');
        $bob = $this->contractor('Bob');
        [$owner, $account, $repair, $tenant] = $this->sentRepair([$ada]);
        $offer = $this->offerFor($repair, $ada);
        $this->quote($ada, $offer);
        $this->award($owner, $account, $offer);
        $visit = $repair->tenant_availability;
        $progress = fn (array $data) => $this->actingAs($ada)->post(route('contractor.jobs.progress', $offer), $data);

        [$cross, $changes] = $this->operation("Bob books the visit on Ada's job", 'other contractor', fn () => $this->actingAs($bob)->post(route('contractor.jobs.progress', $offer), ['step' => 'schedule', 'scheduled_for' => $visit->toIso8601String()]));
        $cross->assertForbidden();
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$past, $changes] = $this->operation('Ada books the visit in the past', 'contractor', fn () => $progress(['step' => 'schedule', 'scheduled_for' => now()->subDay()->toIso8601String()]));
        $past->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$book, $changes] = $this->operation("Ada books the visit at the tenant's time", 'contractor', fn () => $progress(['step' => 'schedule', 'scheduled_for' => $visit->toIso8601String()]));
        $book->assertSessionHas('success');
        $this->assertNotNull($offer->fresh()->tenant_confirmed_at);
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1'], $changes);

        // The job chat opened on award; the contractor posts in it.
        $conversation = \App\Models\Conversation::query()->findOrFail((int) DB::table('conversation_participants')->where('party_id', $ada->id)->where('role', 'contractor')->max('conversation_id'));
        [$chat, $changes] = $this->operation('Ada posts in the job chat', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.messages.send', $conversation), ['body' => 'On my way at 9']));
        $chat->assertRedirect();
        $this->assertChanges(['conversation_reads' => '+1', 'conversations' => '~1', 'messages' => '+1', 'notifications' => '+2'], $changes);
        $this->app['auth']->forgetGuards();

        [$crossChat, $changes] = $this->operation("Bob posts in Ada's job chat", 'other contractor', fn () => $this->actingAs($bob)->post(route('contractor.messages.send', $conversation), ['body' => 'Hello']));
        $this->assertContains($crossChat->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$preAward, $changes] = $this->operation('Ada uses the pre-award question box after award', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.message', $offer), ['body' => 'Hi']));
        $preAward->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$extra, $changes] = $this->operation('Ada asks for £50 of extra work', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.variation', $offer), ['net_amount' => 50, 'reason' => 'Corroded valve']));
        $extra->assertSessionHas('success');
        $variation = $offer->variations()->latest('id')->firstOrFail();
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_variations' => '+1'], $changes);

        [$extraAgain, $changes] = $this->operation('Ada asks for more extra work while the first is pending', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.variation', $offer), ['net_amount' => 20, 'reason' => 'Washer']));
        $extraAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$withdrawExtra, $changes] = $this->operation('Ada withdraws the extra work request', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.variation.withdraw', [$offer, $variation])));
        $withdrawExtra->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_variations' => '~1'], $changes);

        [$withdrawExtraAgain, $changes] = $this->operation('Ada withdraws it again', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.variation.withdraw', [$offer, $variation])));
        $withdrawExtraAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        $newTime = now()->addDays(4)->setTime(14, 0);
        [$move, $changes] = $this->operation('Ada moves the visit to a new time', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.reschedule', $offer), ['slot' => $newTime->toIso8601String()]));
        $move->assertSessionHas('success');
        $this->assertNull($offer->fresh()->tenant_confirmed_at, 'A new time proposed by the contractor waits for the tenant.');
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$startEarly, $changes] = $this->operation('Ada starts before the tenant confirmed the new time', 'contractor', fn () => $progress(['step' => 'start']));
        $startEarly->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        $offer->forceFill(['tenant_confirmed_at' => now()])->save();

        [$start, $changes] = $this->operation('Ada starts the work', 'contractor', fn () => $progress(['step' => 'start']));
        $start->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$noPhoto, $changes] = $this->operation('Ada marks the job complete without a photo', 'contractor', fn () => $progress(['step' => 'complete', 'completion_note' => 'Done']));
        $noPhoto->assertSessionHasErrors('photos');
        $this->assertNoDataChanged($changes);

        [$complete, $changes] = $this->operation('Ada marks the job complete with a photo', 'contractor', fn () => $progress(['step' => 'complete', 'completion_note' => 'Replaced valve', 'photos' => [UploadedFile::fake()->image('after.jpg')]]));
        $complete->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_contractor_requests' => '~1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$earlyInvoice, $changes] = $this->operation('Ada invoices before the landlord signs off', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.invoice.store', $offer)));
        $earlyInvoice->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        $this->as($owner, $account)->post(route('admin.property_repairs.job_offers.complete', $offer))->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        foreach ([
            ['Ada books a new visit on the signed-off job', fn () => $progress(['step' => 'schedule', 'scheduled_for' => now()->addDays(5)->toIso8601String()])],
            ['Ada marks the signed-off job in progress', fn () => $progress(['step' => 'start'])],
            ['Ada marks the signed-off job complete again', fn () => $progress(['step' => 'complete', 'photos' => [UploadedFile::fake()->image('again.jpg')]])],
            ['Ada asks for extra work after sign-off', fn () => $this->actingAs($ada)->post(route('contractor.jobs.variation', $offer), ['net_amount' => 30, 'reason' => 'More'])],
            ['Ada moves the visit after sign-off', fn () => $this->actingAs($ada)->post(route('contractor.jobs.reschedule', $offer), ['slot' => now()->addDays(6)->toIso8601String()])],
            ['Ada cancels the signed-off job', fn () => $this->actingAs($ada)->post(route('contractor.jobs.cancel', $offer), ['reason' => 'Changed my mind'])],
        ] as [$name, $run]) {
            [$refused, $changes] = $this->operation($name, 'contractor', $run);
            $refused->assertSessionHas('error');
            $this->assertNoDataChanged($changes, $name);
        }
        $this->assertSame(RepairJobOffer::JOB_CONFIRMED, $offer->fresh()->job_status, 'The landlord sign-off must stand.');

        [$invoice, $changes] = $this->operation('Ada sends the invoice', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.invoice.store', $offer), ['notes' => 'Thanks']));
        $invoice->assertRedirect(route('contractor.jobs.invoice', $offer));
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_contractor_requests' => '~1', 'repair_job_invoices' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$invoiceAgain, $changes] = $this->operation('Ada sends a second invoice', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.invoice.store', $offer)));
        $invoiceAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$dispute, $changes] = $this->operation('Ada disputes the job (landlord not paying)', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.dispute', $offer), ['reason' => 'Unpaid after 30 days']));
        $dispute->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        [$disputeAgain, $changes] = $this->operation('Ada disputes the job again', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.dispute', $offer), ['reason' => 'Still unpaid']));
        $disputeAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes, 'A second dispute must not email the admins again while the first is open.');
        $this->app['auth']->forgetGuards();

        [$landlordOverride, $changes] = $this->operation('Landlord uses the admin override', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.registrations.contractors.jobs.override', $offer), ['action' => 'resolve_dispute', 'note' => 'Paid']));
        $this->assertContains($landlordOverride->getStatusCode(), [302, 403]);
        $this->assertNotNull($offer->fresh()->disputed_at);
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$cancelAward, $changes] = $this->operation('Super Admin cancels the award on an invoiced job', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.jobs.override', $offer), ['action' => 'cancel_award', 'note' => 'Test']));
        $cancelAward->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$resolve, $changes] = $this->operation('Super Admin resolves the dispute', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.jobs.override', $offer), ['action' => 'resolve_dispute', 'note' => 'Landlord paid by bank']));
        $resolve->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);

        // Payout after the landlord paid by card.
        $invoiceRow = $offer->fresh()->invoice;
        $payment = RepairJobPayment::create([
            'repair_job_invoice_id' => $invoiceRow->id, 'account_id' => $account->id, 'paid_by' => $owner->id, 'gross_amount' => 100,
            'commission_percent' => 0, 'commission_bearer' => 'contractor', 'commission_amount' => 0, 'landlord_amount' => 100, 'contractor_amount' => 100,
            'currency' => 'gbp', 'status' => RepairJobPayment::PAID, 'paid_at' => now(), 'payout_status' => RepairJobPayment::PAYOUT_UNPAID,
        ]);
        $this->app['auth']->forgetGuards();

        [$landlordPayout, $changes] = $this->operation('Landlord records the payout to the contractor', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.registrations.contractors.payouts.sent', $payment), ['payout_reference' => 'X']));
        $this->assertContains($landlordPayout->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$payout, $changes] = $this->operation('Super Admin records the bank transfer to the contractor', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.payouts.sent', $payment), ['payout_reference' => 'BACS-001']));
        $payout->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'repair_job_offer_events' => '+1', 'repair_job_payments' => '~1'], $changes);

        [$payoutAgain, $changes] = $this->operation('Super Admin records the same transfer again', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.payouts.sent', $payment), ['payout_reference' => 'BACS-002']));
        $payoutAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        // A second job: Super Admin closes a stale invitation, and Ada cancels after award.
        [$owner2, $account2, $repair2] = $this->sentRepair([$ada, $bob]);
        $ada2 = $this->offerFor($repair2, $ada);
        $bob2 = $this->offerFor($repair2, $bob);

        [$close, $changes] = $this->operation("Super Admin closes Bob's open invitation", 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.jobs.override', $bob2), ['action' => 'close', 'note' => 'Contractor unreachable']));
        $close->assertSessionHas('success');
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);
        $this->app['auth']->forgetGuards();

        $this->quote($ada, $ada2);
        $this->award($owner2, $account2, $ada2);

        [$cancel, $changes] = $this->operation('Ada cancels the awarded job', 'contractor', fn () => $this->actingAs($ada)->post(route('contractor.jobs.cancel', $ada2), ['reason' => 'Van broke down']));
        $cancel->assertSessionHas('success');
        $this->assertNull($repair2->fresh()->awarded_offer_id);
        $this->assertChanges(['conversations' => '~1', 'messages' => '+1', 'notification_logs' => '+2', 'notifications' => '+1', 'repair_contractor_requests' => '~1', 'repair_issues' => '~1', 'repair_job_offer_events' => '+1', 'repair_job_offers' => '~1'], $changes);
    }

    // ------------------------------------------------------------------ compliance check

    public function test_engineer_runs_a_gas_safety_check(): void
    {
        $admin = $this->admin();
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        $gas = (int) DB::table('compliance_types')->where('alias', 'gas')->value('id');
        $gus = $this->contractor('Gus', ['gas']);
        $gail = $this->contractor('Gail', ['gas']);
        $this->as($owner, $account)->post(route('admin.compliance.bookings.store'), ['property_id' => $property->id, 'compliance_type_id' => $gas])->assertRedirect();
        $booking = ComplianceBooking::query()->where('property_id', $property->id)->firstOrFail();
        $this->as($owner, $account)->post(route('admin.compliance.bookings.send', $booking), ['contractor_ids' => [$gus->id, $gail->id]])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $offer = ComplianceJobOffer::query()->where('compliance_booking_id', $booking->id)->where('contractor_user_id', $gus->id)->firstOrFail();
        $gailOffer = ComplianceJobOffer::query()->where('compliance_booking_id', $booking->id)->where('contractor_user_id', $gail->id)->firstOrFail();
        $slot = now()->addDays(3)->setTime(9, 30);
        $quote = fn (User $user, ComplianceJobOffer $o) => $this->actingAs($user)->post(route('contractor.jobs.compliance.quote', $o), [
            'pricing_type' => 'fixed', 'amount' => 90, 'materials' => 'included', 'visit_slots' => [$slot->format('Y-m-d\TH:i')],
        ]);

        [$cross, $changes] = $this->operation("Gail quotes on Gus's invitation", 'other contractor', fn () => $quote($gail, $offer));
        $cross->assertForbidden();
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$ask, $changes] = $this->operation('Gus asks the landlord a question', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.message', $offer), ['body' => 'Where is the meter?']));
        $ask->assertSessionHas('success');
        $this->assertChanges(['compliance_job_messages' => '+1', 'notifications' => '+1'], $changes);

        [$sent, $changes] = $this->operation('Gus quotes £90 for the gas safety check', 'contractor', fn () => $quote($gus, $offer));
        $sent->assertSessionHas('success');
        $this->assertChanges(['compliance_job_offers' => '~1', 'notifications' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        [$decline, $changes] = $this->operation('Gail declines the invitation', 'contractor', fn () => $this->actingAs($gail)->post(route('contractor.jobs.compliance.decline', $gailOffer), ['decline_reason' => 'Booked up']));
        $decline->assertRedirect(route('contractor.jobs.index'));
        $this->assertChanges(['compliance_job_offers' => '~1'], $changes);

        [$declineAgain, $changes] = $this->operation('Gail declines again', 'contractor', fn () => $this->actingAs($gail)->post(route('contractor.jobs.compliance.decline', $gailOffer)));
        $declineAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        $this->as($owner, $account)->post(route('admin.compliance.bookings.accept', [$booking, $offer]), ['revision' => (int) $offer->fresh()->revision])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$lateMsg, $changes] = $this->operation('Gus uses the question box after award', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.message', $offer), ['body' => 'Hi']));
        $lateMsg->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$schedule, $changes] = $this->operation('Gus sets the visit time', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.progress', $offer), ['step' => 'schedule', 'scheduled_for' => $slot->copy()->addHour()->format('Y-m-d\TH:i')]));
        $schedule->assertSessionHas('success');
        $this->assertChanges(['compliance_job_offers' => '~1', 'notifications' => '+1'], $changes);

        [$extra, $changes] = $this->operation('Gus asks for £30 of extra work', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.variation', $offer), ['amount' => 30, 'reason' => 'Second appliance']));
        $extra->assertSessionHas('success');
        $variation = $offer->variations()->latest('id')->firstOrFail();
        $this->assertChanges(['compliance_job_variations' => '+1', 'notifications' => '+1'], $changes);

        [$withdraw, $changes] = $this->operation('Gus withdraws the extra work request', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.variation.withdraw', [$offer, $variation])));
        $withdraw->assertSessionHas('success');
        $this->assertChanges(['compliance_job_variations' => '~1', 'notifications' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        $offered = now()->addDays(5)->setTime(10, 0);
        $this->as($owner, $account)->post(route('admin.compliance.bookings.reschedule', [$booking, $offer]), ['slots' => [$offered->format('Y-m-d\TH:i')]])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$notOffered, $changes] = $this->operation('Gus accepts a time the landlord did not offer', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.reschedule', $offer), ['slot' => now()->addDays(6)->format('Y-m-d\TH:i')]));
        $notOffered->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$accept, $changes] = $this->operation("Gus accepts the landlord's new time", 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.reschedule', $offer), ['slot' => $offered->format('Y-m-d\TH:i')]));
        $accept->assertSessionHas('success');
        $this->assertChanges(['compliance_job_offers' => '~1', 'notifications' => '+1'], $changes);

        [$start, $changes] = $this->operation('Gus starts the check', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.progress', $offer), ['step' => 'start']));
        $start->assertSessionHas('success');
        $this->assertChanges(['compliance_job_offers' => '~1', 'notifications' => '+1'], $changes);

        [$noCert, $changes] = $this->operation('Gus marks the check complete without a certificate', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.progress', $offer), ['step' => 'complete']));
        $noCert->assertSessionHasErrors('certificate');
        $this->assertNoDataChanged($changes);

        [$complete, $changes] = $this->operation('Gus files the certificate and marks the check complete', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.progress', $offer), [
            'step' => 'complete', 'certificate' => UploadedFile::fake()->create('cp12.pdf', 60, 'application/pdf'),
            'issued_date' => now()->toDateString(), 'expiry_date' => now()->addYear()->toDateString(), 'completion_note' => 'All appliances safe',
        ]));
        $complete->assertSessionHas('success');
        $this->assertChanges(['compliance_job_offers' => '~1', 'compliance_records' => '+1', 'documents' => '+1', 'notifications' => '+1', 'uploads' => '+1'], $changes);

        [$reschedule, $changes] = $this->operation('Gus sets a new visit time on the finished check', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.progress', $offer), ['step' => 'schedule', 'scheduled_for' => now()->addDays(9)->format('Y-m-d\TH:i')]));
        $reschedule->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$early, $changes] = $this->operation('Gus invoices before the landlord confirms', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.invoice.store', $offer)));
        $early->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        $this->as($owner, $account)->post(route('admin.compliance.bookings.confirm', [$booking, $offer]))->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$invoice, $changes] = $this->operation('Gus sends the invoice', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.invoice.store', $offer)));
        $invoice->assertRedirect(route('contractor.jobs.compliance.invoice', $offer));
        $this->assertChanges(['compliance_job_invoices' => '+1', 'compliance_job_offers' => '~1', 'notifications' => '+1'], $changes);

        [$invoiceAgain, $changes] = $this->operation('Gus sends a second invoice', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.invoice.store', $offer)));
        $invoiceAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$cancelDone, $changes] = $this->operation('Gus cancels the finished check', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.cancel', $offer), ['reason' => 'x']));
        $cancelDone->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$dispute, $changes] = $this->operation('Gus disputes the check', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.dispute', $offer), ['reason' => 'Invoice unpaid']));
        $dispute->assertSessionHas('success');
        $this->assertChanges(['compliance_job_offers' => '~1', 'notifications' => '+1'], $changes);

        [$disputeAgain, $changes] = $this->operation('Gus disputes the check again', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.dispute', $offer), ['reason' => 'Still unpaid']));
        $disputeAgain->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$landlordResolve, $changes] = $this->operation('Landlord resolves the dispute through the admin route', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.registrations.contractors.jobs.compliance.resolve', $offer), ['note' => 'Paid']));
        $this->assertContains($landlordResolve->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$resolve, $changes] = $this->operation('Super Admin resolves the compliance dispute', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.jobs.compliance.resolve', $offer), ['note' => 'Landlord paid']));
        $resolve->assertSessionHas('success');
        $this->assertChanges(['compliance_job_offers' => '~1', 'notifications' => '+2'], $changes);

        $payment = ComplianceJobPayment::create([
            'compliance_job_invoice_id' => $offer->fresh()->invoice->id, 'account_id' => $account->id, 'paid_by' => $owner->id, 'gross_amount' => 90,
            'commission_percent' => 0, 'commission_bearer' => 'contractor', 'commission_amount' => 0, 'landlord_amount' => 90, 'contractor_amount' => 90,
            'currency' => 'gbp', 'status' => ComplianceJobPayment::PAID, 'paid_at' => now(), 'payout_status' => ComplianceJobPayment::PAYOUT_UNPAID,
        ]);

        [$payout, $changes] = $this->operation('Super Admin records the transfer for the check', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.registrations.contractors.payouts.compliance', $payment), ['payout_reference' => 'BACS-GAS-1']));
        $payout->assertSessionHas('success');
        $this->assertChanges(['compliance_job_payments' => '~1', 'notifications' => '+1'], $changes);
        $this->app['auth']->forgetGuards();

        // A second booking that the engineer cancels after award.
        $booking2 = ComplianceBooking::create(['account_id' => $account->id, 'property_id' => $property->id, 'compliance_type_id' => $gas, 'trade' => 'gas', 'status' => ComplianceBooking::DRAFT]);
        $this->as($owner, $account)->post(route('admin.compliance.bookings.send', $booking2), ['contractor_ids' => [$gus->id]])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $offer2 = ComplianceJobOffer::query()->where('compliance_booking_id', $booking2->id)->firstOrFail();
        $quote($gus, $offer2)->assertSessionHas('success');
        $this->app['auth']->forgetGuards();
        $this->as($owner, $account)->post(route('admin.compliance.bookings.accept', [$booking2, $offer2]), ['revision' => (int) $offer2->fresh()->revision])->assertSessionHas('success');
        $this->app['auth']->forgetGuards();

        [$cancel, $changes] = $this->operation('Gus cancels a booked check', 'contractor', fn () => $this->actingAs($gus)->post(route('contractor.jobs.compliance.cancel', $offer2), ['reason' => 'Ill']));
        $cancel->assertSessionHas('success');
        $this->assertSame(ComplianceBooking::SENT, $booking2->fresh()->status);
        $this->assertChanges(['compliance_bookings' => '~1', 'compliance_job_offers' => '~1', 'conversations' => '~1', 'messages' => '+1', 'notifications' => '+1'], $changes);
    }
}
