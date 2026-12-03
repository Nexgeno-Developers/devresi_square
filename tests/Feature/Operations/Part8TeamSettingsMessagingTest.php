<?php

namespace Tests\Feature\Operations;

use App\Models\Account;
use App\Models\Designation;
use App\Models\Event;
use App\Models\Staff;
use App\Models\User;
use App\Services\SendSmsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 8: the landlord's team and settings. Shared reference lists and platform
 * settings, designations, branches, staff and their permissions, contacts, the profile, the calendar,
 * notifications and the tenancy chat.
 * See docs/qa/ops-data-part8-team-settings-messaging.md.
 */
class Part8TeamSettingsMessagingTest extends TestCase
{
    use ContractorFixtures;
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part8';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->spy(SendSmsService::class);
        $this->seedRoles();
        Role::findOrCreate('Contractor', 'web');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Staff, branches and custom roles are not on landlord plans. They are tested on an agency account
     * (not part of the launch) whose plan includes them.
     */
    private function teamAgency(): array
    {
        [$owner, $account] = $this->freshLandlord();
        $planId = DB::table('account_subscriptions')->where('account_id', $account->id)->value('plan_id');
        DB::table('plans')->where('id', $planId)->update(['allow_roles_permissions' => 1, 'staff_limit' => 5, 'branch_limit' => 2]);
        $account->forceFill(['account_type' => 'estate_agent_company'])->save();

        return [$owner, $account->fresh()];
    }

    private function permissionId(string $name): int
    {
        return (int) Permission::findOrCreate($name, 'web')->id;
    }

    // ------------------------------------------------------------------ platform lists and settings

    public function test_shared_lists_and_platform_settings_stay_with_super_admin(): void
    {
        $admin = $this->makeUser('Super Admin');
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenant = $this->portalUser($account, $property, 'tenant');
        $contractor = $this->contractor('Ada');
        $documentType = DB::table('document_types')->value('id') ?: DB::table('document_types')->insertGetId(['name' => 'Ops type', 'created_at' => now(), 'updated_at' => now()]);

        $attempts = [
            ['adds a document type', fn () => $this->post(route('admin.document-types.store'), ['name' => 'Ops Lease'])],
            ['renames a shared document type', fn () => $this->put(route('admin.document-types.update', $documentType), ['name' => 'Hacked'])],
            ['deletes a shared document type', fn () => $this->delete(route('admin.document-types.destroy', $documentType))],
            ['adds a note type', fn () => $this->post(route('admin.note-types.store'), ['name' => 'Ops note'])],
            ['adds a tenancy type', fn () => $this->post(route('admin.tenancy_types.store'), ['name' => 'Ops tenancy'])],
            ['adds a job type', fn () => $this->post(route('admin.job_types.store'), ['name' => 'Ops job'])],
            ['adds an event type', fn () => $this->post(route('backend.event_types.store'), ['name' => 'Ops event'])],
            ['adds a user category', fn () => $this->post(route('user-categories.store'), ['name' => 'Ops category'])],
            ['changes platform business settings', fn () => $this->post(route('business_settings.update'), ['types' => ['website_name'], 'website_name' => 'Hacked'])],
            ['edits an SMS template', fn () => $this->put(route('sms-templates.update', 1), ['body' => 'Hacked'])],
            ['adds a transaction category', fn () => $this->post(route('backend.transaction_categories.store'), ['name' => 'Ops'])],
        ];
        foreach ([['landlord', $owner, $account], ['tenant', $tenant, $account], ['contractor', $contractor, null]] as [$role, $user, $as]) {
            foreach ($attempts as [$what, $run]) {
                $name = ucfirst($role).' '.$what;
                [$refused, $changes] = $this->operation($name, $role, function () use ($user, $as, $run) {
                    $as ? $this->as($user, $as) : $this->actingAs($user);

                    return $run();
                });
                $this->assertContains($refused->getStatusCode(), [302, 403, 404], $name);
                $this->assertNoDataChanged($changes, $name);
                $this->app['auth']->forgetGuards();
            }
        }

        [$add, $changes] = $this->operation('Super Admin adds a document type', 'super admin', fn () => $this->actingAs($admin)->post(route('admin.document-types.store'), ['name' => 'Ops Inventory report']));
        $add->assertRedirect();
        $this->assertChanges(['document_types' => '+1'], $changes);
        $added = DB::table('document_types')->where('name', 'Ops Inventory report')->value('id');

        [$rename, $changes] = $this->operation('Super Admin renames it', 'super admin', fn () => $this->actingAs($admin)->put(route('admin.document-types.update', $added), ['name' => 'Ops Check-in inventory']));
        $rename->assertRedirect();
        $this->assertChanges(['document_types' => '~1'], $changes);

        [$delete, $changes] = $this->operation('Super Admin deletes it', 'super admin', fn () => $this->actingAs($admin)->delete(route('admin.document-types.destroy', $added)));
        $this->assertContains($delete->getStatusCode(), [200, 302]);
        $this->assertChanges(['document_types' => '-1'], $changes);
    }

    // ------------------------------------------------------------------ team

    public function test_landlords_have_no_team_features(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $shared = Designation::query()->whereNull('account_id')->orderBy('id')->firstOrFail();
        foreach ([
            ['Landlord adds a designation', fn () => $this->as($owner, $account)->post(route('admin.designations.store'), ['title' => 'Ops Lettings Manager'])],
            ['Landlord adds a branch', fn () => $this->as($owner, $account)->post(route('admin.branches.store'), ['name' => 'Ops Leeds Office'])],
            ['Landlord adds a staff member', fn () => $this->as($owner, $account)->post(route('staffs.store'), [
                'title' => 'Ms', 'first_name' => 'Sam', 'last_name' => 'Staff', 'email' => 'ops-staff-'.uniqid().'@resisquare.test', 'password' => 'Password123!', 'designation_id' => $shared->id,
            ])],
            ['Landlord creates a role', fn () => $this->as($owner, $account)->post(route('roles.store'), ['name' => 'Ops Role', 'permissions' => [1]])],
        ] as [$name, $run]) {
            [$refused, $changes] = $this->operation($name, 'landlord', $run);
            $this->assertContains($refused->getStatusCode(), [302, 403], $name);
            $this->assertNoDataChanged($changes, $name);
        }
    }

    public function test_agency_designations_branches_staff_and_permissions(): void
    {
        [$owner, $account] = $this->teamAgency();
        [$other, $otherAccount] = $this->teamAgency();
        $business = [$this->permissionId('view properties'), $this->permissionId('view tenancies')];
        $roleEditor = $this->permissionId('edit staff role');
        $shared = Designation::query()->whereNull('account_id')->orderBy('id')->firstOrFail();

        [$designation, $changes] = $this->operation('Agency adds a designation with two permissions', 'agency owner', fn () => $this->as($owner, $account)->post(route('admin.designations.store'), ['title' => 'Ops Lettings Manager '.$account->id, 'permissions' => $business]));
        $designation->assertRedirect(route('admin.designations.index'));
        $own = Designation::query()->where('account_id', $account->id)->latest('id')->firstOrFail();
        $this->assertChanges(['designation_has_permissions' => '+2', 'designations' => '+1'], $changes);

        [$escalate, $changes] = $this->operation('Agency gives a designation the "edit staff role" platform permission', 'agency owner', fn () => $this->as($owner, $account)->post(route('admin.designations.store'), ['title' => 'Ops Role Editor', 'permissions' => [$roleEditor]]));
        $escalate->assertForbidden();
        $this->assertNoDataChanged($changes, 'Roles are shared by every account; only Resisquare may hand out role editing.');

        [$escalateEdit, $changes] = $this->operation('Agency adds "edit staff role" to an existing designation', 'agency owner', fn () => $this->as($owner, $account)->put(route('admin.designations.update', $own->id), ['title' => $own->title, 'permissions' => [...$business, $roleEditor]]));
        $escalateEdit->assertForbidden();
        $this->assertNoDataChanged($changes);

        // Another agency's designation, carrying a platform permission (as it could before this fix).
        $foreign = Designation::create(['account_id' => $otherAccount->id, 'title' => 'Ops Agency Role Editor '.uniqid(), 'status' => 'active']);
        $foreign->permissions()->sync([$roleEditor]);

        foreach ([
            ["Agency renames another agency's designation", fn () => $this->as($owner, $account)->put(route('admin.designations.update', $foreign->id), ['title' => 'Hijacked'])],
            ["Agency deletes another agency's designation", fn () => $this->as($owner, $account)->delete(route('admin.designations.destroy', $foreign->id))],
        ] as [$name, $run]) {
            [$refused, $changes] = $this->operation($name, 'agency owner', $run);
            $this->assertContains($refused->getStatusCode(), [302, 403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }

        $staffPayload = fn (array $extra = []) => $extra + [
            'title' => 'Ms', 'first_name' => 'Sam', 'last_name' => 'Staff', 'email' => 'ops-staff-'.uniqid().'@resisquare.test',
            'password' => 'Password123!', 'designation_id' => $own->id,
        ];

        [$foreignStaff, $changes] = $this->operation("Agency adds staff with another agency's designation (and its permissions)", 'agency owner', fn () => $this->as($owner, $account)->post(route('staffs.store'), $staffPayload(['designation_id' => $foreign->id])));
        $this->assertContains($foreignStaff->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes, 'Staff may only use the shared designations or the account\'s own.');

        [$staff, $changes] = $this->operation('Agency adds a staff member', 'agency owner', fn () => $this->as($owner, $account)->post(route('staffs.store'), $staffPayload()));
        $staff->assertRedirect();
        $staffRow = Staff::query()->where('account_id', $account->id)->latest('id')->firstOrFail();
        $this->assertChanges(['account_users' => '+1', 'model_has_roles' => '+1', 'staff' => '+1', 'users' => '+1'], $changes);

        [$custom, $changes] = $this->operation('Agency gives the staff member "edit staff role" directly', 'agency owner', fn () => $this->as($owner, $account)->put(route('staffs.update', $staffRow->id), $staffPayload([
            'email' => $staffRow->user->email, 'password' => null, 'custom_permissions' => [...$business, $roleEditor], 'custom_permissions_submitted' => 1,
        ])));
        $custom->assertForbidden();
        $this->assertFalse($staffRow->user->fresh()->hasDirectPermission('edit staff role'));
        $this->assertNoDataChanged($changes);

        [$narrow, $changes] = $this->operation('Agency narrows the staff member to one permission', 'agency owner', fn () => $this->as($owner, $account)->put(route('staffs.update', $staffRow->id), $staffPayload([
            'email' => $staffRow->user->email, 'password' => null, 'custom_permissions' => [$business[0]], 'custom_permissions_submitted' => 1,
        ])));
        $narrow->assertRedirect();
        $this->assertChanges(['model_has_permissions' => '+1'], $changes);

        [$moveToForeign, $changes] = $this->operation("Agency moves the staff member onto another agency's designation", 'agency owner', fn () => $this->as($owner, $account)->put(route('staffs.update', $staffRow->id), $staffPayload([
            'email' => $staffRow->user->email, 'password' => null, 'designation_id' => $foreign->id,
        ])));
        $this->assertContains($moveToForeign->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);

        [$crossStaff, $changes] = $this->operation("Another agency edits this agency's staff member", 'other agency', fn () => $this->as($other, $otherAccount)->put(route('staffs.update', $staffRow->id), $staffPayload(['email' => $staffRow->user->email, 'designation_id' => $shared->id])));
        $this->assertContains($crossStaff->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);

        $staffRole = Role::findByName('Staff', 'web');
        [$roleEdit, $changes] = $this->operation('Staff member edits the shared "Staff" role', 'staff', fn () => $this->as($staffRow->user->fresh(), $account)->put(route('roles.update', $staffRole->id), ['name' => 'Staff', 'permissions' => [$roleEditor]]));
        $this->assertContains($roleEdit->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
    }

    // ------------------------------------------------------------------ contacts and profile

    public function test_contacts_and_profile(): void
    {
        [$owner, $account] = $this->freshLandlord();
        [$other, $otherAccount] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenant = $this->portalUser($account, $property, 'tenant');

        [$quick, $changes] = $this->operation('Landlord quick-adds a contact', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.users.quick_user_store'), ['name' => 'Quinn Contact', 'email' => 'ops-quick-'.uniqid().'@resisquare.test']));
        $quick->assertOk()->assertJson(['success' => true]);
        $contact = User::query()->where('name', 'Quinn Contact')->latest('id')->firstOrFail();
        $this->assertChanges(['account_users' => '+1', 'model_has_roles' => '+1', 'users' => '+1'], $changes);

        [$quickAdmin, $changes] = $this->operation('Landlord quick-adds a contact as Super Admin', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.users.quick_user_store'), ['name' => 'Evil Admin', 'email' => 'ops-evil-'.uniqid().'@resisquare.test', 'role' => 'Super Admin']));
        $quickAdmin->assertForbidden();
        $this->assertNoDataChanged($changes);

        $update = fn (User $who, Account $as, User $target, array $extra = []) => $this->as($who, $as)->post(route('admin.users.update', $target->id), $extra + [
            'first_name' => 'Quinn', 'last_name' => 'Contact', 'phone' => '07000000000', 'email' => $target->email,
            'address_line_1' => '1 Road', 'postcode' => 'LS1 1AA', 'city' => 'Leeds', 'country' => 'UK', 'status' => 1,
        ]);

        [$crossUpdate, $changes] = $this->operation("Another landlord edits this landlord's contact", 'other landlord', fn () => $update($other, $otherAccount, $contact, ['email' => 'stolen@resisquare.test']));
        $this->assertContains($crossUpdate->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);

        [$tenantUpdate, $changes] = $this->operation('Tenant edits a contact of the account', 'tenant', fn () => $update($tenant, $account, $contact, ['email' => 'tenant-edit@resisquare.test']));
        $this->assertContains($tenantUpdate->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);

        [$edit, $changes] = $this->operation('Landlord edits the contact', 'landlord', fn () => $update($owner, $account, $contact, ['phone' => '07111111111']));
        $edit->assertRedirect();
        $this->assertChanges(['users' => '~1'], $changes);

        [$crossDelete, $changes] = $this->operation("Another landlord removes this landlord's contact", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.users.delete', $contact->id)));
        $this->assertContains($crossDelete->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);

        [$remove, $changes] = $this->operation('Landlord removes the contact from the account', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.users.delete', $contact->id)));
        $remove->assertOk();
        $this->assertNotNull($contact->fresh(), 'Only Super Admin deletes a login; a landlord removes the membership.');
        $this->assertChanges(['account_users' => '-1'], $changes);

        [$self, $changes] = $this->operation('Landlord deletes their own login', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.users.delete', $owner->id)));
        $this->assertContains($self->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$wrong, $changes] = $this->operation('Landlord changes password with the wrong current password', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.users.profile.password'), ['current_password' => 'Wrong123!', 'new_password' => 'NewPassword123!', 'new_password_confirmation' => 'NewPassword123!']));
        $wrong->assertRedirect();
        $this->assertNoDataChanged($changes);

        [$password, $changes] = $this->operation('Landlord changes their password', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.users.profile.password'), ['current_password' => 'Password123!', 'new_password' => 'NewPassword123!', 'new_password_confirmation' => 'NewPassword123!']));
        $password->assertRedirect(route('admin.users.profile.show'));
        $this->assertTrue(Hash::check('NewPassword123!', $owner->fresh()->password));
        $this->assertChanges(['users' => '~1'], $changes);
    }

    // ------------------------------------------------------------------ calendar, notifications, chat

    public function test_calendar_notifications_and_the_tenancy_chat(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner');
        $outsider = $this->makeUser('Tenant');
        $start = now()->addDays(5)->setTime(10, 0);

        [$event, $changes] = $this->operation('Landlord books a viewing and invites the tenant', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.events.store'), [
            'title' => 'Ops inspection', 'start_datetime' => $start->toDateTimeString(), 'end_datetime' => $start->copy()->addHour()->toDateTimeString(),
            'property_ids' => [$property->id], 'invite_ids' => [$tenant->id], 'visible_to_tenant' => 1,
        ]));
        $this->assertContains($event->getStatusCode(), [200, 201, 302]);
        $eventRow = Event::query()->where('account_id', $account->id)->where('title', 'Ops inspection')->firstOrFail();
        $this->assertChanges(['event_responses' => '+1', 'eventables' => '+2', 'events' => '+1', 'notification_logs' => '+2', 'notifications' => '+1'], $changes);

        [$foreignInvite, $changes] = $this->operation('Landlord invites someone outside the account', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.events.store'), [
            'title' => 'Ops outsider', 'start_datetime' => $start->toDateTimeString(), 'end_datetime' => $start->copy()->addHour()->toDateTimeString(), 'invite_ids' => [$outsider->id],
        ]));
        $this->assertContains($foreignInvite->getStatusCode(), [302, 403, 422]);
        $this->assertNoDataChanged($changes);

        $move = fn (User $who, Account $as) => $this->as($who, $as)->post(route('backend.events.updateInstance', $eventRow), [
            'start_datetime' => $start->copy()->addDay()->toDateTimeString(), 'end_datetime' => $start->copy()->addDay()->addHour()->toDateTimeString(), 'form_action' => 'updateInstance',
        ]);
        $cancel = fn (User $who, Account $as) => $this->as($who, $as)->post(route('backend.events.cancelInstance', $eventRow->id), ['choice_action' => 'single', 'occurrence_start' => $start->toDateTimeString()]);

        foreach ([
            ['Another landlord moves the event', 'other landlord', fn () => $move($other, $otherAccount)],
            ['Tenant moves the landlord\'s event', 'tenant', fn () => $move($tenant, $account)],
            ['View-only co-owner moves the event', 'portal co-owner (view)', fn () => $move($coOwner, $account)],
            ['Tenant cancels the landlord\'s event', 'tenant', fn () => $cancel($tenant, $account)],
            ['Another landlord cancels the event', 'other landlord', fn () => $cancel($other, $otherAccount)],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [302, 403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }

        [$moved, $changes] = $this->operation('Landlord moves the event a day later', 'landlord', fn () => $move($owner, $account));
        $this->assertContains($moved->getStatusCode(), [200, 302]);
        $this->assertChanges(['event_instance_changes' => '+3', 'event_responses' => '~1', 'events' => '~1', 'notification_logs' => '+2', 'notifications' => '+1'], $changes);

        [$respond, $changes] = $this->operation('Tenant accepts the invitation', 'tenant', fn () => $this->as($tenant, $account)->post(route('tenant.calendar.respond', $eventRow), ['response' => 'accepted']));
        $this->assertContains($respond->getStatusCode(), [200, 302]);
        $this->assertChanges(['event_responses' => '~1', 'events' => '~1'], $changes);

        [$cancelled, $changes] = $this->operation('Landlord cancels the event', 'landlord', fn () => $cancel($owner, $account));
        $cancelled->assertOk();
        $this->assertChanges(['events' => '~1', 'notification_logs' => '+2', 'notifications' => '+1'], $changes);

        // Notifications
        $notification = DB::table('notifications')->where('notifiable_id', $tenant->id)->where('account_id', $account->id)->value('id');
        $this->assertNotNull($notification, 'The tenant was told about the event.');

        [$readOther, $changes] = $this->operation("Landlord marks the tenant's notification read", 'landlord', fn () => $this->as($owner, $account)->post(route('backend.notifications.read', $notification)));
        $readOther->assertNotFound();
        $this->assertNoDataChanged($changes);

        [$read, $changes] = $this->operation('Tenant marks their notification read', 'tenant', fn () => $this->as($tenant, $account)->post(route('backend.notifications.read', $notification)));
        $read->assertOk();
        $this->assertChanges(['notifications' => '~1'], $changes);

        [$readAll, $changes] = $this->operation('Landlord marks all notifications read', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.notifications.read_all')));
        $readAll->assertOk();
        $this->assertNoDataChanged($changes);

        $eventKey = DB::table('notification_preferences')->value('event_key') ?: 'repair.reported';
        [$tenantAccountPrefs, $changes] = $this->operation('Tenant changes the account-wide notification settings', 'tenant', fn () => $this->as($tenant, $account)->put(route('backend.notifications.preferences.update'), ['scope' => 'account', 'timezone' => 'Asia/Tokyo']));
        $this->assertContains($tenantAccountPrefs->getStatusCode(), [302, 403, 422]);
        $this->assertNoDataChanged($changes);

        [$prefs, $changes] = $this->operation('Landlord changes the account time zone', 'landlord', fn () => $this->as($owner, $account)->put(route('backend.notifications.preferences.update'), ['scope' => 'account', 'timezone' => 'Europe/Dublin']));
        $this->assertContains($prefs->getStatusCode(), [200, 302]);
        $this->assertChanges(['accounts' => '~1'], $changes);

        // Tenancy chat
        $chat = \App\Models\Conversation::query()->whereHas('participants', fn ($q) => $q->where('party_type', 'account')->where('party_id', $account->id))->latest('id')->firstOrFail();

        [$landlordSays, $changes] = $this->operation('Landlord writes in the tenancy chat', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.messages.send', $chat), ['body' => 'Inspection on Friday']));
        $landlordSays->assertRedirect();
        $this->assertChanges(['conversation_reads' => '+1', 'conversations' => '~1', 'messages' => '+1', 'notifications' => '+1'], $changes);

        [$tenantSays, $changes] = $this->operation('Tenant replies in the tenancy chat', 'tenant', fn () => $this->as($tenant, $account)->post(route('portal.messages.send', $chat), ['body' => 'Fine by me']));
        $tenantSays->assertRedirect();
        $this->assertChanges(['conversation_reads' => '+1', 'conversations' => '~1', 'messages' => '+1', 'notifications' => '+1'], $changes);

        foreach ([
            ['Another landlord writes in the chat', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.messages.send', $chat), ['body' => 'Hello'])],
            ['View-only co-owner writes in the tenancy chat', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('portal.messages.send', $chat), ['body' => 'Hello'])],
        ] as [$name, $role, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertContains($refused->getStatusCode(), [403, 404], $name);
            $this->assertNoDataChanged($changes, $name);
        }

        [$report, $changes] = $this->operation('Tenant reports the chat to support', 'tenant', fn () => $this->as($tenant, $account)->post(route('portal.messages.report', $chat), ['note' => 'Ops test report']));
        $report->assertRedirect();
        $this->assertNoDataChanged($changes);
    }
}
