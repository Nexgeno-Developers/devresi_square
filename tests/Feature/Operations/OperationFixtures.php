<?php

namespace Tests\Feature\Operations;

use App\Models\Account;
use App\Models\Property;
use App\Models\Registration;
use App\Models\User;
use App\Services\Saas\PortalAccessService;
use App\Services\Saas\StripeCheckoutService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * People and records shared by the operations-pass tests.
 */
trait OperationFixtures
{
    protected function seedRoles(): void
    {
        foreach (['Landlord', 'Tenant', 'Contractor', 'Super Admin', 'Owner', 'Staff'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    protected function landlordPayload(string $email): array
    {
        return [
            'first_name' => 'Ops', 'last_name' => 'Landlord', 'email' => $email, 'phone' => '', 'type' => 'landlord',
            'verify_via' => 'email', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'plan_id' => $this->planId(), 'billing_cycle' => 'monthly', 'account_type' => 'landlord',
        ];
    }

    protected function planId(): int
    {
        return (int) (DB::table('plans')->where('is_active', 1)->where('target_account_type', 'landlord')->value('id')
            ?: DB::table('plans')->insertGetId([
                'code' => 'ops-'.uniqid(), 'name' => 'Ops Landlord', 'target_account_type' => 'landlord',
                'monthly_price_minor' => 2900, 'annual_price_minor' => 29000, 'currency' => 'GBP', 'trial_days' => 7,
                'property_limit' => 5, 'branch_limit' => 0, 'staff_limit' => 0, 'property_manager_limit' => 0,
                'allow_contact_login' => 1, 'is_active' => 1, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]));
    }

    protected function makeUser(string $role, string $password = 'Password123!'): User
    {
        $user = User::create([
            'name' => 'Ops '.$role, 'first_name' => 'Ops', 'last_name' => $role,
            'email' => 'ops-'.str_replace(' ', '', strtolower($role)).'-'.uniqid().'@resisquare.test',
            'password' => Hash::make($password), 'status' => 1, 'can_login' => 1,
        ]);
        $user->assignRole($role);

        return $user;
    }

    /**
     * A landlord made by the real sign-up flow, so the account is exactly what a new customer gets.
     *
     * @return array{0: User, 1: Account}
     */
    protected function freshLandlord(): array
    {
        $email = 'ops.fresh.'.uniqid().'@gmail.com';
        $this->post(route('register.post'), $this->landlordPayload($email))->assertRedirect(route('register.verify.otp'));
        $registration = Registration::query()->where('email', $email)->firstOrFail();
        $this->mock(StripeCheckoutService::class, fn ($mock) => $mock->shouldReceive('createPlanCheckoutSession')->andThrow(new RuntimeException('Stripe off')));
        $this->withSession(['reg_id' => $registration->id])->post(route('register.verify.otp.post'), ['otp' => $registration->otp_code]);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $user = User::query()->where('email', $email)->firstOrFail();

        return [$user, Account::query()->where('owner_user_id', $user->id)->firstOrFail()];
    }

    protected function property(Account $account, User $by, array $overrides = []): Property
    {
        return Property::create($overrides + [
            'account_id' => $account->id,
            'created_by' => $by->id,
            'line_1' => 'Ops '.uniqid().' Road',
            'city' => 'Leeds',
            'postcode' => 'LS1 1AA',
            'country' => (int) DB::table('countries')->value('id'),
        ]);
    }

    /** A co-owner or other contact invited to one property of the account through the portal. */
    protected function portalUser(Account $account, Property $property, string $type = 'owner', string $level = 'view', array $flags = []): User
    {
        $user = $this->makeUser($type === 'tenant' ? 'Tenant' : 'Owner');
        app(PortalAccessService::class)->grantPropertyAccess(
            $account, $property, $user, $type, $level,
            $flags['finance'] ?? false, $flags['documents'] ?? false, $flags['upload'] ?? false
        );

        return $user;
    }

    /** Requests as this user, in this account. */
    protected function as(User $user, Account $account)
    {
        return $this->actingAs($user)->withSession(['current_account_id' => $account->id]);
    }
}
