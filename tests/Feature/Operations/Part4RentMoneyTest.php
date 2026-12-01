<?php

namespace Tests\Feature\Operations;

use App\Models\Account;
use App\Models\BankDetails;
use App\Models\Property;
use App\Models\RentInvoice;
use App\Models\RentPayment;
use App\Models\Tenancy;
use App\Models\User;
use App\Services\Finance\RentFinanceService;
use App\Services\Finance\RentStripeCheckoutService;
use App\Services\Saas\PortalAccessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 4: rent invoices, payments, voids, rent bank details, card payment and
 * the rent Stripe webhook. See docs/qa/ops-data-part4-rent-money.md.
 */
class Part4RentMoneyTest extends TestCase
{
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part4';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seedRoles();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: Account, 2: Property, 3: Tenancy, 4: User}
     */
    private function letWithTenant(): array
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenancy = Tenancy::create([
            'account_id' => $account->id, 'property_id' => $property->id, 'status' => 'Active', 'move_in' => '2026-08-01',
            'rent' => 1000, 'deposit' => 1000, 'frequency' => 'Monthly', 'rent_due_day' => 1, 'term_months' => 12,
        ]);
        $tenant = $this->makeUser('Tenant');
        app(PortalAccessService::class)->inviteTenant($account, $property, $tenant, $tenancy, $owner);

        return [$owner, $account, $property, $tenancy, $tenant];
    }

    private function invoice(Account $account, Tenancy $tenancy, User $tenant, float $amount = 1000): RentInvoice
    {
        return app(RentFinanceService::class)->createInvoice($account->id, [
            'tenancy_id' => $tenancy->id, 'tenant_user_id' => $tenant->id, 'amount' => $amount,
            'issue_date' => '2026-08-01', 'due_date' => '2026-08-01',
        ]);
    }

    public function test_rent_invoices_payments_and_voids(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        [$other, $otherAccount] = $this->freshLandlord();
        $coOwner = $this->portalUser($account, $property, 'owner');
        $issue = fn (array $extra = []) => $extra + [
            'tenancy_id' => $tenancy->id, 'tenant_user_id' => $tenant->id, 'amount' => 1000,
            'issue_date' => '2026-08-01', 'due_date' => '2026-08-05', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31',
        ];

        [$create, $changes] = $this->operation('Issue a rent invoice', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.store'), $issue()));
        $create->assertRedirect();
        $invoice = RentInvoice::query()->where('tenancy_id', $tenancy->id)->latest('id')->firstOrFail();
        $this->assertEquals(1000, (float) $invoice->balance);
        // The invoice, and the tenant is told by email and in the app.
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'rent_invoices' => '+1'], $changes);

        [$wrongTenant, $changes] = $this->operation('Issue an invoice to someone not on the tenancy', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.store'), $issue(['tenant_user_id' => $other->id])));
        $wrongTenant->assertSessionHasErrors('tenant_user_id');
        $this->assertNoDataChanged($changes);

        [$cross, $changes] = $this->operation("Another landlord issues an invoice on this tenancy", 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.finance.store'), $issue()));
        $this->assertContains($cross->getStatusCode(), [302, 403, 404]);
        $this->assertNoDataChanged($changes);

        [$coIssue, $changes] = $this->operation('View-only co-owner issues a rent invoice', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.finance.store'), $issue()));
        $this->assertContains($coIssue->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes, 'A view-only co-owner must not bill the tenant.');

        [$part, $changes] = $this->operation('Record a part payment (bank transfer)', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.payments.store', $invoice->id), [
            'amount' => 400, 'paid_at' => '2026-08-03', 'method' => 'bank_transfer', 'reference' => 'BACS 123',
        ]));
        $part->assertRedirect();
        $this->assertEquals(600, (float) $invoice->fresh()->balance);
        // Payment, balance, audit entry; tenant and landlord each get a receipt.
        $this->assertChanges(['audit_events' => '+1', 'notification_logs' => '+4', 'notifications' => '+2', 'rent_invoices' => '~1', 'rent_payments' => '+1'], $changes);

        [$over, $changes] = $this->operation('Record more than the balance', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.payments.store', $invoice->id), [
            'amount' => 700, 'paid_at' => '2026-08-04', 'method' => 'cash',
        ]));
        $over->assertSessionHasErrors('amount');
        $this->assertNoDataChanged($changes);

        [$crossPay, $changes] = $this->operation('Another landlord records a payment', 'other landlord', fn () => $this->as($other, $otherAccount)->post(route('admin.finance.payments.store', $invoice->id), [
            'amount' => 600, 'paid_at' => '2026-08-04', 'method' => 'cash',
        ]));
        $this->assertContains($crossPay->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$coPay, $changes] = $this->operation('View-only co-owner records a payment', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.finance.payments.store', $invoice->id), [
            'amount' => 600, 'paid_at' => '2026-08-04', 'method' => 'cash',
        ]));
        $this->assertContains($coPay->getStatusCode(), [302, 403]);
        $this->assertEquals(600, (float) $invoice->fresh()->balance, 'A view-only co-owner must not mark rent as paid.');
        $this->assertNoDataChanged($changes);

        [$tenantPay, $changes] = $this->operation('Tenant records a cash payment on their own invoice', 'tenant', fn () => $this->as($tenant, $account)->post(route('admin.finance.payments.store', $invoice->id), [
            'amount' => 600, 'paid_at' => '2026-08-04', 'method' => 'cash',
        ]));
        $this->assertContains($tenantPay->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$voidPaid, $changes] = $this->operation('Void a part-paid invoice', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.void', $invoice->id)));
        $voidPaid->assertSessionHasErrors('invoice');
        $this->assertNoDataChanged($changes);

        [$rest, $changes] = $this->operation('Record the rest (cash)', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.payments.store', $invoice->id), [
            'amount' => 600, 'paid_at' => '2026-08-05', 'method' => 'cash',
        ]));
        $rest->assertRedirect();
        $this->assertSame(RentInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertChanges(['audit_events' => '+1', 'notification_logs' => '+4', 'notifications' => '+2', 'rent_invoices' => '~1', 'rent_payments' => '+1'], $changes);

        [$paidAgain, $changes] = $this->operation('Record a payment on a paid invoice', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.payments.store', $invoice->id), [
            'amount' => 1, 'paid_at' => '2026-08-06', 'method' => 'cash',
        ]));
        $paidAgain->assertSessionHasErrors('amount');
        $this->assertNoDataChanged($changes);

        $second = $this->invoice($account, $tenancy, $tenant, 1000);
        [$coVoid, $changes] = $this->operation('View-only co-owner voids an invoice', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.finance.void', $second->id)));
        $this->assertContains($coVoid->getStatusCode(), [302, 403]);
        $this->assertSame(RentInvoice::STATUS_ISSUED, $second->fresh()->status);
        $this->assertNoDataChanged($changes);

        [$void, $changes] = $this->operation('Void an unpaid invoice', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.void', $second->id)));
        $void->assertRedirect();
        $this->assertSame(RentInvoice::STATUS_VOID, $second->fresh()->status);
        $this->assertChanges(['audit_events' => '+1', 'notification_logs' => '+4', 'notifications' => '+2', 'rent_invoices' => '~1'], $changes);
    }

    public function test_rent_bank_details(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        $coOwner = $this->portalUser($account, $property, 'owner');
        $finance = app(RentFinanceService::class);
        $details = fn (string $name) => ['account_name' => $name, 'account_no' => '12345678', 'sort_code' => '12-34-56', 'bank_name' => 'Ops Bank'];

        [$save, $changes] = $this->operation('Save the bank details tenants pay into', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.finance.rent-pay.bank'), $details('Landlord Rent')));
        $save->assertRedirect(route('admin.finance.rent-pay'));
        $this->assertSame('Landlord Rent', $finance->rentPayBankDetails($account->id)?->account_name);
        $this->assertChanges(['bank_details' => '+1'], $changes);

        [$coSave, $changes] = $this->operation('View-only co-owner replaces the rent bank details', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.finance.rent-pay.bank'), $details('Co-owner Own Account')));
        $this->assertContains($coSave->getStatusCode(), [302, 403]);
        $this->assertSame('Landlord Rent', $finance->rentPayBankDetails($account->id)?->account_name, 'Tenants must still be told to pay the landlord.');
        $this->assertNoDataChanged($changes);

        [$tenantSave, $changes] = $this->operation('Tenant replaces the rent bank details', 'tenant', fn () => $this->as($tenant, $account)->post(route('admin.finance.rent-pay.bank'), $details('Tenant Account')));
        $this->assertContains($tenantSave->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$tenantBank, $changes] = $this->operation("Landlord saves a tenant's own bank details (for a refund) as primary", 'landlord', fn () => $this->as($owner, $account)->post(route('admin.bank_details.store'), [
            'user_id' => $tenant->id, 'account_name' => 'Tenant Refund', 'account_no' => '87654321', 'sort_code' => '65-43-21',
            'bank_name' => 'Tenant Bank', 'is_active' => 1, 'is_primary' => 1,
        ]));
        $this->assertContains($tenantBank->getStatusCode(), [200, 302]);
        $this->assertSame('Landlord Rent', $finance->rentPayBankDetails($account->id)?->account_name, "A tenant's own bank details must never become where rent is paid.");
        $this->assertChanges(['bank_details' => '+1'], $changes);

        [$coLandlordBank, $changes] = $this->operation("View-only co-owner changes the landlord's bank details", 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->post(route('admin.bank_details.store'), [
            'user_id' => $owner->id, 'account_name' => 'Redirected', 'account_no' => '00000000', 'sort_code' => '00-00-00',
            'bank_name' => 'Elsewhere', 'is_active' => 1, 'is_primary' => 1,
        ]));
        $this->assertContains($coLandlordBank->getStatusCode(), [302, 403]);
        $this->assertSame('Landlord Rent', $finance->rentPayBankDetails($account->id)?->account_name);
        $this->assertNoDataChanged($changes);

        $tenantRow = BankDetails::query()->where('user_id', $tenant->id)->latest('id')->firstOrFail();
        [$delete, $changes] = $this->operation("Delete the tenant's bank details", 'landlord', fn () => $this->as($owner, $account)->post(route('admin.bank_details.delete', $tenantRow->id)));
        $this->assertContains($delete->getStatusCode(), [200, 302]);
        $this->assertChanges(['bank_details' => '-1'], $changes);
    }

    public function test_tenant_card_payment_and_rent_webhook(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        $invoice = $this->invoice($account, $tenancy, $tenant, 1000);
        [, $otherAccount] = $this->freshLandlord();
        $otherTenant = $this->makeUser('Tenant');

        $this->mock(RentStripeCheckoutService::class, fn ($mock) => $mock->shouldReceive('createCheckoutUrl')->andReturn('https://checkout.stripe.test/rent'));
        [$pay, $changes] = $this->operation('Tenant starts a card payment', 'tenant', fn () => $this->as($tenant, $account)->post(route('tenant.rent.pay', $invoice->id)));
        $pay->assertRedirect('https://checkout.stripe.test/rent');
        $this->assertNoDataChanged($changes, 'Starting Checkout changes nothing until Stripe confirms the payment.');

        [$notMine, $changes] = $this->operation("Another tenant pays this tenant's invoice", 'tenant (other)', fn () => $this->as($otherTenant, $account)->post(route('tenant.rent.pay', $invoice->id)));
        $this->assertContains($notMine->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
        $this->app->forgetInstance(RentStripeCheckoutService::class);

        config(['services.stripe.rent.webhook_secret' => 'whsec_ops_rent']);
        $event = fn (string $id, string $session, array $meta = []) => json_encode([
            'id' => $id, 'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => $session, 'payment_status' => 'paid',
                'metadata' => $meta + [
                    'type' => 'rent_payment', 'rent_invoice_id' => (string) $invoice->id, 'tenant_user_id' => (string) $tenant->id,
                    'rent_amount' => '1000', 'fee_amount' => '0',
                ],
            ]],
        ], JSON_THROW_ON_ERROR);

        [$badSig, $changes] = $this->operation('Rent webhook with a bad signature', 'Stripe', fn () => $this->postStripe($event('evt_bad_'.uniqid(), 'cs_bad'), 'whsec_wrong'));
        $this->assertContains($badSig->getStatusCode(), [400, 401, 403]);
        $this->assertNoDataChanged($changes);

        $paid = $event('evt_ops_'.uniqid(), 'cs_ops_'.uniqid());
        [$webhook, $changes] = $this->operation('Rent webhook: Checkout paid', 'Stripe', fn () => $this->postStripe($paid, 'whsec_ops_rent'));
        $webhook->assertOk();
        $this->assertSame(RentInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertChanges(['audit_events' => '+1', 'notification_logs' => '+4', 'notifications' => '+2', 'rent_invoices' => '~1', 'rent_payments' => '+1'], $changes);

        [$replay, $changes] = $this->operation('Rent webhook: same event again', 'Stripe', fn () => $this->postStripe($paid, 'whsec_ops_rent'));
        $replay->assertOk();
        $this->assertSame(1, RentPayment::query()->where('rent_invoice_id', $invoice->id)->count());
        $this->assertNoDataChanged($changes);

        $other = $this->invoice($account, $tenancy, $tenant, 500);
        [$wrongTenant, $changes] = $this->operation("Rent webhook naming a tenant who doesn't own the invoice", 'Stripe', fn () => $this->postStripe(
            $event('evt_mismatch_'.uniqid(), 'cs_mismatch_'.uniqid(), ['rent_invoice_id' => (string) $other->id, 'tenant_user_id' => (string) $otherTenant->id, 'rent_amount' => '500']),
            'whsec_ops_rent'
        ));
        $this->assertContains($wrongTenant->getStatusCode(), [200, 400, 422]);
        $this->assertSame(RentInvoice::STATUS_ISSUED, $other->fresh()->status);
        $this->assertNoDataChanged($changes);
    }

    public function test_recurring_rent_invoices(): void
    {
        [$owner, $account, $property, $tenancy, $tenant] = $this->letWithTenant();
        app(RentFinanceService::class)->enableAutoInvoice($tenancy, $tenant->id, Carbon::parse('2026-08-01'));

        [$run, $changes] = $this->operation('Scheduled job: rent-invoices:generate-recurring', 'scheduler', function () {
            Carbon::setTestNow(Carbon::parse('2026-08-01 00:15:00'));

            return $this->artisan('rent-invoices:generate-recurring')->run();
        });
        $this->assertSame(1, RentInvoice::query()->where('tenancy_id', $tenancy->id)->count(), 'One invoice for the due period.');
        $this->assertChanges(['notification_logs' => '+2', 'notifications' => '+1', 'rent_invoices' => '+1'], $changes);

        [$again, $changes] = $this->operation('Scheduled job runs again the same day', 'scheduler', function () {
            Carbon::setTestNow(Carbon::parse('2026-08-01 00:16:00'));

            return $this->artisan('rent-invoices:generate-recurring')->run();
        });
        $this->assertSame(1, RentInvoice::query()->where('tenancy_id', $tenancy->id)->count(), 'Never billed twice for one period.');
        $this->assertNoDataChanged($changes);
    }

    private function postStripe(string $payload, string $secret)
    {
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return $this->call('POST', '/stripe/rent/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $payload);
    }
}
