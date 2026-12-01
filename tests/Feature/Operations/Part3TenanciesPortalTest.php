<?php

namespace Tests\Feature\Operations;

use App\Models\Account;
use App\Models\Property;
use App\Models\Tenancy;
use App\Models\TenancyCorrectionRequest;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 3: tenancies, notices, corrections, right to rent, offers, portal access
 * and the tenant's own portal actions. See docs/qa/ops-data-part3-tenancies-portal.md.
 */
class Part3TenanciesPortalTest extends TestCase
{
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part3';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->seedRoles();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_tenancy_create_edit_notice_right_to_rent_and_delete(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenant = $this->portalUser($account, $property, 'tenant');
        $coOwner = $this->portalUser($account, $property, 'owner');
        [$other, $otherAccount] = $this->freshLandlord();
        $otherProperty = $this->property($otherAccount, $other);

        $form = fn (Property $p, array $extra = []) => $extra + [
            'property_id' => $p->id, 'status' => 'Active', 'move_in' => '2026-08-01', 'rent' => 1100, 'deposit' => 1200,
            'frequency' => 'Monthly', 'rent_due_day' => 1, 'term_months' => 12, 'user_id' => [$tenant->id], 'is_main_person' => $tenant->id,
        ];

        [$create, $changes] = $this->operation('Create a tenancy', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.tenancies.store'), $form($property)));
        $this->assertContains($create->getStatusCode(), [200, 302]);
        $tenancy = Tenancy::query()->where('property_id', $property->id)->latest('id')->firstOrFail();
        $this->assertSame($account->id, (int) $tenancy->account_id);
        // The tenancy, its tenant link, the household chat, let status on the property, and the tenant's welcome emails and notices.
        $this->assertChanges([
            'conversation_participants' => '+2', 'conversations' => '+1', 'notification_logs' => '+4', 'notifications' => '+2',
            'properties' => '~1', 'tenancies' => '+1', 'tenant_members' => '+1', 'users' => '~1',
        ], $changes);

        [$crossCreate, $changes] = $this->operation("Create a tenancy on another account's property", 'landlord', fn () => $this->as($owner, $account)->post(route('admin.tenancies.store'), $form($otherProperty)));
        $this->assertContains($crossCreate->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$update, $changes] = $this->operation('Edit the tenancy (rent)', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.tenancies.update', $tenancy->id), $form($property, ['rent' => 1150])));
        $this->assertContains($update->getStatusCode(), [200, 302]);
        $this->assertEquals(1150, (float) $tenancy->fresh()->rent);
        // A rent change asks the tenant to confirm the details again, and tells them.
        $this->assertChanges(['notification_logs' => '+4', 'notifications' => '+2', 'tenancies' => '~1', 'tenant_members' => '~1'], $changes);

        [$crossUpdate, $changes] = $this->operation('Another landlord edits the tenancy', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.tenancies.update', $tenancy->id), $form($property, ['rent' => 1])));
        $this->assertContains($crossUpdate->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$tenantEdit, $changes] = $this->operation('Tenant edits their own tenancy', 'tenant', fn () => $this->as($tenant, $account)->post(route('admin.tenancies.update', $tenancy->id), $form($property, ['rent' => 1])));
        $this->assertContains($tenantEdit->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$coOwnerEdit, $changes] = $this->operation('View-only co-owner edits the tenancy', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.tenancies.update', $tenancy->id), $form($property, ['rent' => 1])));
        $this->assertContains($coOwnerEdit->getStatusCode(), [302, 403]);
        $this->assertEquals(1150, (float) $tenancy->fresh()->rent, 'A view-only co-owner must not change the rent.');
        $this->assertNoDataChanged($changes);

        [$coOwnerNotice, $changes] = $this->operation('View-only co-owner serves a notice', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.tenancies.notices.store', $tenancy->id), [
            'notice_type' => 'possession_notice', 'served_at' => '2026-09-01',
        ]));
        $this->assertContains($coOwnerNotice->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$notice, $changes] = $this->operation('Serve a rent increase notice', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.tenancies.notices.store', $tenancy->id), [
            'notice_type' => 'rent_increase', 'served_at' => '2026-09-01', 'effective_at' => '2026-10-01', 'notes' => 'New rent £1,200',
        ]));
        $notice->assertRedirect();
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'tenancy_notices' => '+1'], $changes);

        [$crossNotice, $changes] = $this->operation('Another landlord serves a notice on this tenancy', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.tenancies.notices.store', $tenancy->id), [
            'notice_type' => 'possession_notice', 'served_at' => '2026-09-01',
        ]));
        $this->assertContains($crossNotice->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        $member = TenantMember::query()->where('tenancy_id', $tenancy->id)->firstOrFail();
        [$rtr, $changes] = $this->operation('Record a right-to-rent check', 'landlord', fn () => $this->as($owner, $account)->put(route('admin.tenancies.right-to-rent.update', [$tenancy->id, $member->id]), [
            'right_to_rent_required' => 1, 'right_to_rent_checked_at' => '2026-07-20', 'right_to_rent_follow_up_due_at' => '2027-07-20',
        ]));
        $this->assertContains($rtr->getStatusCode(), [200, 302]);
        $this->assertChanges(['tenant_members' => '~1'], $changes);

        [$coOwnerRtr, $changes] = $this->operation('View-only co-owner records a right-to-rent check', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->put(route('admin.tenancies.right-to-rent.update', [$tenancy->id, $member->id]), [
            'right_to_rent_required' => 0,
        ]));
        $this->assertContains($coOwnerRtr->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$coOwnerDelete, $changes] = $this->operation('View-only co-owner deletes the tenancy', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.tenancies.delete', $tenancy->id)));
        $this->assertContains($coOwnerDelete->getStatusCode(), [302, 403]);
        $this->assertNotNull(Tenancy::find($tenancy->id));
        $this->assertNoDataChanged($changes);

        [$crossDelete, $changes] = $this->operation('Another landlord deletes the tenancy', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.tenancies.delete', $tenancy->id)));
        $this->assertContains($crossDelete->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        DB::table('rent_invoices')->insert([
            'account_id' => $account->id, 'property_id' => $property->id, 'tenancy_id' => $tenancy->id, 'tenant_user_id' => $tenant->id,
            'invoice_no' => 'OPS-'.uniqid(), 'issue_date' => '2026-08-01', 'due_date' => '2026-08-01', 'amount' => 1150, 'balance' => 0,
            'status' => 'paid', 'created_at' => now(), 'updated_at' => now(),
        ]);
        [$withRent, $changes] = $this->operation('Delete a tenancy that has rent invoices', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.tenancies.delete', $tenancy->id)));
        $withRent->assertStatus(422);
        $this->assertNotNull(Tenancy::find($tenancy->id), 'A let with a rent history is archived, not deleted.');
        $this->assertNoDataChanged($changes);

        DB::table('rent_invoices')->where('tenancy_id', $tenancy->id)->delete();
        [$delete, $changes] = $this->operation('Delete a tenancy with no rent invoices', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.tenancies.delete', $tenancy->id)));
        $this->assertContains($delete->getStatusCode(), [200, 302]);
        $this->assertNull(Tenancy::find($tenancy->id));
        // Portal login closed, household chat archived with a closing message, property back to available.
        $this->assertChanges([
            'account_users' => '~1', 'conversations' => '~1', 'messages' => '+1', 'notification_logs' => '+1', 'notifications' => '+1',
            'properties' => '~1', 'property_participants' => '~1', 'tenancies' => '-1', 'tenant_members' => '~1',
        ], $changes);
    }

    public function test_portal_invite_tenant_actions_corrections_resend_and_revoke(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenancy = Tenancy::create([
            'account_id' => $account->id, 'property_id' => $property->id, 'status' => 'Active', 'move_in' => '2026-08-01',
            'rent' => 900, 'deposit' => 1000, 'frequency' => 'Monthly', 'term_months' => 12,
        ]);
        [$other, $otherAccount] = $this->freshLandlord();
        $email = 'ops.portal.'.uniqid().'@example.com';

        [$invite, $changes] = $this->operation('Invite a tenant to the portal', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.portal-access.invite'), [
            'name' => 'Portal Tenant', 'email' => $email, 'tenancy_id' => $tenancy->id,
        ]));
        $invite->assertRedirect(route('admin.portal-access.index'));
        $tenant = User::query()->where('email', $email)->firstOrFail();
        $this->assertChanges([
            'account_users' => '+1', 'audit_events' => '+1', 'conversation_participants' => '+1', 'model_has_roles' => '+1',
            'notification_logs' => '+1', 'notifications' => '+1', 'password_reset_tokens' => '+1', 'property_participants' => '+1',
            'tenant_members' => '+1', 'users' => '+1',
        ], $changes);

        [$again, $changes] = $this->operation('Invite the same tenant again', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.portal-access.invite'), [
            'name' => 'Portal Tenant', 'email' => $email, 'tenancy_id' => $tenancy->id,
        ]));
        $again->assertSessionHasErrors('email');
        $this->assertNoDataChanged($changes);

        [$crossInvite, $changes] = $this->operation("Invite a tenant to another account's tenancy", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.portal-access.invite'), [
            'name' => 'Sneaky', 'email' => 'sneaky.'.uniqid().'@example.com', 'tenancy_id' => $tenancy->id,
        ]));
        $this->assertContains($crossInvite->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$tenantInvite, $changes] = $this->operation('Tenant invites someone to the portal', 'tenant', fn () => $this->as($tenant, $account)->post(route('admin.portal-access.invite'), [
            'name' => 'Friend', 'email' => 'friend.'.uniqid().'@example.com', 'tenancy_id' => $tenancy->id,
        ]));
        $this->assertContains($tenantInvite->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        $tenant->forceFill(['password' => Hash::make('TenantPass1!')])->save();
        $asTenant = fn () => $this->as($tenant, $account);

        [$confirm, $changes] = $this->operation('Tenant confirms the tenancy details', 'tenant', fn () => $asTenant()->post(route('tenant.tenancy.confirm'), ['tenancy_id' => $tenancy->id]));
        $confirm->assertRedirect();
        $this->assertChanges(['tenant_members' => '~1'], $changes);

        [$correction, $changes] = $this->operation('Tenant asks for a correction (rent)', 'tenant', fn () => $asTenant()->post(route('tenant.tenancy.correction'), [
            'tenancy_id' => $tenancy->id, 'message' => 'Rent agreed was £850', 'fields' => ['rent'], 'suggested' => ['rent' => '850'],
        ]));
        $correction->assertRedirect();
        $request = TenancyCorrectionRequest::query()->where('tenancy_id', $tenancy->id)->latest('id')->firstOrFail();
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'tenancy_correction_requests' => '+1', 'tenant_members' => '~1'], $changes);

        [$crossApprove, $changes] = $this->operation('Another landlord approves the correction', 'other landlord', fn () => $this->as($other, $otherAccount)
            ->post(route('admin.tenancies.correction-requests.approve', [$tenancy->id, $request->id]), ['rent' => 1]));
        $this->assertContains($crossApprove->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$approve, $changes] = $this->operation('Approve the correction', 'landlord', fn () => $this->as($owner, $account)
            ->post(route('admin.tenancies.correction-requests.approve', [$tenancy->id, $request->id]), ['rent' => 850, 'landlord_note' => 'Agreed']));
        $approve->assertRedirect();
        $this->assertEquals(850, (float) $tenancy->fresh()->rent);
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'tenancies' => '~1', 'tenancy_correction_requests' => '~1', 'tenant_members' => '~1'], $changes);

        $asTenant()->post(route('tenant.tenancy.correction'), [
            'tenancy_id' => $tenancy->id, 'message' => 'Deposit was lower', 'fields' => ['deposit'], 'suggested' => ['deposit' => '500'],
        ])->assertRedirect();
        $second = TenancyCorrectionRequest::query()->where('tenancy_id', $tenancy->id)->latest('id')->firstOrFail();
        [$reject, $changes] = $this->operation('Reject a correction', 'landlord', fn () => $this->as($owner, $account)
            ->post(route('admin.tenancies.correction-requests.reject', [$tenancy->id, $second->id]), ['landlord_note' => 'The deposit is right']));
        $reject->assertRedirect();
        $this->assertEquals(1000, (float) $tenancy->fresh()->deposit);
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'tenancy_correction_requests' => '~1', 'tenant_members' => '~1'], $changes);

        [$profile, $changes] = $this->operation('Tenant updates their profile (same email)', 'tenant', fn () => $asTenant()->post(route('tenant.profile.update'), [
            'first_name' => 'Pat', 'last_name' => 'Tenant', 'email' => $email, 'phone' => '07700900222',
        ]));
        $profile->assertRedirect();
        $this->assertChanges(['users' => '~1'], $changes);

        [$wrongPw, $changes] = $this->operation('Tenant changes password with the wrong current one', 'tenant', fn () => $asTenant()->post(route('tenant.profile.password'), [
            'current_password' => 'nope', 'new_password' => 'NewTenant1!', 'new_password_confirmation' => 'NewTenant1!',
        ]));
        $wrongPw->assertRedirect();
        $this->assertTrue(Hash::check('TenantPass1!', $tenant->fresh()->password));
        $this->assertNoDataChanged($changes);

        [$password, $changes] = $this->operation('Tenant changes password', 'tenant', fn () => $asTenant()->post(route('tenant.profile.password'), [
            'current_password' => 'TenantPass1!', 'new_password' => 'NewTenant1!', 'new_password_confirmation' => 'NewTenant1!',
        ]));
        $password->assertRedirect();
        $this->assertTrue(Hash::check('NewTenant1!', $tenant->fresh()->password));
        $this->assertChanges(['notification_logs' => '+1', 'notifications' => '+1', 'users' => '~1'], $changes, 'A security notice goes out when the password changes.');

        $eventKey = collect(array_keys(config('crm_notifications.events', [])))->first(fn ($key) => str_starts_with($key, 'rent.') || str_starts_with($key, 'repair.'));
        [$pref, $changes] = $this->operation('Tenant turns off one email notification', 'tenant', fn () => $asTenant()->put(route('tenant.notifications.update'), [
            'preferences' => [['event_key' => $eventKey, 'email_enabled' => 0, 'in_app_enabled' => 1]],
        ]));
        $this->assertContains($pref->getStatusCode(), [200, 302]);
        $this->assertChanges(['notification_preferences' => '+1'], $changes);

        $foreign = Tenancy::create(['account_id' => $account->id, 'property_id' => $this->property($account, $owner)->id, 'status' => 'Active', 'move_in' => '2026-08-01', 'rent' => 1, 'deposit' => 1]);
        [$otherTenancy, $changes] = $this->operation('Tenant confirms a tenancy that is not theirs', 'tenant', fn () => $asTenant()->post(route('tenant.tenancy.confirm'), ['tenancy_id' => $foreign->id]));
        $this->assertContains($otherTenancy->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);

        [$crossResend, $changes] = $this->operation('Another landlord resends this tenant an invite', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.portal-access.resend', $tenant->id)));
        $this->assertContains($crossResend->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$resend, $changes] = $this->operation('Resend the portal invite', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.portal-access.resend', $tenant->id)));
        $resend->assertRedirect();
        $this->assertChanges(['notification_logs' => '+1', 'notifications' => '+1'], $changes, 'Old set-password links are replaced by a new one.');

        [$crossRevoke, $changes] = $this->operation("Another landlord revokes this tenant's access", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.portal-access.revoke', $tenant->id)));
        $this->assertContains($crossRevoke->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$revoke, $changes] = $this->operation('Revoke portal access', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.portal-access.revoke', $tenant->id)));
        $revoke->assertRedirect();
        $this->assertFalse((bool) DB::table('account_users')->where('account_id', $account->id)->where('user_id', $tenant->id)->value('can_login'));
        $this->assertChanges([
            'account_users' => '~1', 'audit_events' => '+1', 'notification_logs' => '+1', 'notifications' => '+1',
            'property_participants' => '~1', 'tenant_members' => '~1',
        ], $changes);

        [$afterRevoke, $changes] = $this->operation('Revoked tenant confirms details', 'tenant', fn () => $asTenant()->post(route('tenant.tenancy.confirm'), ['tenancy_id' => $tenancy->id]));
        $this->assertContains($afterRevoke->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
    }

    public function test_offers_are_closed_to_landlord_workspaces(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);

        [$offer, $changes] = $this->operation('Landlord creates an offer', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.offers.store'), [
            'property_id' => $property->id, 'price' => 900, 'deposit' => 1000, 'term' => '12 months', 'moveInDate' => '2026-08-01',
        ]));
        $this->assertContains($offer->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes, 'Offers are an agency feature and are closed to landlord accounts.');
    }

    public function test_a_co_owner_with_edit_access_can_still_manage_tenancies(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenant = $this->portalUser($account, $property, 'tenant');
        $editor = $this->portalUser($account, $property, 'owner', 'edit');
        $elsewhere = $this->property($account, $owner);

        $form = fn (Property $p) => [
            'property_id' => $p->id, 'status' => 'Active', 'move_in' => '2026-08-01', 'rent' => 700, 'deposit' => 700,
            'frequency' => 'Monthly', 'user_id' => [$tenant->id], 'is_main_person' => $tenant->id,
        ];

        [$create, $changes] = $this->operation('Co-owner with edit access creates a tenancy on their property', 'portal co-owner (edit)', fn () => $this->as($editor, $account)->post(route('admin.tenancies.store'), $form($property)));
        $this->assertContains($create->getStatusCode(), [200, 302]);
        $this->assertSame(1, Tenancy::query()->where('property_id', $property->id)->count());
        $this->assertArrayHasKey('tenancies', $changes);

        [$other, $changes] = $this->operation('Co-owner with edit access creates a tenancy on a property they were not given', 'portal co-owner (edit)', fn () => $this->as($editor, $account)->post(route('admin.tenancies.store'), $form($elsewhere)));
        $other->assertForbidden();
        $this->assertNoDataChanged($changes);
    }
}
