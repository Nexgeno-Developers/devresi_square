<?php

namespace Tests\Feature\Operations;

use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\Addon;
use App\Models\Plan;
use App\Models\User;
use App\Services\Saas\StripeCheckoutService;
use App\Services\SendSmsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 7: SaaS billing. Plans and add-ons, checkout and the billing portal, Stripe
 * webhooks, Super Admin account and subscription actions, and every scheduled command.
 * See docs/qa/ops-data-part7-billing-stripe-scheduled-jobs.md.
 */
class Part7BillingStripeScheduledJobsTest extends TestCase
{
    use ContractorFixtures;
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part7';

    private const WEBHOOK_SECRET = 'whsec_ops_part7';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->spy(SendSmsService::class);
        // No Stripe API key: nothing here may reach Stripe. Webhooks are signed with a test secret.
        config(['services.stripe.secret' => null, 'services.stripe.webhook_secret' => self::WEBHOOK_SECRET]);
        $this->seedRoles();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Posts a Stripe event to the webhook, signed the way Stripe signs it. */
    private function stripeEvent(string $type, array $object, ?string $eventId = null, ?string $secret = null)
    {
        $payload = json_encode([
            'id' => $eventId ?? 'evt_ops_'.uniqid(), 'object' => 'event', 'type' => $type, 'data' => ['object' => $object],
        ]);
        $time = time();
        $signature = hash_hmac('sha256', $time.'.'.$payload, $secret ?? self::WEBHOOK_SECRET);

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => 't='.$time.',v1='.$signature, 'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function stripeSubscription(string $id, AccountSubscription $local, string $status, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'object' => 'subscription', 'status' => $status, 'cancel_at_period_end' => false,
            'current_period_start' => now()->timestamp, 'current_period_end' => now()->addMonth()->timestamp,
            'metadata' => ['account_subscription_id' => (string) $local->id, 'account_id' => (string) $local->account_id],
            'items' => ['object' => 'list', 'data' => [['id' => 'si_plan_'.$local->id, 'object' => 'subscription_item', 'price' => ['id' => 'price_plan'], 'metadata' => []]]],
        ];
    }

    private function planPayload(array $overrides = []): array
    {
        return $overrides + [
            'code' => 'ops_plan_'.substr(uniqid(), -6), 'name' => 'Ops Plan', 'target_account_type' => 'landlord', 'description' => 'Ops',
            'monthly_price' => 19, 'annual_price' => 190, 'currency' => 'GBP', 'trial_days' => 14, 'property_limit' => 5,
            'branch_limit' => 0, 'staff_limit' => 1, 'property_manager_limit' => 0, 'sort_order' => 9, 'is_active' => 1, 'allow_contact_login' => 1,
        ];
    }

    private function addonPayload(array $overrides = []): array
    {
        return $overrides + [
            'code' => 'ops_addon_'.substr(uniqid(), -6), 'name' => 'Ops 5 properties', 'addon_type' => 'property',
            'monthly_price' => 5, 'annual_price' => 50, 'currency' => 'GBP', 'grant_quantity' => 5, 'is_active' => 1,
        ];
    }

    // ------------------------------------------------------------------ catalogue

    public function test_super_admin_manages_plans_and_addons(): void
    {
        $admin = $this->makeUser('Super Admin');
        [$owner, $account] = $this->freshLandlord();

        foreach ([
            ['Landlord creates a plan', fn () => $this->as($owner, $account)->post(route('backend.saas.plans.store'), $this->planPayload())],
            ['Landlord creates an add-on', fn () => $this->as($owner, $account)->post(route('backend.saas.addons.store'), $this->addonPayload())],
            ['Landlord changes the price of their own plan', fn () => $this->as($owner, $account)->put(route('backend.saas.plans.update', $this->planId()), $this->planPayload(['monthly_price' => 0, 'annual_price' => 0]))],
        ] as [$name, $run]) {
            [$refused, $changes] = $this->operation($name, 'landlord', $run);
            $this->assertContains($refused->getStatusCode(), [302, 403], $name);
            $this->assertNoDataChanged($changes, $name);
        }
        $this->app['auth']->forgetGuards();

        $payload = $this->planPayload(['code' => 'ops_launch_plan']);
        [$store, $changes] = $this->operation('Super Admin creates a plan', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.plans.store'), $payload));
        $store->assertRedirect(route('backend.saas.plans.index'));
        $plan = Plan::query()->where('code', 'ops_launch_plan')->firstOrFail();
        $this->assertSame(1900, (int) $plan->monthly_price_minor);
        $this->assertChanges(['plans' => '+1'], $changes);

        [$duplicate, $changes] = $this->operation('Super Admin creates a plan with a code already used', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.plans.store'), $payload));
        $duplicate->assertSessionHasErrors('code');
        $this->assertNoDataChanged($changes);

        [$badPrice, $changes] = $this->operation('Super Admin sets a malformed Stripe price ID', 'super admin', fn () => $this->actingAs($admin)->put(route('backend.saas.plans.update', $plan), $this->planPayload(['code' => 'ops_launch_plan', 'stripe_monthly_price_id' => 'prod_123'])));
        $badPrice->assertSessionHasErrors('stripe_monthly_price_id');
        $this->assertNoDataChanged($changes);

        [$price, $changes] = $this->operation('Super Admin sets the final monthly price (£24)', 'super admin', fn () => $this->actingAs($admin)->put(route('backend.saas.plans.update', $plan), $this->planPayload(['code' => 'ops_launch_plan', 'monthly_price' => 24, 'annual_price' => 240])));
        $price->assertRedirect(route('backend.saas.plans.index'));
        $this->assertSame(2400, (int) $plan->fresh()->monthly_price_minor);
        $this->assertChanges(['plans' => '~1'], $changes);

        $usedPlan = Plan::query()->findOrFail($this->planId());
        [$deleteUsed, $changes] = $this->operation('Super Admin deletes a plan that has subscriptions', 'super admin', fn () => $this->actingAs($admin)->delete(route('backend.saas.plans.destroy', $usedPlan)));
        $deleteUsed->assertSessionHas('flash_notification');
        $this->assertNotNull($usedPlan->fresh());
        $this->assertNoDataChanged($changes);

        [$delete, $changes] = $this->operation('Super Admin deletes an unused plan', 'super admin', fn () => $this->actingAs($admin)->delete(route('backend.saas.plans.destroy', $plan)));
        $delete->assertRedirect(route('backend.saas.plans.index'));
        $this->assertNull($plan->fresh());
        $this->assertChanges(['plans' => '-1'], $changes);

        $addonPayload = $this->addonPayload(['code' => 'ops_five_more']);
        [$addonStore, $changes] = $this->operation('Super Admin creates an add-on', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.addons.store'), $addonPayload));
        $addonStore->assertRedirect(route('backend.saas.addons.index'));
        $addon = Addon::query()->where('code', 'ops_five_more')->firstOrFail();
        $this->assertChanges(['addons' => '+1'], $changes);

        [$addonUpdate, $changes] = $this->operation('Super Admin deactivates the add-on', 'super admin', fn () => $this->actingAs($admin)->put(route('backend.saas.addons.update', $addon), $this->addonPayload(['code' => 'ops_five_more', 'is_active' => 0])));
        $addonUpdate->assertRedirect(route('backend.saas.addons.index'));
        $this->assertFalse((bool) $addon->fresh()->is_active);
        $this->assertChanges(['addons' => '~1'], $changes);

        [$addonDelete, $changes] = $this->operation('Super Admin deletes the unused add-on', 'super admin', fn () => $this->actingAs($admin)->delete(route('backend.saas.addons.destroy', $addon)));
        $addonDelete->assertRedirect(route('backend.saas.addons.index'));
        $this->assertChanges(['addons' => '-1'], $changes);
    }

    // ------------------------------------------------------------------ owner billing and Stripe events

    public function test_owner_pays_and_stripe_events_keep_the_account_in_step(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $coOwner = $this->portalUser($account, $property, 'owner');
        $manager = $this->portalUser($account, $property, 'property_manager', 'edit');
        $tenant = $this->portalUser($account, $property, 'tenant');
        $local = AccountSubscription::query()->where('account_id', $account->id)->latest('id')->firstOrFail();
        $addon = Addon::query()->create($this->addonPayload(['code' => 'ops_addon_live', 'monthly_price_minor' => 500, 'annual_price_minor' => 5000, 'stripe_monthly_price_id' => 'price_addon']));

        $this->mock(StripeCheckoutService::class, function ($mock) {
            $mock->shouldReceive('createPlanCheckoutSession')->andReturn('https://checkout.stripe.test/plan');
            $mock->shouldReceive('createBillingPortalSession')->andReturn('https://billing.stripe.test/portal');
            $mock->shouldReceive('renewableSubscription')->andReturn(null);
            $mock->shouldReceive('addAddonToSubscription')->andReturnNull();
        });

        foreach ([
            ['View-only co-owner opens the Stripe billing portal', 'portal co-owner (view)', $coOwner, fn () => $this->as($coOwner, $account)->post(route('backend.billing.portal'))],
            ['Portal property manager opens the Stripe billing portal', 'portal property manager', $manager, fn () => $this->as($manager, $account)->post(route('backend.billing.portal'))],
            ['Portal property manager starts plan checkout', 'portal property manager', $manager, fn () => $this->as($manager, $account)->post(route('backend.saas.subscription.checkout'))],
            ['Tenant opens the Stripe billing portal', 'tenant', $tenant, fn () => $this->as($tenant, $account)->post(route('backend.billing.portal'))],
        ] as [$name, $role, $user, $run]) {
            [$refused, $changes] = $this->operation($name, $role, $run);
            $this->assertNotSame('https://billing.stripe.test/portal', $refused->headers->get('Location'), $name.': must not reach Stripe.');
            $this->assertNotSame('https://checkout.stripe.test/plan', $refused->headers->get('Location'), $name.': must not reach Stripe.');
            $this->assertNoDataChanged($changes, $name);
            $this->app['auth']->forgetGuards();
        }

        [$checkout, $changes] = $this->operation('Owner starts plan checkout during the trial', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.saas.subscription.checkout')));
        $checkout->assertRedirect('https://checkout.stripe.test/plan');
        $this->assertNoDataChanged($changes, 'Nothing is stored until Stripe confirms.');

        [$earlyAddon, $changes] = $this->operation('Owner buys an add-on before the plan is paid', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.billing.addons.checkout', $addon), ['quantity' => 1]));
        $earlyAddon->assertRedirect();
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        // Stripe events
        [$unsigned, $changes] = $this->operation('Stripe event with a wrong signature', 'stripe', fn () => $this->stripeEvent('customer.subscription.deleted', ['id' => 'sub_x', 'object' => 'subscription'], null, 'whsec_wrong'));
        $unsigned->assertStatus(400);
        $this->assertNoDataChanged($changes);

        $subId = 'sub_ops_'.$account->id;
        $completed = 'evt_completed_'.$account->id;
        [$paid, $changes] = $this->operation('Stripe: checkout completed, subscription active', 'stripe', fn () => $this->stripeEvent('checkout.session.completed', [
            'id' => 'cs_ops_'.$account->id, 'object' => 'checkout.session',
            'metadata' => ['type' => 'plan_subscription', 'account_subscription_id' => (string) $local->id, 'account_id' => (string) $account->id],
            'subscription' => $this->stripeSubscription($subId, $local, 'active'),
        ], $completed));
        $paid->assertOk();
        $this->assertSame('active', $local->fresh()->status);
        $this->assertSame('active', $account->fresh()->status);
        $this->assertChanges(['account_subscriptions' => '~1', 'accounts' => '~1'], $changes);

        [$replay, $changes] = $this->operation('Stripe sends the same event again', 'stripe', fn () => $this->stripeEvent('checkout.session.completed', [
            'id' => 'cs_ops_'.$account->id, 'object' => 'checkout.session',
            'metadata' => ['type' => 'plan_subscription', 'account_subscription_id' => (string) $local->id, 'account_id' => (string) $account->id],
            'subscription' => $this->stripeSubscription($subId, $local, 'active'),
        ], $completed));
        $replay->assertOk();
        $this->assertNoDataChanged($changes);

        [$foreign, $changes] = $this->operation("Stripe event whose metadata names another account's subscription", 'stripe', fn () => $this->stripeEvent('checkout.session.completed', [
            'id' => 'cs_ops_x', 'object' => 'checkout.session',
            'metadata' => ['type' => 'plan_subscription', 'account_subscription_id' => (string) $local->id, 'account_id' => (string) ($account->id + 100000)],
            'subscription' => 'sub_someone_else',
        ]));
        $foreign->assertOk();
        $this->assertNoDataChanged($changes);

        [$checkoutAgain, $changes] = $this->operation('Owner starts plan checkout when already paying', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.saas.subscription.checkout')));
        $checkoutAgain->assertRedirect(route('backend.billing.index'));
        $this->assertNoDataChanged($changes);

        [$portal, $changes] = $this->operation('Owner opens the Stripe billing portal', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.billing.portal')));
        $portal->assertRedirect('https://billing.stripe.test/portal');
        $this->assertNoDataChanged($changes);

        [$buyAddon, $changes] = $this->operation('Owner buys an add-on (Stripe call stubbed)', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.billing.addons.checkout', $addon), ['quantity' => 1]));
        $buyAddon->assertRedirect(route('backend.billing.index'));
        $this->assertNoDataChanged($changes, 'The local add-on row comes from the subscription.updated webhook.');
        $this->app['auth']->forgetGuards();

        $withAddon = $this->stripeSubscription($subId, $local, 'active');
        $withAddon['items']['data'][] = ['id' => 'si_addon_'.$local->id, 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => 'price_addon'], 'metadata' => ['addon_id' => (string) $addon->id]];
        [$addonSync, $changes] = $this->operation('Stripe: subscription updated with the add-on', 'stripe', fn () => $this->stripeEvent('customer.subscription.updated', $withAddon));
        $addonSync->assertOk();
        $this->assertSame(1, DB::table('account_subscription_addons')->where('account_subscription_id', $local->id)->where('status', 'active')->count());
        $this->assertChanges(['account_subscription_addons' => '+1', 'account_subscriptions' => '~1'], $changes);

        $invoice = fn (string $id) => ['id' => $id, 'object' => 'invoice', 'subscription' => $subId,
            'lines' => ['object' => 'list', 'data' => [['period' => ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp]]]]];

        [$failed, $changes] = $this->operation('Stripe: renewal payment failed', 'stripe', fn () => $this->stripeEvent('invoice.payment_failed', $invoice('in_failed_1')));
        $failed->assertOk();
        $this->assertSame('past_due', $account->fresh()->status);
        $this->assertChanges(['account_subscriptions' => '~1', 'accounts' => '~1', 'notification_logs' => '+2', 'notifications' => '+1'], $changes);

        [$recovered, $changes] = $this->operation('Stripe: retried payment succeeded', 'stripe', fn () => $this->stripeEvent('invoice.payment_succeeded', $invoice('in_paid_1')));
        $recovered->assertOk();
        $this->assertSame('active', $account->fresh()->status);
        $this->assertChanges(['account_subscriptions' => '~1', 'accounts' => '~1'], $changes);

        [$scheduled, $changes] = $this->operation('Stripe: owner schedules cancellation in the portal', 'stripe', fn () => $this->stripeEvent('customer.subscription.updated', $this->stripeSubscription($subId, $local, 'active', ['cancel_at' => now()->addMonth()->timestamp])));
        $scheduled->assertOk();
        $this->assertTrue((bool) $local->fresh()->cancel_at_period_end);
        $this->assertChanges(['account_subscriptions' => '~1'], $changes);

        [$deleted, $changes] = $this->operation('Stripe: subscription ended', 'stripe', fn () => $this->stripeEvent('customer.subscription.deleted', $this->stripeSubscription($subId, $local, 'canceled')));
        $deleted->assertOk();
        $this->assertSame('cancelled', $account->fresh()->status);
        $this->assertSame(0, DB::table('account_subscription_addons')->where('account_subscription_id', $local->id)->where('status', 'active')->count());
        $this->assertChanges(['account_subscription_addons' => '~1', 'account_subscriptions' => '~1', 'accounts' => '~1'], $changes);

        [$lateFail, $changes] = $this->operation('Stripe: a late payment-failed event after the subscription ended', 'stripe', fn () => $this->stripeEvent('invoice.payment_failed', $invoice('in_failed_late')));
        $lateFail->assertOk();
        $this->assertSame('cancelled', $account->fresh()->status, 'An ended subscription must not be reopened as past due.');
        $this->assertNoDataChanged($changes);

        [$latePaid, $changes] = $this->operation('Stripe: a late payment-succeeded event after the subscription ended', 'stripe', fn () => $this->stripeEvent('invoice.payment_succeeded', $invoice('in_paid_late')));
        $latePaid->assertOk();
        $this->assertSame('cancelled', $account->fresh()->status, 'An invoice event alone must not restart an ended subscription.');
        $this->assertNoDataChanged($changes);

        [$expired, $changes] = $this->operation('Stripe: an abandoned checkout expires on a trial', 'stripe', fn () => $this->stripeEvent('checkout.session.expired', [
            'id' => 'cs_ops_expired', 'object' => 'checkout.session',
            'metadata' => ['type' => 'plan_subscription', 'account_subscription_id' => (string) $local->id, 'account_id' => (string) $account->id],
        ]));
        $expired->assertOk();
        $this->assertNoDataChanged($changes);

        [$rentUnsigned, $changes] = $this->operation('Rent webhook with a wrong signature', 'stripe', fn () => $this->call('POST', route('stripe.rent.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=bad', 'CONTENT_TYPE' => 'application/json'], '{"id":"evt_x","type":"checkout.session.completed"}'));
        $this->assertContains($rentUnsigned->getStatusCode(), [400, 500]);
        $this->assertNoDataChanged($changes);
    }

    // ------------------------------------------------------------------ Super Admin account actions

    public function test_super_admin_suspends_reactivates_cancels_and_extends_trials(): void
    {
        $admin = $this->makeUser('Super Admin');
        [$owner, $account] = $this->freshLandlord();
        $subscription = AccountSubscription::query()->where('account_id', $account->id)->latest('id')->firstOrFail();
        $status = fn (string $action, ?User $as = null) => $this->actingAs($as ?? $admin)->post(route('backend.saas.accounts.status', $account), ['action' => $action, 'reason' => 'Ops test reason '.$action]);

        [$landlord, $changes] = $this->operation('Landlord suspends their own account through the admin route', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.saas.accounts.status', $account), ['action' => 'suspend', 'reason' => 'Trying it out']));
        $this->assertContains($landlord->getStatusCode(), [302, 403]);
        $this->assertSame('trialing', $account->fresh()->status);
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$landlordExtend, $changes] = $this->operation('Landlord extends their own trial through the admin route', 'landlord', fn () => $this->as($owner, $account)->post(route('backend.saas.subscriptions.extend-trial', $subscription), ['additional_days' => 365]));
        $this->assertContains($landlordExtend->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
        $this->app['auth']->forgetGuards();

        [$shortReason, $changes] = $this->operation('Super Admin suspends without a proper reason', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.accounts.status', $account), ['action' => 'suspend', 'reason' => 'x']));
        $shortReason->assertSessionHasErrors('reason');
        $this->assertNoDataChanged($changes);

        [$suspend, $changes] = $this->operation('Super Admin suspends a trialing account', 'super admin', fn () => $status('suspend'));
        $suspend->assertRedirect();
        $this->assertSame('suspended', $account->fresh()->status);
        $this->assertChanges(['accounts' => '~1', 'audit_events' => '+1'], $changes);

        [$again, $changes] = $this->operation('Super Admin suspends it again', 'super admin', fn () => $status('suspend'));
        $again->assertRedirect();
        $this->assertNoDataChanged($changes);

        [$reactivate, $changes] = $this->operation('Super Admin reactivates the account (trial still running)', 'super admin', fn () => $status('reactivate'));
        $reactivate->assertRedirect();
        $this->assertSame('trialing', $account->fresh()->status);
        $this->assertChanges(['accounts' => '~1', 'audit_events' => '+1'], $changes);

        [$extend, $changes] = $this->operation('Super Admin extends the trial by 14 days', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.subscriptions.extend-trial', $subscription), ['additional_days' => 14]));
        $extend->assertRedirect(route('backend.saas.subscriptions.show', $subscription));
        $this->assertChanges(['account_subscriptions' => '~1', 'accounts' => '~1', 'audit_events' => '+1'], $changes);

        [$tooLong, $changes] = $this->operation('Super Admin extends the trial past two years', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.subscriptions.extend-trial', $subscription), ['additional_days' => 730]));
        $tooLong->assertRedirect();
        $this->assertNoDataChanged($changes);

        [$loginAs, $changes] = $this->operation('Super Admin logs in as the account owner', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.accounts.login-as', $account)));
        $loginAs->assertRedirect(route('backend.dashboard'));
        $this->assertChanges(['users' => '~1'], $changes);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        [$cancel, $changes] = $this->operation('Super Admin cancels a trial account (no Stripe billing)', 'super admin', fn () => $status('cancel'));
        $cancel->assertRedirect();
        $this->assertSame('cancelled', $account->fresh()->status);
        $this->assertSame('cancelled', $subscription->fresh()->status);
        $this->assertChanges(['account_subscriptions' => '~1', 'accounts' => '~1', 'audit_events' => '+1'], $changes);

        [$cancelAgain, $changes] = $this->operation('Super Admin cancels it again', 'super admin', fn () => $status('cancel'));
        $cancelAgain->assertRedirect();
        $this->assertNoDataChanged($changes);

        [$reactivateCancelled, $changes] = $this->operation('Super Admin reactivates a cancelled account', 'super admin', fn () => $status('reactivate'));
        $reactivateCancelled->assertRedirect();
        $this->assertSame('cancelled', $account->fresh()->status);
        $this->assertNoDataChanged($changes);

        [$extendCancelled, $changes] = $this->operation('Super Admin extends the trial of a cancelled subscription', 'super admin', fn () => $this->actingAs($admin)->post(route('backend.saas.subscriptions.extend-trial', $subscription), ['additional_days' => 7]));
        $extendCancelled->assertRedirect();
        $this->assertNoDataChanged($changes);

        // A paying account: cancelling stops Stripe first, and a Stripe failure changes nothing.
        [$payer, $paying] = $this->freshLandlord();
        AccountSubscription::query()->where('account_id', $paying->id)->update(['status' => 'active', 'stripe_subscription_id' => 'sub_pay_'.$paying->id]);
        $paying->forceFill(['status' => 'active', 'stripe_customer_id' => 'cus_pay_'.$paying->id])->save();
        $payingStatus = fn () => $this->actingAs($admin)->post(route('backend.saas.accounts.status', $paying), ['action' => 'cancel', 'reason' => 'Customer asked to close']);

        $this->mock(StripeCheckoutService::class, fn ($mock) => $mock->shouldReceive('cancelAllBillingNow')->once()->andThrow(new \RuntimeException('Stripe is down')));
        [$stripeDown, $changes] = $this->operation('Super Admin cancels a paying account while Stripe is down', 'super admin', $payingStatus);
        $stripeDown->assertRedirect();
        $this->assertSame('active', $paying->fresh()->status);
        $this->assertNoDataChanged($changes);

        $this->mock(StripeCheckoutService::class, fn ($mock) => $mock->shouldReceive('cancelAllBillingNow')->once()->andReturn(['sub_pay_'.$paying->id]));
        [$cancelPaying, $changes] = $this->operation('Super Admin cancels a paying account', 'super admin', $payingStatus);
        $cancelPaying->assertRedirect();
        $this->assertSame('cancelled', $paying->fresh()->status);
        $this->assertChanges(['account_subscriptions' => '~1', 'accounts' => '~1', 'audit_events' => '+1'], $changes);
    }

    // ------------------------------------------------------------------ scheduled commands

    public function test_scheduled_commands_change_only_what_is_due_and_nothing_on_a_second_run(): void
    {
        [$ending, $endingAccount] = $this->freshLandlord();
        [$ended, $endedAccount] = $this->freshLandlord();
        [$stripeTrial, $stripeTrialAccount] = $this->freshLandlord();

        $endingAccount->forceFill(['trial_ends_at' => now()->addDays(2)->setTime(9, 0)])->save();
        $endedAccount->forceFill(['trial_ends_at' => now()->subDay()])->save();
        AccountSubscription::query()->where('account_id', $endedAccount->id)->update(['trial_ends_at' => now()->subDay()]);
        // A trial Stripe runs itself is left to Stripe's own webhooks.
        $stripeTrialAccount->forceFill(['trial_ends_at' => now()->subDay()])->save();
        AccountSubscription::query()->where('account_id', $stripeTrialAccount->id)->update(['trial_ends_at' => now()->subDay(), 'stripe_subscription_id' => 'sub_trial_'.$stripeTrialAccount->id]);

        // Rent due today on an automatic-invoice let.
        [$landlord, $letAccount, $property, $tenancy] = $this->letWithTenant();
        $tenancy->forceFill(['rent_auto_invoice' => true, 'rent_next_period_start' => now()->toDateString()])->save();
        // A contractor whose insurance lapsed, and one removed long enough ago for documents to be purged.
        $lapsed = $this->contractor('Lapsed')->contractorProfile;
        $lapsed->documents()->where('type', 'public_liability')->update(['expires_at' => now()->subDays(2)]);
        $removed = $this->contractor('Gone')->contractorProfile;
        $removed->forceFill(['approval_status' => \App\Models\ContractorProfile::REMOVED, 'removed_at' => now()->subDays(400)])->save();

        $run = fn (string $command, array $options = []) => Artisan::call($command, $options);
        $only = fn (Account ...$accounts) => ['--account' => array_map(fn (Account $a) => $a->id, $accounts)];

        [, $changes] = $this->operation('accounts:trial-expiry-warning (one trial ends tomorrow)', 'scheduler', fn () => $run('accounts:trial-expiry-warning', $only($endingAccount, $endedAccount, $stripeTrialAccount)));
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1'], $changes);
        [, $changes] = $this->operation('accounts:trial-expiry-warning, second run the same day', 'scheduler', fn () => $run('accounts:trial-expiry-warning', $only($endingAccount, $endedAccount, $stripeTrialAccount)));
        $this->assertNoDataChanged($changes, 'The warning is sent once per trial end date.');

        [, $changes] = $this->operation('accounts:expire-trials (one local trial ended, one Stripe trial ended)', 'scheduler', fn () => $run('accounts:expire-trials', $only($endingAccount, $endedAccount, $stripeTrialAccount)));
        $this->assertSame('suspended', $endedAccount->fresh()->status);
        $this->assertSame('trialing', $stripeTrialAccount->fresh()->status, 'Stripe ends its own trials.');
        $this->assertSame('trialing', $endingAccount->fresh()->status);
        $this->assertChanges(['accounts' => '~1', 'audit_events' => '+1'], $changes);
        [, $changes] = $this->operation('accounts:expire-trials, second run', 'scheduler', fn () => $run('accounts:expire-trials', $only($endingAccount, $endedAccount, $stripeTrialAccount)));
        $this->assertNoDataChanged($changes);

        // Commands that act on every account in the database are pinned as "any amount"; the rest exactly.
        $expected = [
            // Other tests can leave due lets in the shared QA database; our let is checked below.
            'rent-invoices:generate-recurring' => ['notification_logs' => '*', 'notifications' => '*', 'rent_invoices' => '*', 'tenancies' => '*'],
            'sale-invoices:generate-recurring' => [],
            'sale-invoices:apply-penalties' => [],
            'crm-notifications:send-due' => ['notification_logs' => '*', 'notifications' => '*'],
            'notifications:retry' => [],
            'events:send-reminders' => [],
            'contractors:sweep' => ['contractor_documents' => '~3', 'contractor_profiles' => '~1', 'contractor_review_events' => '+4', 'notifications' => '+1'],
            'rent:reconcile-checkouts' => [],
            'messaging:sync' => ['conversation_participants' => '*', 'conversations' => '*', 'messages' => '*'],
            'accounts:monthly-summary' => ['notification_logs' => '*', 'notifications' => '*'],
        ];
        foreach ($expected as $command => $changesExpected) {
            [, $first] = $this->operation($command, 'scheduler', fn () => $run($command));
            $this->assertChanges($changesExpected, $first, $command);
            // Each operation runs a minute later. For the every-minute jobs that minute can make new
            // reminders due, so their second run happens at the first run's time: anything it adds is a repeat.
            $firstRunAt = now()->copy();
            $sameMinute = in_array($command, ['crm-notifications:send-due', 'events:send-reminders', 'notifications:retry', 'rent:reconcile-checkouts'], true);
            [, $second] = $this->operation($command.', second run', 'scheduler', function () use ($run, $command, $sameMinute, $firstRunAt) {
                if ($sameMinute) {
                    Carbon::setTestNow($firstRunAt);
                }

                return $run($command);
            });
            $this->assertNoDataChanged($second, $command.' must change nothing when run again straight away.');
        }
        $this->assertSame(1, \App\Models\RentInvoice::query()->where('tenancy_id', $tenancy->id)->count(), 'One rent invoice for the period, however often the job runs.');
        $this->assertNotNull($lapsed->fresh()->paused_at, 'Lapsed insurance pauses the contractor.');
        $this->assertSame(0, $removed->documents()->whereNotNull('path')->count(), 'Documents of a contractor removed past the retention period are purged.');
    }
}
