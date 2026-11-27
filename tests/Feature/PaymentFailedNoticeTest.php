<?php

namespace Tests\Feature;

use App\Mail\MailManager;
use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Saas\PaymentFailedNotice;
use App\Services\Saas\StripeWebhookService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Stripe\Event;
use Tests\TestCase;

class PaymentFailedNoticeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-06-10 08:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_failed_payment_marks_the_account_past_due_and_tells_the_owner_once(): void
    {
        [$user, $account, $subscription] = $this->landlord();
        $event = $this->event($subscription, 'in_once_'.uniqid(), 1, now()->addDays(3)->timestamp);

        app(StripeWebhookService::class)->handle($event);
        // Stripe redelivering the same event, or a second event for the same attempt, tells nobody again.
        app(StripeWebhookService::class)->handle($event);
        app(StripeWebhookService::class)->handle($this->event($subscription, $event->data->object->id, 1, now()->addDays(3)->timestamp));

        $this->assertSame('past_due', $account->fresh()->status);
        $this->assertSame('past_due', $subscription->fresh()->status);

        Mail::assertSent(MailManager::class, 1);
        Mail::assertSent(MailManager::class, fn (MailManager $mail) => $mail->hasTo($user->email));

        $logs = NotificationLog::query()->where('account_id', $account->id)->where('identifier', PaymentFailedNotice::IDENTIFIER)->get();
        $this->assertEqualsCanonicalizing(['email', 'system'], $logs->pluck('channel')->all());
        $this->assertSame(['sent'], $logs->pluck('status')->unique()->values()->all());
        $this->assertSame('Your ResiSquare payment of £29.00 failed', $logs->firstWhere('channel', 'email')->subject);

        $bells = DB::table('notifications')->where('notifiable_id', $user->id)->where('event_key', PaymentFailedNotice::IDENTIFIER)->get();
        $this->assertCount(1, $bells);
        $this->assertSame(route('backend.billing.index'), $bells[0]->action_url);
        $this->assertStringContainsString('We will try again on 13 Jun 2026', $bells[0]->data);
    }

    public function test_each_retry_that_fails_is_told(): void
    {
        [, $account, $subscription] = $this->landlord();
        $invoice = 'in_retry_'.uniqid();

        app(StripeWebhookService::class)->handle($this->event($subscription, $invoice, 1, now()->addDays(3)->timestamp));
        app(StripeWebhookService::class)->handle($this->event($subscription, $invoice, 2, null));

        Mail::assertSent(MailManager::class, 2);
        $this->assertSame(2, NotificationLog::query()->where('account_id', $account->id)
            ->where('identifier', PaymentFailedNotice::IDENTIFIER)->where('channel', 'email')->count());
    }

    public function test_the_email_says_whether_stripe_will_try_again(): void
    {
        [, , $subscription] = $this->landlord();
        $notice = app(PaymentFailedNotice::class);

        $retrying = $notice->message($subscription, (object) [
            'amount_due' => 2900, 'currency' => 'gbp', 'next_payment_attempt' => now()->addDays(3)->timestamp,
            'hosted_invoice_url' => 'https://invoice.stripe.com/i/test',
        ])['email'];
        $this->assertStringContainsString('We will try your card again on 13 June 2026.', $retrying);
        $this->assertStringContainsString('href="https://invoice.stripe.com/i/test"', $retrying);
        $this->assertStringContainsString('Notice &lt;Lettings&gt;', $retrying);

        $final = $notice->message($subscription, (object) ['amount_due' => 29000, 'currency' => 'gbp', 'next_payment_attempt' => null])['email'];
        $this->assertStringContainsString('This was the last automatic attempt', $final);
        $this->assertStringContainsString('£290.00', $final);
        $this->assertStringNotContainsString('Pay the invoice', $final);

        // No invoice details: the plan price is used.
        $this->assertStringContainsString('£29.00 a month', $notice->message($subscription)['subject']);
    }

    public function test_a_failed_email_stays_in_the_log_for_retry_and_the_account_is_still_marked_past_due(): void
    {
        [$user, $account, $subscription] = $this->landlord();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Mailbox offline'));

        app(StripeWebhookService::class)->handle($this->event($subscription, 'in_offline_'.uniqid(), 1, null));

        $this->assertSame('past_due', $account->fresh()->status);
        $email = NotificationLog::query()->where('account_id', $account->id)
            ->where('identifier', PaymentFailedNotice::IDENTIFIER)->where('channel', 'email')->firstOrFail();
        $this->assertSame('failed', $email->status);
        $this->assertLessThan((int) $email->max_attempts, (int) $email->attempt);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $user->id)->where('event_key', PaymentFailedNotice::IDENTIFIER)->count());
    }

    private function event(AccountSubscription $subscription, string $invoiceId, int $attempt, ?int $nextAttempt): Event
    {
        return Event::constructFrom([
            'id' => 'evt_'.uniqid(),
            'type' => 'invoice.payment_failed',
            'data' => ['object' => [
                'id' => $invoiceId,
                'object' => 'invoice',
                'subscription' => $subscription->stripe_subscription_id,
                'amount_due' => 2900,
                'currency' => 'gbp',
                'attempt_count' => $attempt,
                'next_payment_attempt' => $nextAttempt,
            ]],
        ]);
    }

    /**
     * @return array{0: User, 1: Account, 2: AccountSubscription}
     */
    private function landlord(): array
    {
        $user = User::create([
            'name' => 'Failed Payment Landlord',
            'email' => 'failed-pay-'.uniqid().'@resisquare.test',
            'password' => bcrypt('password'),
            'status' => 1,
        ]);
        $user->assignRole(Role::findOrCreate('Landlord', 'web'));

        $planId = DB::table('plans')->insertGetId([
            'code' => 'failed-pay-plan-'.uniqid(), 'name' => 'Failed Pay Plan', 'target_account_type' => 'landlord',
            'monthly_price_minor' => 2900, 'annual_price_minor' => 29000, 'currency' => 'GBP', 'trial_days' => 7,
            'property_limit' => 5, 'branch_limit' => 0, 'staff_limit' => 0, 'property_manager_limit' => 0,
            'allow_contact_login' => 1, 'is_active' => 1, 'sort_order' => 99, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('accounts')->insertGetId([
            'owner_user_id' => $user->id, 'account_type' => 'landlord', 'account_name' => 'Notice <Lettings>',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('account_users')->insert([
            'account_id' => $accountId, 'user_id' => $user->id, 'member_type' => 'owner', 'access_level' => 'full',
            'can_login' => 1, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subscription = AccountSubscription::create([
            'account_id' => $accountId, 'plan_id' => $planId, 'billing_cycle' => 'monthly', 'status' => 'active',
            'stripe_subscription_id' => 'sub_failed_'.uniqid(), 'current_period_end' => now()->addMonth(),
        ]);

        return [$user, Account::findOrFail($accountId), $subscription];
    }
}
