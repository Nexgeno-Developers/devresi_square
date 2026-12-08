<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Fixes from the 2026-12-08 production-readiness review.
 */
class ProductionReadinessFixesHttpTest extends TestCase
{
    public function test_staff_without_staff_permissions_cannot_create_or_update_staff(): void
    {
        [, $accountId] = $this->createAccountUser('Estate Agent', 'estate_agent_company', 'owner');
        $staffMember = $this->addMember($accountId, 'staff');

        $session = ['current_account_id' => $accountId];

        $this->actingAs($staffMember)->withSession($session)
            ->post(route('staffs.store'), ['first_name' => 'Sneaky'])
            ->assertForbidden();

        $this->actingAs($staffMember)->withSession($session)
            ->put(route('staffs.update', 1), ['first_name' => 'Sneaky'])
            ->assertForbidden();
    }

    public function test_staff_without_designation_access_cannot_create_a_designation(): void
    {
        [, $accountId] = $this->createAccountUser('Estate Agent', 'estate_agent_company', 'owner');
        $staffMember = $this->addMember($accountId, 'staff');

        $this->actingAs($staffMember)->withSession(['current_account_id' => $accountId])
            ->post(route('admin.designations.store'), ['name' => 'Everything'])
            ->assertForbidden();
    }

    public function test_tenant_can_view_own_bank_detail_but_not_anyone_elses(): void
    {
        [$owner, $accountId] = $this->createAccountUser('Estate Agent', 'estate_agent_company', 'owner');
        $tenant = $this->addMember($accountId, 'tenant');

        $ownersBank = $this->bankDetail($accountId, $owner->id);
        $tenantsBank = $this->bankDetail($accountId, $tenant->id);
        $session = ['current_account_id' => $accountId];

        $this->actingAs($tenant)->withSession($session)
            ->get(route('admin.bank_details.show', $ownersBank))
            ->assertForbidden();

        $this->actingAs($tenant)->withSession($session)
            ->get(route('admin.bank_details.show', $tenantsBank))
            ->assertOk();

        $this->actingAs($owner)->withSession($session)
            ->get(route('admin.bank_details.show', $tenantsBank))
            ->assertOk();
    }

    public function test_tenant_on_an_agency_account_is_kept_out_of_invoices_work_orders_and_offers(): void
    {
        [, $accountId] = $this->createAccountUser('Estate Agent', 'estate_agent_company', 'owner');
        $tenant = $this->addMember($accountId, 'tenant');
        $session = ['current_account_id' => $accountId];

        $this->actingAs($tenant)->withSession($session)
            ->post(route('admin.invoices.mark_paid', 1))
            ->assertForbidden();

        $this->actingAs($tenant)->withSession($session)
            ->post(route('admin.work_orders.store'), [])
            ->assertForbidden();

        $this->actingAs($tenant)->withSession($session)
            ->get(route('admin.offers.index'))
            ->assertForbidden();
    }

    public function test_invoice_address_block_escapes_user_entered_values(): void
    {
        [$owner, $accountId] = $this->createAccountUser('Estate Agent', 'estate_agent_company', 'owner');
        $tenant = $this->addMember($accountId, 'tenant');
        $tenant->forceFill([
            'name' => '<script>alert(1)</script>',
            'address_line_1' => '<img src=x onerror=alert(2)>',
        ])->save();

        $this->actingAs($owner);
        session(['current_account_id' => $accountId]);

        $html = get_user_address_name_by_id($tenant->id);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_profile_picture_is_named_from_its_content_not_the_uploaded_extension(): void
    {
        Storage::fake('public');
        [$owner, $accountId] = $this->createAccountUser('Estate Agent', 'estate_agent_company', 'owner');

        // A real image renamed to .html must not be stored as .html.
        $file = UploadedFile::fake()->image('avatar.png')->size(10);
        $renamed = new UploadedFile($file->getPathname(), 'avatar.html', 'image/png', null, true);

        $this->actingAs($owner)->withSession(['current_account_id' => $accountId])
            ->post(route('admin.users.profile.update'), [
                'title' => 'Mr',
                'first_name' => 'Pic',
                'last_name' => 'Test',
                'emails' => [$owner->email],
                'primary_email' => $owner->email,
                'phones' => ['07700900123'],
                'primary_phone' => '07700900123',
                'address_line_1' => '1 Test Street',
                'postcode' => 'E1 6AN',
                'city' => 'London',
                'profile_picture' => $renamed,
            ])
            ->assertRedirect(route('admin.users.profile.show'));

        $path = (string) $owner->fresh()->profile_picture;
        $this->assertNotSame('', $path, 'The picture was not saved.');
        $this->assertStringEndsWith('.png', $path);
    }

    public function test_the_upload_wipe_route_is_gone(): void
    {
        $admin = User::create([
            'name' => 'Wipe check '.uniqid(),
            'email' => 'wipe-'.uniqid().'@resisquare.test',
            'password' => bcrypt('password'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));

        $this->actingAs($admin)->get('/all-file')->assertNotFound();
    }

    public function test_signup_codes_are_only_texted_to_uk_mobiles(): void
    {
        $base = [
            'first_name' => 'Sms',
            'last_name' => 'Check',
            'email' => 'sms-'.uniqid().'@gmail.com',
            'type' => 'landlord',
            'verify_via' => 'phone',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];

        $this->post(route('register.post'), $base + ['phone' => '+15005550006'])
            ->assertSessionHasErrors('phone');

        $this->post(route('register.post'), $base + ['phone' => '07700 900123'])
            ->assertSessionDoesntHaveErrors('phone');
    }

    public function test_staff_and_role_deletes_no_longer_work_from_a_plain_link(): void
    {
        [$owner, $accountId] = $this->createAccountUser('Estate Agent', 'estate_agent_company', 'owner');
        $session = ['current_account_id' => $accountId];

        $this->actingAs($owner)->withSession($session)
            ->get('/admin/staffs/destroy/1')
            ->assertStatus(405);

        $this->actingAs($owner)->withSession($session)
            ->get('/admin/roles/destroy/1')
            ->assertStatus(405);
    }

    public function test_developer_help_page_is_not_public(): void
    {
        $this->get('/helper')->assertNotFound();
    }

    private function bankDetail(int $accountId, int $userId): int
    {
        return \DB::table('bank_details')->insertGetId([
            'account_id' => $accountId,
            'user_id' => $userId,
            'account_name' => 'Test Holder',
            'account_no' => '12345678',
            'sort_code' => '00-00-00',
            'bank_name' => 'Test Bank',
            'is_active' => 1,
            'is_primary' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addMember(int $accountId, string $memberType): User
    {
        $user = User::create([
            'name' => ucfirst($memberType).' '.uniqid(),
            'email' => $memberType.'-'.uniqid().'@resisquare.test',
            'password' => bcrypt('password'),
            'status' => 1,
        ]);

        \DB::table('account_users')->insert([
            'account_id' => $accountId,
            'user_id' => $user->id,
            'member_type' => $memberType,
            'access_level' => 'full',
            'can_login' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function createAccountUser(string $roleName, string $accountType, string $memberType): array
    {
        $user = User::create([
            'name' => $roleName.' fix '.uniqid(),
            'email' => 'fix-'.uniqid().'@resisquare.test',
            'password' => bcrypt('password'),
            'status' => 1,
        ]);
        $user->assignRole(Role::findOrCreate($roleName, 'web'));

        $accountId = \DB::table('accounts')->insertGetId([
            'owner_user_id' => $user->id,
            'account_type' => $accountType,
            'status' => 'trialing',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \DB::table('account_users')->insert([
            'account_id' => $accountId,
            'user_id' => $user->id,
            'member_type' => $memberType,
            'access_level' => 'full',
            'can_login' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$user, $accountId];
    }
}
