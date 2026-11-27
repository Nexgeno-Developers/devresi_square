<?php

namespace App\Services\Saas;

use App\Jobs\SendNotificationJob;
use App\Models\AccountSubscription;
use App\Models\NotificationLog;
use App\Support\SubscriptionBillingState;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * "Your payment failed" email and in-app notice for a ResiSquare subscription, sent from Stripe's
 * invoice.payment_failed webhook. One notice per failed attempt on an invoice: Stripe sends the
 * event again for each retry, and a redelivered event is never told twice.
 * Both are written to notification_logs, so a failed email is retried by notifications:retry.
 */
class PaymentFailedNotice
{
    public const IDENTIFIER = 'account.payment_failed';

    /**
     * @param  object|null  $invoice  The Stripe invoice from the webhook.
     * @return string sent | failed | already | no_recipient
     */
    public function send(AccountSubscription $subscription, ?object $invoice = null): string
    {
        $subscription->loadMissing(['account.owner', 'plan']);
        $account = $subscription->account;
        $owner = $account?->owner;
        $recipient = $owner?->email ?: $account?->billing_email;

        if (! $account || ! $recipient) {
            return 'no_recipient';
        }

        $invoiceId = is_string($invoice->id ?? null) ? $invoice->id : null;
        $attempt = (int) ($invoice->attempt_count ?? 0);
        // Without an invoice id, fall back to one notice per subscription per day.
        $key = $account->id.'|'.($invoiceId ? $invoiceId.'|'.$attempt : $subscription->id.'|'.now()->toDateString());

        if (NotificationLog::query()->where('idempotency_key', $this->key($key, 'email'))->exists()) {
            return 'already';
        }

        $message = $this->message($subscription, $invoice);
        $common = [
            'account_id' => $account->id,
            'identifier' => self::IDENTIFIER,
            'notifiable_type' => ($owner ?? $account)->getMorphClass(),
            'notifiable_id' => ($owner ?? $account)->getKey(),
            'subject_type' => $subscription->getMorphClass(),
            'subject_id' => $subscription->id,
            'payload' => [
                'action_url' => route('backend.billing.index'),
                'category' => 'system',
                'priority' => 'high',
                'stripe_invoice_id' => $invoiceId,
                'attempt_count' => $attempt,
            ],
            'status' => 'pending',
            'attempt' => 0,
            'max_attempts' => (int) config('notification_system.max_attempts', 3),
        ];

        try {
            $email = NotificationLog::create($common + [
                'channel' => 'email',
                'recipient' => $recipient,
                'subject' => $message['subject'],
                'message' => $message['email'],
                'idempotency_key' => $this->key($key, 'email'),
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'already';
        }

        if ($owner) {
            $bell = NotificationLog::create($common + [
                'channel' => 'system',
                'subject' => $message['title'],
                'message' => $message['bell'],
                'idempotency_key' => $this->key($key, 'system'),
            ]);
            $this->deliver($bell);
        }

        return $this->deliver($email) ? 'sent' : 'failed';
    }

    /**
     * @return array{subject: string, title: string, bell: string, email: string}
     */
    public function message(AccountSubscription $subscription, ?object $invoice = null): array
    {
        $account = $subscription->account;
        $workspace = $account?->account_name ?: 'your workspace';
        $amount = $this->amount($subscription, $invoice);
        $nextAttempt = ($invoice->next_payment_attempt ?? null)
            ? Carbon::createFromTimestamp((int) $invoice->next_payment_attempt)->timezone(config('app.timezone'))
            : null;
        $payUrl = is_string($invoice->hosted_invoice_url ?? null) ? $invoice->hosted_invoice_url : null;

        if ($nextAttempt) {
            $lines = [
                'We will try your card again on '.$nextAttempt->format('j F Y').'.',
                'To sort it out now, update your card in Settings, then Manage billing. You can keep using your workspace in the meantime.',
            ];
            $bell = 'We could not take '.$amount.'. We will try again on '.$nextAttempt->format('j M Y').'. Update your card in Manage billing.';
        } else {
            $lines = [
                'This was the last automatic attempt to take the payment.',
                'Update your card in Settings, then Manage billing, and pay the invoice to keep your subscription.',
                'If it stays unpaid, your subscription may be cancelled and access to your workspace paused. Your data is kept.',
            ];
            $bell = 'We could not take '.$amount.' and will not try again. Update your card and pay in Manage billing.';
        }

        $name = e(trim((string) ($account?->owner?->first_name ?: $account?->owner?->name)) ?: 'there');
        $email = '<p>Hi '.$name.',</p>'
            .'<p>We could not take the payment of <strong>'.e($amount).'</strong> for your ResiSquare subscription for <strong>'.e($workspace).'</strong>.</p>'
            .implode('', array_map(fn (string $line) => '<p>'.e($line).'</p>', $lines))
            .'<p><a href="'.e(route('backend.billing.index')).'">Manage billing</a>'
            .($payUrl ? ' &nbsp;|&nbsp; <a href="'.e($payUrl).'">Pay the invoice</a>' : '').'</p>'
            .'<p>If you have already updated your card, you can ignore this email.</p>'
            .'<p>Best regards,<br>The ResiSquare Team</p>';

        return [
            'subject' => 'Your ResiSquare payment of '.$amount.' failed',
            'title' => 'Payment failed',
            'bell' => $bell,
            'email' => $email,
        ];
    }

    /** The amount Stripe tried to take, falling back to the plan price. */
    private function amount(AccountSubscription $subscription, ?object $invoice): string
    {
        if (isset($invoice->amount_due) && is_numeric($invoice->amount_due)) {
            $currency = strtoupper((string) ($invoice->currency ?? '') ?: ($subscription->currency_at_signup ?: 'GBP'));

            return rs_money((int) $invoice->amount_due, true, $currency);
        }

        return SubscriptionBillingState::price($subscription);
    }

    private function deliver(NotificationLog $log): bool
    {
        try {
            // Inline, as in TrialEndingNotice: a first failure must not report "gave up" while retries remain.
            (new SendNotificationJob($log))->handle();

            return $log->fresh()?->status === 'sent';
        } catch (\Throwable $exception) {
            // The log row stays "failed", and notifications:retry tries it again.
            Log::error('Payment failed notice could not be delivered', [
                'account_id' => $log->account_id,
                'channel' => $log->channel,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function key(string $invoice, string $channel): string
    {
        return hash('sha256', self::IDENTIFIER.'|'.$invoice.'|'.$channel);
    }
}
