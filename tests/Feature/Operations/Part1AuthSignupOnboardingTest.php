<?php

namespace Tests\Feature\Operations;

use App\Models\Account;
use App\Models\Registration;
use App\Models\User;
use App\Services\Saas\StripeCheckoutService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 1: public forms, sign-up, sign-in, password reset, landlord
 * onboarding, account switching and system routes. Each operation records exactly which tables
 * it changes; see docs/qa/ops-data-part1-auth-signup-onboarding.md.
 */
class Part1AuthSignupOnboardingTest extends TestCase
{
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part1';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->seedRoles();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_public_demo_form(): void
    {
        [$ok, $changes] = $this->operation('Book a demo form', 'guest', fn () => $this->post(route('form.submit', 'book_demo'), [
            'first_name' => 'Demo', 'email' => 'demo-'.uniqid().'@example.com', 'user_role' => 'landlord',
        ]));
        $ok->assertRedirect();
        $this->assertChanges(['form_submissions' => '+1'], $changes);

        [$missing, $changes] = $this->operation('Unknown form type', 'guest', fn () => $this->post('/form/contact', ['first_name' => 'X', 'email' => 'x@example.com']));
        $missing->assertNotFound();
        $this->assertNoDataChanged($changes);

        [$invalid, $changes] = $this->operation('Demo form, missing email', 'guest', fn () => $this->post(route('form.submit', 'book_demo'), ['first_name' => 'X']));
        $invalid->assertSessionHasErrors('email');
        $this->assertNoDataChanged($changes);
    }

    public function test_landlord_signup_from_form_to_trial_account(): void
    {
        $email = 'ops.landlord.'.uniqid().'@gmail.com';

        [$submit, $changes] = $this->operation('Sign up as landlord', 'guest', fn () => $this->post(route('register.post'), $this->landlordPayload($email)));
        $submit->assertRedirect(route('register.verify.otp'));
        $this->assertChanges(['registrations' => '+1'], $changes);
        $registration = Registration::query()->where('email', $email)->firstOrFail();
        $this->assertSame('pending', $registration->status);
        $this->assertTrue(Hash::check('Password123!', $registration->password_hash));

        [$duplicate, $changes] = $this->operation('Sign up again with the same email', 'guest', fn () => $this->post(route('register.post'), $this->landlordPayload($email)));
        $duplicate->assertSessionHasErrors('email');
        $this->assertNoDataChanged($changes);

        $session = ['reg_id' => $registration->id];
        $oldCode = $registration->otp_code;
        [$resend, $changes] = $this->operation('Resend sign-up code', 'guest', fn () => $this->withSession($session)->post(route('register.resend.otp')));
        $this->assertContains($resend->getStatusCode(), [200, 302]);
        $this->assertChanges(['registrations' => '~1'], $changes);
        $registration->refresh();
        $this->assertNotSame($oldCode, $registration->otp_code);

        [$wrong, $changes] = $this->operation('Enter a wrong code', 'guest', fn () => $this->withSession($session)->post(route('register.verify.otp.post'), ['otp' => $registration->otp_code === '000000' ? '111111' : '000000']));
        $wrong->assertSessionHasErrors('otp');
        $this->assertNoDataChanged($changes);

        $this->mock(StripeCheckoutService::class, fn ($mock) => $mock->shouldReceive('createPlanCheckoutSession')->andThrow(new RuntimeException('Stripe off in test')));
        [$verify, $changes] = $this->operation('Enter the right code (Stripe unavailable)', 'guest', fn () => $this->withSession($session)->post(route('register.verify.otp.post'), ['otp' => $registration->otp_code]));
        $verify->assertRedirect(route('backend.dashboard'));

        $user = User::query()->where('email', $email)->firstOrFail();
        $account = Account::query()->where('owner_user_id', $user->id)->firstOrFail();
        $this->assertSame('trialing', $account->status);
        $this->assertTrue($user->hasRole('Landlord'));
        $this->assertNull($registration->fresh()->password_hash, 'The password hash is cleared from the registration once copied.');
        $this->assertNull($registration->fresh()->otp_code);
        $this->assertSame(1, DB::table('account_subscriptions')->where('account_id', $account->id)->count());
        $this->assertSame(1, DB::table('account_users')->where('account_id', $account->id)->where('user_id', $user->id)->count());
        $this->assertChanges([
            'account_subscriptions' => '+1', 'account_users' => '+1', 'accounts' => '+1',
            'model_has_roles' => '+1', 'registrations' => '~1', 'users' => '+1',
        ], $changes);
    }

    public function test_contractor_signup(): void
    {
        $email = 'ops.contractor.'.uniqid().'@gmail.com';

        [$submit, $changes] = $this->operation('Sign up as contractor', 'guest', fn () => $this->post(route('register.contractor.post'), [
            'name' => 'Ops Contractor', 'email' => $email, 'phone' => '07700 900123', 'password' => 'Password123!', 'terms' => '1',
        ]));
        $submit->assertRedirect(route('register.verify.otp'));
        $this->assertChanges(['registrations' => '+1'], $changes);
        $registration = Registration::query()->where('email', $email)->firstOrFail();
        $this->assertSame('contractor', $registration->type);

        [$verify, $changes] = $this->operation('Contractor enters the right code', 'guest', fn () => $this->withSession(['reg_id' => $registration->id])
            ->post(route('register.verify.otp.post'), ['otp' => $registration->otp_code]));
        $verify->assertRedirect();
        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertTrue($user->hasRole('Contractor'));
        $this->assertSame(1, DB::table('contractor_profiles')->where('user_id', $user->id)->count());
        $this->assertNull(Account::query()->where('owner_user_id', $user->id)->first(), 'A contractor gets no landlord workspace.');
        $this->assertChanges([
            'contractor_profiles' => '+1', 'contractor_review_events' => '+1', 'model_has_roles' => '+1',
            'registrations' => '~1', 'users' => '+1',
        ], $changes);
    }

    public function test_sign_in_sign_out_and_password_reset(): void
    {
        $user = $this->makeUser('Landlord', 'OldPassword1!');

        [$bad, $changes] = $this->operation('Sign in, wrong password', 'guest', fn () => $this->post(route('login.post'), ['email' => $user->email, 'password' => 'nope-nope']));
        $bad->assertRedirect();
        $this->assertGuest();
        $this->assertNoDataChanged($changes);

        [$good, $changes] = $this->operation('Sign in', 'landlord', fn () => $this->post(route('login.post'), ['email' => $user->email, 'password' => 'OldPassword1!']));
        $good->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertNoDataChanged($changes, 'Sign-in records nothing (no last-login stamp).');

        [$out, $changes] = $this->operation('Sign out', 'landlord', fn () => $this->post(route('logout')));
        $out->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNoDataChanged($changes);

        [$unknown, $changes] = $this->operation('Reset link for an unknown email', 'guest', fn () => $this->post(route('password.email'), ['email' => 'nobody-'.uniqid().'@example.com']));
        $unknown->assertSessionHas('status');
        $this->assertNoDataChanged($changes);

        [$link, $changes] = $this->operation('Ask for a reset link', 'guest', fn () => $this->post(route('password.email'), ['email' => $user->email]));
        $link->assertSessionHas('status');
        $this->assertChanges(['password_reset_tokens' => '+1'], $changes);

        $token = \Illuminate\Support\Str::random(64);
        DB::table('password_reset_tokens')->where('email', $user->email)->update(['token' => Hash::make($token)]);
        $user->forceFill(['remember_token' => 'old-remember-token'])->save();

        [$badToken, $changes] = $this->operation('Reset with a wrong token', 'guest', fn () => $this->post(route('password.reset'), [
            'token' => 'wrong', 'password' => 'NewPassword1!', 'password_confirmation' => 'NewPassword1!',
        ]));
        $badToken->assertSessionHasErrors('token');
        // Any reset attempt clears links that have already expired (rows left by other tests here); the live one stays.
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', $user->email)->count());
        $this->assertSame([], array_diff(array_keys($changes), ['password_reset_tokens']));
        $this->assertStringNotContainsString('+', $changes['password_reset_tokens'] ?? '');

        [$reset, $changes] = $this->operation('Reset the password', 'guest', fn () => $this->post(route('password.reset'), [
            'token' => $token, 'password' => 'NewPassword1!', 'password_confirmation' => 'NewPassword1!',
        ]));
        $reset->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewPassword1!', $user->fresh()->password));
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token, 'Remember-me sign-ins made with the old password end.');
        $this->assertChanges(['password_reset_tokens' => '-1', 'users' => '~1'], $changes);

        [$reuse, $changes] = $this->operation('Reuse the same reset link', 'guest', fn () => $this->post(route('password.reset'), [
            'token' => $token, 'password' => 'Another1!', 'password_confirmation' => 'Another1!',
        ]));
        $reuse->assertSessionHasErrors('token');
        $this->assertNoDataChanged($changes);

        $oldToken = \Illuminate\Support\Str::random(64);
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email, 'token' => Hash::make($oldToken),
            'created_at' => now()->subMinutes((int) config('auth.passwords.users.expire') + 1),
        ]);
        [$expired, $changes] = $this->operation('Reset with a link older than the expiry', 'guest', fn () => $this->post(route('password.reset'), [
            'token' => $oldToken, 'password' => 'Expired1!', 'password_confirmation' => 'Expired1!',
        ]));
        $expired->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('NewPassword1!', $user->fresh()->password));
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $user->email)->count(), 'Expired links are cleared.');
        $this->assertChanges(['password_reset_tokens' => '*'], $changes, 'Only expired reset links are removed.');

        [$member, $account] = $this->freshLandlord();
        DB::table('account_users')->where('account_id', $account->id)->where('user_id', $member->id)->update(['can_login' => 0]);
        [$blocked, $changes] = $this->operation('Sign in after the account turned sign-in off', 'landlord', fn () => $this->post(route('login.post'), [
            'email' => $member->email, 'password' => 'Password123!',
        ]));
        $blocked->assertRedirect();
        $this->assertGuest();
        $this->assertNoDataChanged($changes);
    }

    public function test_landlord_onboarding_steps(): void
    {
        [$user, $account] = $this->freshLandlord();
        $as = fn () => $this->actingAs($user)->withSession(['current_account_id' => $account->id]);

        [$step, $changes] = $this->operation('Onboarding: save step', 'landlord', fn () => $as()->postJson(route('admin.onboarding.landlord.step'), ['step' => 2]));
        $step->assertOk();
        $this->assertChanges(['accounts' => '~1'], $changes);
        $this->assertSame(2, (int) $account->fresh()->onboarding_step);

        $countryId = (int) DB::table('countries')->value('id');
        [$property, $changes] = $this->operation('Onboarding: add property by hand', 'landlord', fn () => $as()->postJson(route('admin.onboarding.landlord.property.manual'), [
            'line_1' => '1 Ops Street', 'city' => 'Leeds', 'postcode' => 'LS1 1AA', 'country' => $countryId,
            'specific_property_type' => 'flat', 'bedroom' => 2, 'bathroom' => 1, 'letting_current_status' => 'available',
            'letting_price' => 950, 'currency' => 'GBP',
        ]));
        $property->assertOk();
        $propertyId = (int) DB::table('properties')->where('account_id', $account->id)->value('id');
        $this->assertGreaterThan(0, $propertyId);
        $this->assertSame($propertyId, (int) $account->fresh()->onboarding_property_id);
        $this->assertChanges(['accounts' => '~1', 'owner_group' => '+1', 'owner_group_users' => '+1', 'properties' => '+1'], $changes);

        [$owners, $changes] = $this->operation('Onboarding: add owners', 'landlord', fn () => $as()->postJson(route('admin.onboarding.landlord.owners'), [
            'owner' => ['name' => 'Main Owner', 'email' => $user->email],
            'owners' => [['name' => 'Co Owner', 'email' => 'co-'.uniqid().'@example.com']],
        ]));
        $owners->assertOk();
        $this->assertChanges(['accounts' => '~1', 'owner_group_users' => '+1', 'users' => '~1'], $changes);

        [$doc, $changes] = $this->operation('Onboarding: upload photo ID', 'landlord', fn () => $as()->post(route('admin.onboarding.landlord.documents'), [
            'kind' => 'photo_id', 'file' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json']));
        $doc->assertOk();
        $this->assertChanges(['documents' => '+1', 'uploads' => '+1'], $changes);

        [$badDoc, $changes] = $this->operation('Onboarding: upload an .exe', 'landlord', fn () => $as()->post(route('admin.onboarding.landlord.documents'), [
            'kind' => 'photo_id', 'file' => UploadedFile::fake()->create('id.exe', 10, 'application/x-msdownload'),
        ], ['Accept' => 'application/json']));
        $badDoc->assertStatus(422);
        $this->assertNoDataChanged($changes);

        [$tenancy, $changes] = $this->operation('Onboarding: add tenancy and invite tenant', 'landlord', fn () => $as()->postJson(route('admin.onboarding.landlord.tenancy'), [
            'name' => 'Ops Tenant', 'email' => 'ops.tenant.'.uniqid().'@example.com', 'rent' => 950, 'deposit' => 1000,
            'frequency' => 'Monthly', 'term_months' => 12, 'move_in' => '2026-07-15', 'invite' => true,
        ]));
        $tenancy->assertOk();
        $this->assertSame(1, DB::table('tenancies')->where('account_id', $account->id)->count());
        // Tenant user + membership + role, the tenancy, its household chat (R1), move-in event, and one invite email.
        $this->assertChanges([
            'account_users' => '+1', 'conversation_participants' => '+2', 'conversations' => '+1', 'eventables' => '+2',
            'events' => '+1', 'model_has_roles' => '+1', 'notification_logs' => '+1', 'notifications' => '+1', 'password_reset_tokens' => '+1',
            'properties' => '~1', 'property_participants' => '+1', 'tenancies' => '+1', 'tenant_members' => '+1', 'users' => '+1',
        ], $changes);

        [$complete, $changes] = $this->operation('Onboarding: finish', 'landlord', fn () => $as()->postJson(route('admin.onboarding.landlord.complete')));
        $complete->assertOk()->assertJsonPath('data.counts.properties', 1);
        $this->assertChanges(['accounts' => '~1'], $changes);

        [$after, $changes] = $this->operation('Onboarding: add property after finishing', 'landlord', fn () => $as()->postJson(route('admin.onboarding.landlord.step'), ['step' => 1]));
        $after->assertForbidden();
        $this->assertNoDataChanged($changes);

        [$dismiss, $changes] = $this->operation('Onboarding: dismiss', 'landlord', fn () => $as()->postJson(route('admin.onboarding.landlord.dismiss')));
        $dismiss->assertOk();
        $this->assertNoDataChanged($changes, 'Dismiss only hides the overlay for this session.');

        $tenant = $this->makeUser('Tenant');
        [$denied, $changes] = $this->operation('Onboarding: tenant tries to add a property', 'tenant', fn () => $this->actingAs($tenant)->postJson(route('admin.onboarding.landlord.step'), ['step' => 2]));
        $this->assertContains($denied->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
    }

    public function test_account_switching_and_impersonation(): void
    {
        [$owner, $account] = $this->freshLandlord();
        [, $other] = $this->freshLandlord();
        $admin = $this->makeUser('Super Admin');

        [$switch, $changes] = $this->operation('Super Admin switches into an account', 'super admin', fn () => $this->actingAs($admin)
            ->from(route('backend.dashboard'))->post(route('backend.accounts.switch'), ['account_id' => $account->id]));
        $switch->assertRedirect();
        $this->assertSame($account->id, (int) session('current_account_id'));
        $this->assertChanges(['users' => '~1'], $changes, 'The chosen account is remembered on the Super Admin user.');

        [$cross, $changes] = $this->operation('Landlord switches into another account', 'landlord', fn () => $this->actingAs($owner)
            ->from(route('backend.dashboard'))->post(route('backend.accounts.switch'), ['account_id' => $other->id]));
        $cross->assertForbidden();
        $this->assertNoDataChanged($changes);

        [$leave, $changes] = $this->operation('Leave impersonation without having started it', 'landlord', fn () => $this->actingAs($owner)->post(route('backend.accounts.leave-login')));
        $leave->assertForbidden();
        $this->assertNoDataChanged($changes);
    }

    public function test_system_routes_are_closed_to_customers(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $as = fn () => $this->actingAs($owner)->withSession(['current_account_id' => $account->id]);

        foreach ([
            ['Run migrations from the browser', fn () => $as()->post(route('schema.migrate.store'))],
            ['Change .env keys', fn () => $as()->post(route('env_key_update.update'), ['types' => ['APP_NAME'], 'APP_NAME' => 'Hacked'])],
            ['Send an SMTP test email', fn () => $as()->post(route('test.smtp'), ['email' => 'x@example.com'])],
        ] as [$name, $run]) {
            [$response, $changes] = $this->operation($name, 'landlord', $run);
            $this->assertContains($response->getStatusCode(), [302, 403, 404], $name);
            if ($response->getStatusCode() === 302) {
                $this->assertNotSame(route('backend.dashboard'), $response->headers->get('Location'), $name.' should not succeed.');
            }
            $this->assertNoDataChanged($changes, $name);
        }

        [$guest, $changes] = $this->operation('Run migrations as a guest', 'guest', fn () => $this->post(route('schema.migrate.store')));
        $this->assertContains($guest->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);
    }
}
