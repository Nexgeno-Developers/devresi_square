<?php

namespace Tests\Feature\Operations;

use App\Models\GlJournal;
use App\Models\SysSaleInvoice;
use App\Services\SendSmsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 9: the double-entry accounting module, which only Super Admin may use.
 * Every write route is tried by the other roles; the main flows are run as Super Admin and, after each,
 * every journal they touch must still balance (debits = credits).
 * See docs/qa/ops-data-part9-accounting.md.
 *
 * Issuing an invoice emails a PDF made with the old laravel-pdf (mPDF) package. Within one PHP process that
 * leaves every later test unable to load the routes, so each test here runs in its own process.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class Part9AccountingTest extends TestCase
{
    use ContractorFixtures;
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part9';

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

    /** The four GL accounts posting needs, from the seeded chart of accounts. */
    private function configureLedger(): void
    {
        foreach (['default_ar_account_id' => '1100', 'default_revenue_account_id' => '4000', 'default_ap_account_id' => '2000', 'default_expense_account_id' => '5000'] as $type => $code) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => (string) DB::table('gl_accounts')->where('code', $code)->value('id'), 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    /** @return array<int, int> ids of journals whose debits and credits differ */
    private function unbalancedJournals(): array
    {
        return DB::table('gl_journal_lines')
            ->select('gl_journal_id')
            ->groupBy('gl_journal_id')
            ->havingRaw('round(sum(debit) - sum(credit), 2) <> 0')
            ->pluck('gl_journal_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function assertBooksBalance(array $before, string $after): void
    {
        $this->assertSame([], array_values(array_diff($this->unbalancedJournals(), $before)), $after.': a journal no longer balances.');
    }

    // ------------------------------------------------------------------ access

    public function test_every_accounting_write_is_refused_to_everyone_but_super_admin(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenant = $this->portalUser($account, $property, 'tenant');
        $contractor = $this->contractor('Ada');

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => str_starts_with((string) $route->getName(), 'backend.accounting.')
                && array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']))
            ->unique(fn (RouteDefinition $route) => $route->getName());
        $this->assertGreaterThan(40, $routes->count());

        foreach ([['landlord', $owner, $account], ['tenant', $tenant, $account], ['contractor', $contractor, null]] as [$role, $user, $as]) {
            $refused = 0;
            $statuses = [];
            [, $changes] = $this->operation('Every accounting write route ('.$routes->count().') as '.$role, $role, function () use ($routes, $user, $as, &$refused, &$statuses) {
                foreach ($routes as $route) {
                    $parameters = collect($route->parameterNames())->mapWithKeys(fn ($name) => [$name => 1])->all();
                    $method = collect($route->methods())->first(fn ($m) => in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true));
                    $as ? $this->as($user, $as) : $this->actingAs($user);
                    $response = $this->call($method, route($route->getName(), $parameters), ['amount' => 1, 'name' => 'x', 'date' => '2026-12-01']);
                    $statuses[$route->getName()] = $response->getStatusCode();
                    $refused += in_array($response->getStatusCode(), [403, 404], true) ? 1 : 0;
                    $this->app['auth']->forgetGuards();
                }
            });
            $this->assertSame($routes->count(), $refused, ucfirst($role).' reached: '.json_encode(array_filter($statuses, fn ($s) => ! in_array($s, [403, 404], true))));
            $this->assertNoDataChanged($changes, $role);
        }
    }

    // ------------------------------------------------------------------ sale invoices

    public function test_sale_invoice_life_cycle_keeps_the_books_balanced(): void
    {
        $admin = $this->makeUser('Super Admin');
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenant = $this->portalUser($account, $property, 'tenant');
        $bank = (int) DB::table('sys_bank_accounts')->value('id');
        $method = (int) DB::table('payment_methods')->value('id');
        $base = $this->unbalancedJournals();

        $invoicePayload = fn (array $extra = []) => $extra + [
            'charge_to_type' => 'Tenant', 'charge_to_id' => $tenant->id, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-15',
            'status' => 'issued', 'recurring' => '0',
            'items' => [['item_name' => 'Inventory check', 'quantity' => 1, 'rate' => 120]],
        ];

        DB::table('business_settings')->whereIn('type', ['default_ar_account_id', 'default_revenue_account_id'])->delete();
        [$unconfigured, $changes] = $this->operation('Super Admin issues an invoice before the ledger accounts are set', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.store'), $invoicePayload()));
        $unconfigured->assertSessionHas('error');
        $this->assertNoDataChanged($changes, 'If posting fails, the invoice must not be saved unposted.');
        $this->configureLedger();

        [$tax, $changes] = $this->operation('Super Admin adds a 20% VAT rate', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.masters.taxes.store'), ['name' => 'Ops VAT 20', 'rate' => 20]));
        $tax->assertRedirect();
        $this->assertChanges(['sys_taxes' => '+1'], $changes);

        [$issued, $changes] = $this->operation('Super Admin issues a £120 sale invoice to a tenant', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.store'), $invoicePayload()));
        $issued->assertRedirect();
        $invoice = SysSaleInvoice::query()->where('charge_to_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertTrue(GlJournal::issueFor('sale', $invoice->id)->exists(), 'An issued invoice is posted to the ledger.');
        $this->assertBooksBalance($base, 'Issue invoice');
        $this->assertChanges(['gl_account_balances' => '+2', 'gl_journal_lines' => '+2', 'gl_journals' => '+1', 'notification_logs' => '+2', 'notifications' => '+1', 'sys_sale_invoice_items' => '+1', 'sys_sale_invoices' => '+1'], $changes);

        [$draft, $changes] = $this->operation('Super Admin saves a draft invoice', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.store'), $invoicePayload(['status' => 'draft', 'items' => [['item_name' => 'Draft line', 'quantity' => 2, 'rate' => 10]]])));
        $draft->assertRedirect();
        $draftInvoice = SysSaleInvoice::query()->where('charge_to_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertFalse(GlJournal::issueFor('sale', $draftInvoice->id)->exists(), 'A draft is not posted.');
        $this->assertChanges(['sys_sale_invoice_items' => '+1', 'sys_sale_invoices' => '+1'], $changes);

        [$edit, $changes] = $this->operation('Super Admin raises the issued invoice to £150', 'super admin', fn () => $this->as($admin, $account)->put(route('backend.accounting.sale.invoices.update', $invoice->id), $invoicePayload([
            'invoice_no' => $invoice->invoice_no, 'user_id' => $tenant->id, 'items' => [['item_name' => 'Inventory check', 'quantity' => 1, 'rate' => 150]],
        ])));
        $edit->assertRedirect();
        $this->assertBooksBalance($base, 'Edit invoice');
        $this->assertChanges(['gl_account_balances' => '~2', 'gl_journal_lines' => '~2', 'sys_sale_invoice_items' => '+1 -1'], $changes);

        [$advance, $changes] = $this->operation('Super Admin records a £100 payment on account from the tenant', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.storeAdvance'), [
            'user_id' => $tenant->id, 'amount' => 100, 'receipt_date' => '2026-12-02', 'sys_bank_account_id' => $bank, 'payment_method_id' => $method,
        ]));
        $this->assertContains($advance->getStatusCode(), [200, 302]);
        $receiptId = (int) DB::table('sys_receipts')->where('user_id', $tenant->id)->latest('id')->value('id');
        $this->assertBooksBalance($base, 'Payment on account');
        $this->assertChanges(['gl_account_balances' => '+1 ~1', 'gl_journal_lines' => '+2', 'gl_journals' => '+1', 'sys_receipts' => '+1'], $changes);

        [$apply, $changes] = $this->operation('Super Admin applies the £100 to the invoice', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.applyCredit', $invoice->id), ['credits' => [['receipt_id' => $receiptId, 'amount' => 100]]]));
        $this->assertContains($apply->getStatusCode(), [200, 302]);
        $this->assertEqualsWithDelta(50, (float) $invoice->fresh()->balance_amount, 0.01);
        $this->assertBooksBalance($base, 'Apply credit');
        $this->assertChanges(['gl_account_balances' => '~2', 'gl_journal_lines' => '+2', 'gl_journals' => '+1', 'sys_payments' => '+1'], $changes);

        [$overApply, $changes] = $this->operation('Super Admin applies the same receipt again', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.applyCredit', $invoice->id), ['credits' => [['receipt_id' => $receiptId, 'amount' => 100]]]));
        $this->assertContains($overApply->getStatusCode(), [200, 302]);
        $this->assertEqualsWithDelta(50, (float) $invoice->fresh()->balance_amount, 0.01, 'A receipt cannot be spent twice.');
        $this->assertNoDataChanged($changes);

        $paymentId = (int) DB::table('sys_payments')->where('reference_type', 'sale_invoice')->where('reference_id', $invoice->id)->latest('id')->value('id');
        [$undo, $changes] = $this->operation('Super Admin undoes the applied credit', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.undoCredit', [$invoice->id, $paymentId])));
        $this->assertContains($undo->getStatusCode(), [200, 302]);
        $this->assertEqualsWithDelta(150, (float) $invoice->fresh()->balance_amount, 0.01);
        $this->assertBooksBalance($base, 'Undo credit');
        $this->assertChanges(['gl_account_balances' => '~2', 'gl_journal_lines' => '+2', 'gl_journals' => '+1'], $changes);

        [$deleteDraft, $changes] = $this->operation('Super Admin deletes the draft invoice', 'super admin', fn () => $this->as($admin, $account)->delete(route('backend.accounting.sale.invoices.destroy', $draftInvoice->id)));
        $deleteDraft->assertRedirect();
        $this->assertChanges(['sys_sale_invoice_items' => '-1', 'sys_sale_invoices' => '-1'], $changes);

        [$deleteIssued, $changes] = $this->operation('Super Admin deletes the issued invoice', 'super admin', fn () => $this->as($admin, $account)->delete(route('backend.accounting.sale.invoices.destroy', $invoice->id)));
        $deleteIssued->assertSessionHas('error');
        $this->assertNotNull($invoice->fresh());
        $this->assertNoDataChanged($changes, 'Deleting a posted invoice would leave its revenue in the ledger.');

        [$cancel, $changes] = $this->operation('Super Admin cancels the issued invoice', 'super admin', fn () => $this->as($admin, $account)->put(route('backend.accounting.sale.invoices.update', $invoice->id), $invoicePayload([
            'invoice_no' => $invoice->invoice_no, 'user_id' => $tenant->id, 'status' => 'cancelled', 'items' => [['item_name' => 'Inventory check', 'quantity' => 1, 'rate' => 150]],
        ])));
        $cancel->assertRedirect();
        $this->assertFalse(GlJournal::issueFor('sale', $invoice->id)->exists(), 'Cancelling takes the posting out of the ledger.');
        $this->assertBooksBalance($base, 'Cancel invoice');
        $this->assertChanges(['gl_account_balances' => '~2', 'gl_journal_lines' => '-2', 'gl_journals' => '-1', 'notification_logs' => '+2', 'notifications' => '+1', 'sys_sale_invoice_items' => '+1 -1'], $changes);

        [$deleteCancelled, $changes] = $this->operation('Super Admin deletes the cancelled invoice', 'super admin', fn () => $this->as($admin, $account)->delete(route('backend.accounting.sale.invoices.destroy', $invoice->id)));
        $deleteCancelled->assertRedirect(route('backend.accounting.sale.invoices.index'));
        $this->assertNull($invoice->fresh());
        $this->assertChanges(['sys_sale_invoice_items' => '-1', 'sys_sale_invoices' => '-1'], $changes);
    }

    // ------------------------------------------------------------------ manual journals

    public function test_manual_journals_respect_closed_periods_and_system_postings(): void
    {
        $admin = $this->makeUser('Super Admin');
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $tenant = $this->portalUser($account, $property, 'tenant');
        $accounts = DB::table('gl_accounts')->orderBy('id')->limit(2)->pluck('id')->all();
        $this->configureLedger();

        [$journal, $changes] = $this->operation('Super Admin opens a manual journal', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.gl_journals.store'), ['date' => '2026-11-30', 'memo' => 'Ops accrual']));
        $journal->assertRedirect();
        $manual = GlJournal::query()->where('memo', 'Ops accrual')->latest('id')->firstOrFail();
        $this->assertChanges(['gl_journals' => '+1'], $changes);

        $line = fn (int $journalId, int $glAccount, float $debit, float $credit) => $this->as($admin, $account)->post(route('backend.accounting.gl_journal_lines.store'), [
            'gl_journal_id' => $journalId, 'gl_account_id' => $glAccount, 'debit' => $debit, 'credit' => $credit,
        ]);

        [$debit, $changes] = $this->operation('Super Admin adds the debit line (£75)', 'super admin', fn () => $line($manual->id, $accounts[0], 75, 0));
        $debit->assertRedirect();
        $this->assertChanges(['gl_journal_lines' => '+1'], $changes);

        [$credit, $changes] = $this->operation('Super Admin adds the matching credit line', 'super admin', fn () => $line($manual->id, $accounts[1], 0, 75));
        $credit->assertRedirect();
        $this->assertNotContains($manual->id, $this->unbalancedJournals());
        $this->assertChanges(['gl_journal_lines' => '+1'], $changes);

        // November is closed.
        DB::table('gl_period_closes')->insert(['period' => '2026-11', 'is_closed' => 1, 'closed_by' => $admin->id, 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        [$closedJournal, $changes] = $this->operation('Super Admin opens a journal in the closed period', 'super admin', fn () => $this->as($admin, $account)->post(route('backend.accounting.gl_journals.store'), ['date' => '2026-11-15', 'memo' => 'Late']));
        $closedJournal->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$closedLine, $changes] = $this->operation('Super Admin adds a line to a journal in the closed period', 'super admin', fn () => $line($manual->id, $accounts[0], 10, 0));
        $closedLine->assertSessionHas('error');
        $this->assertNoDataChanged($changes, 'A closed period cannot change through its lines either.');

        $lineId = (int) DB::table('gl_journal_lines')->where('gl_journal_id', $manual->id)->value('id');
        [$closedEdit, $changes] = $this->operation('Super Admin edits a line in the closed period', 'super admin', fn () => $this->as($admin, $account)->put(route('backend.accounting.gl_journal_lines.update', $lineId), [
            'gl_journal_id' => $manual->id, 'gl_account_id' => $accounts[0], 'debit' => 500, 'credit' => 0,
        ]));
        $closedEdit->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$closedDelete, $changes] = $this->operation('Super Admin deletes a line in the closed period', 'super admin', fn () => $this->as($admin, $account)->delete(route('backend.accounting.gl_journal_lines.destroy', $lineId)));
        $closedDelete->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$closedJournalDelete, $changes] = $this->operation('Super Admin deletes a journal in the closed period', 'super admin', fn () => $this->as($admin, $account)->delete(route('backend.accounting.gl_journals.destroy', $manual->id)));
        $closedJournalDelete->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        // A journal the system posted for an invoice.
        $this->as($admin, $account)->post(route('backend.accounting.sale.invoices.store'), [
            'charge_to_type' => 'Tenant', 'charge_to_id' => $tenant->id, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-15',
            'status' => 'issued', 'recurring' => '0', 'items' => [['item_name' => 'Ops fee', 'quantity' => 1, 'rate' => 60]],
        ])->assertRedirect();
        $invoice = SysSaleInvoice::query()->where('charge_to_id', $tenant->id)->latest('id')->firstOrFail();
        $posted = GlJournal::issueFor('sale', $invoice->id)->firstOrFail();
        $postedLine = (int) DB::table('gl_journal_lines')->where('gl_journal_id', $posted->id)->value('id');

        [$systemLine, $changes] = $this->operation("Super Admin adds a line to an invoice's posted journal", 'super admin', fn () => $line($posted->id, $accounts[0], 40, 0));
        $systemLine->assertSessionHas('error');
        $this->assertNoDataChanged($changes, 'Posted journals follow their invoice; a manual line would put the ledger out of step with it.');

        [$systemEdit, $changes] = $this->operation("Super Admin edits a line of an invoice's posted journal", 'super admin', fn () => $this->as($admin, $account)->put(route('backend.accounting.gl_journal_lines.update', $postedLine), [
            'gl_journal_id' => $posted->id, 'gl_account_id' => $accounts[0], 'debit' => 1, 'credit' => 0,
        ]));
        $systemEdit->assertSessionHas('error');
        $this->assertNoDataChanged($changes);

        [$systemDelete, $changes] = $this->operation("Super Admin deletes an invoice's posted journal", 'super admin', fn () => $this->as($admin, $account)->delete(route('backend.accounting.gl_journals.destroy', $posted->id)));
        $systemDelete->assertSessionHas('error');
        $this->assertNoDataChanged($changes);
    }
}
