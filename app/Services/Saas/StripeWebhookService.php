<?php

namespace App\Services\Saas;

use App\Mail\MailManager;
use App\Models\AccountSubscription;
use App\Models\AccountSubscriptionAddon;
use App\Models\Addon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\Stripe;
use Stripe\StripeObject;
use Stripe\Subscription;

class StripeWebhookService
{
    public function __construct(
        private readonly AccountWelcomeEmailService $welcomeEmailService
    ) {
    }

    public function handle(object $event): void
    {
        $eventId = is_string($event->id ?? null) ? (string) $event->id : '';
        $lockKey = $eventId !== '' ? 'stripe_webhook_event:'.$eventId : null;

        if ($lockKey !== null && ! Cache::add($lockKey, 1, now()->addDays(30))) {
            Log::info('Stripe webhook ignored: duplicate event', [
                'event_id' => $eventId,
                'event_type' => $event->type ?? null,
            ]);

            return;
        }

        $object = $event->data->object ?? null;

        try {
            match ($event->type ?? null) {
                'checkout.session.completed' => $this->handleCheckoutSessionCompleted($object),
                'checkout.session.expired' => $this->handleCheckoutSessionExpired($object),
                'customer.subscription.created' => $this->handleSubscriptionCreatedOrUpdated($object),
                'customer.subscription.updated' => $this->handleSubscriptionCreatedOrUpdated($object),
                'customer.subscription.deleted' => $this->handleSubscriptionDeleted($object),
                'invoice.payment_succeeded' => $this->handleInvoicePaymentSucceeded($object),
                'invoice.payment_failed' => $this->handleInvoicePaymentFailed($object),
                default => Log::info('Stripe webhook ignored: unhandled event type', [
                    'event_id' => $event->id ?? null,
                    'event_type' => $event->type ?? null,
                ]),
            };
        } catch (\Throwable $exception) {
            // The event was not applied. Release the marker so Stripe's retry
            // is processed instead of being ignored as a duplicate.
            if ($lockKey !== null) {
                Cache::forget($lockKey);
            }

            throw $exception;
        }
    }

    public function handleCheckoutSessionCompleted(mixed $session): void
    {
        if (! $session || $this->metadataValue($session->metadata ?? [], 'type') !== 'plan_subscription') {
            return;
        }

        $subscription = $this->subscriptionFromMetadata($session->metadata ?? []);
        if (! $subscription) {
            Log::warning('Stripe checkout session missing local subscription metadata', [
                'checkout_session_id' => $this->stripeId($session),
            ]);
            return;
        }

        $stripeSubscription = $session->subscription ?? null;
        $stripeSubscriptionId = $this->stripeId($stripeSubscription);
        if ($stripeSubscriptionId) {
            $subscription->forceFill([
                'stripe_subscription_id' => $stripeSubscriptionId,
            ])->save();

            if (is_object($stripeSubscription) && isset($stripeSubscription->status)) {
                $this->syncSubscriptionFromStripe($stripeSubscription, $subscription);
            } elseif ($retrieved = $this->retrieveSubscription($stripeSubscriptionId)) {
                $this->syncSubscriptionFromStripe($retrieved, $subscription);
            }
        }
    }

    private function handleSubscriptionCreatedOrUpdated(mixed $stripeSubscription): void
    {
        if (! $stripeSubscription) {
            return;
        }

        $this->syncSubscriptionFromStripe($stripeSubscription);
    }

    private function handleCheckoutSessionExpired(mixed $session): void
    {
        if (! $session || $this->metadataValue($session->metadata ?? [], 'type') !== 'plan_subscription') {
            return;
        }

        $subscription = $this->subscriptionFromMetadata($session->metadata ?? []);
        if (! $subscription || $subscription->stripe_subscription_id) {
            return;
        }

        // Closing Checkout is not a cancellation: a trial runs on (accounts:expire-trials ends it) and a
        // past-due account stays past due. Only a plan marked active without ever being paid is ended.
        if ($subscription->status !== 'active') {
            return;
        }

        $subscription->forceFill([
            'status' => 'expired',
            'cancelled_at' => $subscription->cancelled_at ?: now(),
        ])->save();

        $this->syncAccountStatus($subscription, 'expired');
    }

    private function handleSubscriptionDeleted(mixed $stripeSubscription): void
    {
        $stripeSubscriptionId = $this->stripeId($stripeSubscription);
        if (! $stripeSubscriptionId) {
            return;
        }

        $subscription = AccountSubscription::query()
            ->where('stripe_subscription_id', $stripeSubscriptionId)
            ->first();

        if (! $subscription) {
            Log::warning('Stripe subscription deleted for missing local subscription', [
                'stripe_subscription_id' => $stripeSubscriptionId,
            ]);
            return;
        }

        $subscription->forceFill([
            'status' => 'cancelled',
            'cancel_at_period_end' => false,
            'cancelled_at' => $subscription->cancelled_at ?: now(),
        ])->save();

        $this->syncAccountStatus($subscription, 'cancelled');

        AccountSubscriptionAddon::query()
            ->where('account_subscription_id', $subscription->id)
            ->where('status', 'active')
            ->update(['status' => 'cancelled']);
    }

    private function handleInvoicePaymentSucceeded(mixed $invoice): void
    {
        $stripeSubscriptionId = $this->invoiceSubscriptionId($invoice);
        if (! $stripeSubscriptionId) {
            return;
        }

        $subscription = AccountSubscription::query()
            ->where('stripe_subscription_id', $stripeSubscriptionId)
            ->first();

        if (! $subscription) {
            Log::warning('Stripe invoice payment succeeded for missing local subscription', [
                'stripe_subscription_id' => $stripeSubscriptionId,
            ]);
            return;
        }

        if ($stripeSubscription = $this->retrieveSubscription($stripeSubscriptionId)) {
            $this->syncSubscriptionFromStripe($stripeSubscription, $subscription);

            return;
        }

        // Without Stripe's own copy, an invoice alone must not restart a subscription that has ended.
        if ($this->hasEnded($subscription, 'invoice.payment_succeeded', $invoice)) {
            return;
        }

        $updates = ['status' => 'active'];
        if ($periodStart = $this->invoicePeriodTimestamp($invoice, 'start')) {
            $updates['current_period_start'] = $this->carbonFromTimestamp($periodStart);
        }
        if ($periodEnd = $this->invoicePeriodTimestamp($invoice, 'end')) {
            $updates['current_period_end'] = $this->carbonFromTimestamp($periodEnd);
        }

        $subscription->forceFill($updates)->save();
        $this->syncAccountStatus($subscription, 'active');
    }

    private function handleInvoicePaymentFailed(mixed $invoice): void
    {
        $stripeSubscriptionId = $this->invoiceSubscriptionId($invoice);
        if (! $stripeSubscriptionId) {
            return;
        }

        $subscription = AccountSubscription::query()
            ->where('stripe_subscription_id', $stripeSubscriptionId)
            ->first();

        if (! $subscription) {
            Log::warning('Stripe invoice payment failed for missing local subscription', [
                'stripe_subscription_id' => $stripeSubscriptionId,
            ]);
            return;
        }

        // Stripe can send the last failed invoice after the subscription was deleted. Past due is not
        // blocked, so applying it would reopen a cancelled account.
        if ($this->hasEnded($subscription, 'invoice.payment_failed', $invoice)) {
            return;
        }

        $subscription->forceFill([
            'status' => 'past_due',
        ])->save();

        $this->syncAccountStatus($subscription, 'past_due');

        Log::warning('Stripe subscription payment failed; account marked past_due', [
            'account_id' => $subscription->account_id,
            'stripe_subscription_id' => $stripeSubscriptionId,
            'stripe_invoice_id' => $this->stripeId($invoice),
        ]);

        // The status change above is what matters to Stripe; a notice problem must not make it redeliver.
        try {
            app(PaymentFailedNotice::class)->send($subscription, is_object($invoice) ? $invoice : null);
        } catch (\Throwable $exception) {
            Log::error('Payment failed notice could not be created', [
                'account_id' => $subscription->account_id,
                'stripe_invoice_id' => $this->stripeId($invoice),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function hasEnded(AccountSubscription $subscription, string $eventType, mixed $invoice): bool
    {
        if (! in_array($subscription->status, ['cancelled', 'expired'], true)) {
            return false;
        }

        Log::info('Stripe invoice event ignored: the subscription has ended', [
            'event_type' => $eventType,
            'account_subscription_id' => $subscription->id,
            'stripe_invoice_id' => $this->stripeId($invoice),
        ]);

        return true;
    }

    private function syncSubscriptionFromStripe(mixed $stripeSubscription, ?AccountSubscription $subscription = null): ?AccountSubscription
    {
        $stripeSubscriptionId = $this->stripeId($stripeSubscription);
        if (! $stripeSubscriptionId) {
            return null;
        }

        $subscription ??= AccountSubscription::query()
            ->where('stripe_subscription_id', $stripeSubscriptionId)
            ->first();

        $subscription ??= $this->subscriptionFromMetadata($stripeSubscription->metadata ?? []);

        if (! $subscription) {
            Log::warning('Stripe subscription sync missing local subscription', [
                'stripe_subscription_id' => $stripeSubscriptionId,
            ]);
            return null;
        }

        $stripeStatus = (string) ($stripeSubscription->status ?? '');
        $mappedStatus = $this->mapStripeStatus($stripeStatus);
        $priceId = $this->subscriptionPriceId($stripeSubscription);

        $ended = in_array($subscription->status, ['cancelled', 'expired'], true);
        $live = in_array($mappedStatus, ['trialing', 'active'], true);

        // After buying again, late events about the old Stripe subscription still carry this record's
        // metadata. Another subscription may only take the record over when it ended and the new one is live.
        if ($subscription->stripe_subscription_id
            && $subscription->stripe_subscription_id !== $stripeSubscriptionId
            && ! ($ended && $live)) {
            Log::info('Stripe subscription sync ignored: record belongs to another subscription', [
                'stripe_subscription_id' => $stripeSubscriptionId,
                'account_subscription_id' => $subscription->id,
            ]);

            return null;
        }

        $updates = [
            'stripe_subscription_id' => $stripeSubscriptionId,
            'status' => $mappedStatus,
            // The billing portal schedules a cancellation with "cancel_at" and leaves the flag false.
            'cancel_at_period_end' => (bool) ($stripeSubscription->cancel_at_period_end ?? false)
                || ($mappedStatus !== 'cancelled' && ! empty($stripeSubscription->cancel_at ?? null)),
        ];

        if ($ended && $live) {
            $updates['cancelled_at'] = null;
            if ($plan = $subscription->plan) {
                $updates['price_at_signup_minor'] = $subscription->billing_cycle === 'annual'
                    ? $plan->annual_price_minor
                    : $plan->monthly_price_minor;
                $updates['currency_at_signup'] = $plan->currency ?: 'GBP';
                $updates['plan_name_at_signup'] = $plan->name;
            }
        }

        if ($priceId) {
            $updates['stripe_price_id'] = $priceId;
        }

        if ($periodStart = $this->subscriptionPeriodTimestamp($stripeSubscription, 'current_period_start')) {
            $updates['current_period_start'] = $this->carbonFromTimestamp($periodStart);
        }

        if ($periodEnd = $this->subscriptionPeriodTimestamp($stripeSubscription, 'current_period_end')) {
            $updates['current_period_end'] = $this->carbonFromTimestamp($periodEnd);
        }

        if ($trialStart = $this->timestampValue($stripeSubscription, 'trial_start')) {
            $updates['trial_started_at'] = $this->carbonFromTimestamp($trialStart);
        }

        if ($trialEnd = $this->timestampValue($stripeSubscription, 'trial_end')) {
            $updates['trial_ends_at'] = $this->carbonFromTimestamp($trialEnd);
        }

        if ($mappedStatus === 'cancelled') {
            $updates['cancelled_at'] = $subscription->cancelled_at ?: now();
        }

        $subscription->forceFill($updates)->save();

        $this->syncAccountStatus($subscription, $mappedStatus);
        $this->syncAddonItems($stripeSubscription, $subscription);

        return $subscription;
    }

    private function syncAddonItems(mixed $stripeSubscription, AccountSubscription $subscription): void
    {
        $seenStripeItemIds = [];

        foreach ($this->subscriptionItems($stripeSubscription) as $item) {
            $addonId = $this->metadataValue($item->metadata ?? [], 'addon_id');
            if (! $addonId) {
                continue;
            }

            $addon = Addon::find($addonId);
            if (! $addon) {
                Log::warning('Stripe subscription addon item references missing addon', [
                    'addon_id' => $addonId,
                    'stripe_subscription_item_id' => $this->stripeId($item),
                    'account_subscription_id' => $subscription->id,
                ]);
                continue;
            }

            $stripeItemId = $this->stripeId($item);
            if (! $stripeItemId) {
                continue;
            }

            $seenStripeItemIds[] = $stripeItemId;
            $priceId = $this->itemPriceId($item);
            $quantity = max(1, (int) ($item->quantity ?? 1));

            $subscriptionAddon = AccountSubscriptionAddon::query()
                ->where('stripe_subscription_item_id', $stripeItemId)
                ->first();

            $subscriptionAddon ??= AccountSubscriptionAddon::query()
                ->where('account_subscription_id', $subscription->id)
                ->where('account_id', $subscription->account_id)
                ->where('addon_id', $addon->id)
                ->where('status', 'active')
                ->first();

            $attributes = [
                'account_subscription_id' => $subscription->id,
                'account_id' => $subscription->account_id,
                'addon_id' => $addon->id,
                'quantity' => $quantity,
                'billing_cycle' => $subscription->billing_cycle,
                'status' => 'active',
                'stripe_subscription_item_id' => $stripeItemId,
                'stripe_price_id' => $priceId,
                'price_at_purchase_minor' => $subscription->billing_cycle === 'annual'
                    ? $addon->annual_price_minor
                    : $addon->monthly_price_minor,
                'addon_name_at_purchase' => $addon->name,
            ];

            if ($subscriptionAddon) {
                $subscriptionAddon->update($attributes);
            } else {
                AccountSubscriptionAddon::create($attributes);
            }
        }

        if ($seenStripeItemIds !== []) {
            AccountSubscriptionAddon::query()
                ->where('account_subscription_id', $subscription->id)
                ->where('status', 'active')
                ->whereNotNull('stripe_subscription_item_id')
                ->whereNotIn('stripe_subscription_item_id', $seenStripeItemIds)
                ->update(['status' => 'cancelled']);
        }
    }

    private function subscriptionFromMetadata(mixed $metadata): ?AccountSubscription
    {
        $subscriptionId = $this->metadataValue($metadata, 'account_subscription_id');
        if (! $subscriptionId) {
            Log::warning('Stripe metadata missing account_subscription_id');
            return null;
        }

        $query = AccountSubscription::query()->whereKey($subscriptionId);

        if ($accountId = $this->metadataValue($metadata, 'account_id')) {
            $query->where('account_id', $accountId);
        }

        return $query->first();
    }

    private function syncAccountStatus(AccountSubscription $subscription, string $subscriptionStatus): void
    {
        $subscription->loadMissing('account');

        if (! $subscription->account) {
            Log::warning('Stripe subscription status sync missing account', [
                'account_subscription_id' => $subscription->id,
                'account_id' => $subscription->account_id,
            ]);

            return;
        }

        if (! $this->shouldSyncAccountStatus($subscription)) {
            return;
        }

        $accountStatus = match ($subscriptionStatus) {
            'trialing', 'active', 'past_due', 'cancelled' => $subscriptionStatus,
            'expired' => 'cancelled',
            default => null,
        };

        // A Resisquare admin suspended or closed this account. Billing events keep the subscription in
        // step, but only an admin lifts that; a renewal or a new checkout must not.
        $adminLocked = in_array($subscription->account->status, ['suspended', 'cancelled'], true)
            && $subscription->account->status_changed_by;

        if ($accountStatus && $accountStatus !== 'cancelled' && $adminLocked) {
            Log::info('Stripe webhook left an admin-locked account locked', [
                'account_id' => $subscription->account_id,
                'subscription_status' => $subscriptionStatus,
            ]);
            $accountStatus = null;
        }

        if ($accountStatus) {
            $accountUpdates = ['status' => $accountStatus];

            if ($subscription->trial_started_at) {
                $accountUpdates['trial_started_at'] = $subscription->trial_started_at;
            }
            if ($subscription->trial_ends_at) {
                $accountUpdates['trial_ends_at'] = $subscription->trial_ends_at;
            }
            // Billing ended the subscription: drop an older admin marker so the owner can buy again.
            // An account an admin has locked keeps it.
            if ($accountStatus === 'cancelled' && ! $adminLocked) {
                $accountUpdates['status_changed_by'] = null;
                $accountUpdates['status_reason'] = null;
                $accountUpdates['status_changed_at'] = now();
            }

            $subscription->account->forceFill($accountUpdates)->save();

            if (in_array($subscriptionStatus, ['trialing', 'active'], true)) {
                // This also covers accounts created before welcome-email delivery
                // was added, and retries a transient registration mail failure.
                $this->welcomeEmailService->send($subscription->account);
                $this->sendSubscriptionActivationEmail($subscription);
            }
        }
    }

    private function sendSubscriptionActivationEmail(AccountSubscription $subscription): void
    {
        if ($subscription->status !== 'active') {
            return;
        }

        $subscription->loadMissing(['account.owner', 'plan']);
        $account = $subscription->account;

        if (! $account || $account->subscription_activation_email_sent_at) {
            return;
        }

        $recipient = $account->owner?->email ?: $account->billing_email;
        if (! $recipient) {
            Log::warning('Stripe subscription activated without a notification email address', [
                'account_subscription_id' => $subscription->id,
                'account_id' => $subscription->account_id,
            ]);

            return;
        }

        $ownerName = trim((string) ($account->owner?->first_name ?: $account->owner?->name));
        $greetingName = e($ownerName ?: 'there');
        $workspace = e($account->account_name ?: 'your workspace');
        $planName = e((string) ($subscription->plan?->name ?: $subscription->plan_name_at_signup ?: 'your plan'));
        $billingCycle = e(ucfirst((string) ($subscription->billing_cycle ?: 'monthly')));
        $renewal = $subscription->current_period_end
            ? e($subscription->current_period_end->format('j F Y'))
            : 'See billing';
        $minor = $subscription->billing_cycle === 'annual'
            ? (int) ($subscription->plan?->annual_price_minor ?? $subscription->price_at_signup_minor ?? 0)
            : (int) ($subscription->plan?->monthly_price_minor ?? $subscription->price_at_signup_minor ?? 0);
        $amount = '£'.number_format($minor / 100, 2);
        $billingUrl = e(route('backend.billing.index'));

        $content = "
            <p>Hi {$greetingName},</p>
            <p>Thank you for subscribing to ResiSquare. Your workspace account for <strong>{$workspace}</strong> is now active on the <strong>{$planName} Plan</strong>.</p>
            <h3>Subscription Details:</h3>
            <ul>
                <li><strong>Plan:</strong> {$planName}</li>
                <li><strong>Billing Cycle:</strong> {$billingCycle}</li>
                <li><strong>Next Renewal Date:</strong> {$renewal}</li>
                <li><strong>Invoice Amount:</strong> {$amount}</li>
            </ul>
            <p><a href=\"{$billingUrl}\">View Subscription &amp; Invoices</a></p>
            <p>Best regards,<br>The ResiSquare Team</p>
        ";

        try {
            Mail::to($recipient)->send(new MailManager([
                'subject' => 'Your ResiSquare subscription is active',
                'content' => $content,
                'attachments' => [],
            ]));

            $account->forceFill([
                'subscription_activation_email_sent_at' => now(),
            ])->save();

            Log::info('Stripe subscription activation email sent', [
                'account_subscription_id' => $subscription->id,
                'account_id' => $subscription->account_id,
                'recipient' => $recipient,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Stripe subscription activation email failed', [
                'account_subscription_id' => $subscription->id,
                'account_id' => $subscription->account_id,
                'recipient' => $recipient,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function shouldSyncAccountStatus(AccountSubscription $subscription): bool
    {
        $latestSubscriptionId = AccountSubscription::query()
            ->where('account_id', $subscription->account_id)
            ->latest()
            ->value('id');

        return (int) $latestSubscriptionId === (int) $subscription->id;
    }

    private function retrieveSubscription(string $stripeSubscriptionId): mixed
    {
        $secret = config('services.stripe.secret');
        if (! $secret) {
            return null;
        }

        Stripe::setApiKey($secret);

        try {
            return Subscription::retrieve($stripeSubscriptionId);
        } catch (\Throwable) {
            return null;
        }
    }

    private function subscriptionItems(mixed $stripeSubscription): array
    {
        $items = $stripeSubscription->items->data ?? [];

        return is_array($items) ? $items : [];
    }

    private function subscriptionPriceId(mixed $stripeSubscription): ?string
    {
        $firstPriceId = null;

        foreach ($this->subscriptionItems($stripeSubscription) as $item) {
            $priceId = $this->itemPriceId($item);
            $firstPriceId ??= $priceId;

            if (! $this->metadataValue($item->metadata ?? [], 'addon_id')) {
                return $priceId;
            }
        }

        return $firstPriceId;
    }

    private function itemPriceId(mixed $item): ?string
    {
        return $this->stripeId($item->price ?? null);
    }

    private function invoiceSubscriptionId(mixed $invoice): ?string
    {
        return $this->stripeId($invoice->subscription ?? null)
            ?: $this->stripeId($invoice->parent->subscription_details->subscription ?? null);
    }

    private function invoicePeriodTimestamp(mixed $invoice, string $field): ?int
    {
        $line = $invoice->lines->data[0] ?? null;
        $timestamp = $line?->period?->{$field} ?? null;

        return $timestamp ? (int) $timestamp : null;
    }

    private function subscriptionPeriodTimestamp(mixed $stripeSubscription, string $field): ?int
    {
        $timestamp = $stripeSubscription->{$field} ?? null;
        if ($timestamp) {
            return (int) $timestamp;
        }

        $firstItem = $this->subscriptionItems($stripeSubscription)[0] ?? null;
        $timestamp = $firstItem?->{$field} ?? null;

        return $timestamp ? (int) $timestamp : null;
    }

    private function carbonFromTimestamp(int $timestamp): Carbon
    {
        return Carbon::createFromTimestamp($timestamp);
    }

    private function timestampValue(mixed $object, string $field): ?int
    {
        $timestamp = $object->{$field} ?? null;

        return $timestamp ? (int) $timestamp : null;
    }

    private function metadataValue(mixed $metadata, string $key): ?string
    {
        $metadata = $this->toArray($metadata);
        $value = $metadata[$key] ?? null;

        return $value !== null && $value !== '' ? (string) $value : null;
    }

    private function toArray(mixed $value): array
    {
        if ($value instanceof StripeObject) {
            return $value->toArray();
        }

        return is_array($value) ? $value : [];
    }

    private function stripeId(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_object($value) && isset($value->id)) {
            return (string) $value->id;
        }

        return null;
    }

    private function mapStripeStatus(string $stripeStatus): string
    {
        return match ($stripeStatus) {
            'trialing' => 'trialing',
            'active' => 'active',
            'past_due' => 'past_due',
            'canceled', 'cancelled' => 'cancelled',
            'unpaid', 'incomplete' => 'past_due',
            'paused' => 'cancelled',
            'incomplete_expired' => 'expired',
            default => 'past_due',
        };
    }
}
