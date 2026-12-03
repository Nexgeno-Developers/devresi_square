# Operations and data pass – Part 9: accounting

Run on 3 Dec 2026 on local `coming-soon`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part9AccountingTest.php` (3 tests, 27 recorded operations; the access check sends all 56 accounting write routes for each of three roles). Every data change below is pinned in the test.

The double-entry accounting module (`backend.accounting.*`) is locked to Super Admin, because the GL, journals and reports have no account scoping yet. Landlords use `admin.finance.*` for rent instead, which Part 4 covered. This part checks two things. First, the lock holds for every write route. Second, the module's main flows keep the books right: after every step, **every journal touched must still balance (debits = credits)**, and the invoice and the ledger must agree.

## Result

| | |
|---|---|
| Accounting write routes tried by landlord, tenant and contractor | 56 each, all refused (403/404), nothing written |
| Super Admin operations run | 24 |
| Wrote data, checked and pinned | 13 |
| Bugs fixed | 4 |

## Bugs

### 1. Deleting an issued sale invoice left its revenue in the ledger (high, fixed)

Deleting an issued invoice removed the invoice and its lines (`sys_sale_invoices` -1, `sys_sale_invoice_items` -1). Its ledger posting, the receivable and the revenue, stayed in `gl_journals` and the account balances. Reports went on showing income and a debt for an invoice that no longer existed.

**Fix.** An invoice that is posted (issued, part-paid or paid) can't be deleted: "Cancel it first, then delete it." Cancelling already takes the posting back out of the ledger, and a cancelled or draft invoice can still be deleted. (`SaleInvoiceController::destroy`)

### 2. A failed posting left an unposted invoice behind (high, fixed)

When the ledger posting failed (in the test, because the GL accounts weren't set up yet), the request ended in a 500 error, but the invoice and its lines were already saved (`sys_sale_invoices` +1, `sys_sale_invoice_items` +1). That left an "issued" invoice with no ledger entry. Since the user saw an error, they would likely try again and create a second invoice.

**Fix.** Saving the invoice and posting it now happen in one database transaction, for both create and edit. If posting fails, nothing is saved, and the user sees "The invoice was not saved: …" instead of a 500.

### 3. Closed periods and posted journals could be changed one line at a time (medium, fixed)

Creating a journal in a closed period was refused, but its **lines** had no check. Before the fix, "Super Admin adds a line to a journal in the closed period" wrote `gl_journal_lines` +1. Lines could also be edited or deleted. Lines of journals the system had posted for an invoice or payment could be changed too, which puts the ledger out of step with the invoice it came from.

**Fix.** Adding, editing or deleting a line, and editing or deleting a journal, are refused with a message when the journal is in a closed period or was posted by the system (`GlJournal::manualChangeBlock`). A manual journal also can't use a system source type such as `sale_invoice_issue`. Manual journals in open periods work as before, including the "unbalanced" warning while lines are being added.

### 4. Issuing an invoice outside an account gave a 500 after saving (low, fixed)

If Super Admin raised an invoice without first switching into an account, the invoice was saved and posted, then the "invoice issued" email failed with "requires an account context". Now the email is skipped and logged, and the request completes. (The test raises invoices from inside the landlord's account, as intended.)

**On staging and production:** none of these fixes needs a migration.

**Before using the module:** posting needs four settings, `default_ar_account_id`, `default_revenue_account_id`, `default_ap_account_id` and `default_expense_account_id`. They hold GL account IDs (the test uses codes 1100, 4000, 2000 and 5000). Until they're set, issuing an invoice is refused with that message.

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed.

### Access: every accounting write route

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Every accounting write route (56) as landlord | landlord | all refused | nothing |
| Every accounting write route (56) as tenant | tenant | all refused | nothing |
| Every accounting write route (56) as contractor | contractor | all refused | nothing |

### Sale invoice life cycle (books checked after every step)

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Super Admin issues an invoice before the ledger accounts are set | super admin | 302 | nothing |
| Super Admin adds a 20% VAT rate | super admin | 302 | `sys_taxes` +1 |
| Super Admin issues a £120 sale invoice to a tenant | super admin | 302 | `gl_account_balances` +2, `gl_journal_lines` +2, `gl_journals` +1, `notification_logs` +2, `notifications` +1, `sys_sale_invoice_items` +1, `sys_sale_invoices` +1 |
| Super Admin saves a draft invoice | super admin | 302 | `sys_sale_invoice_items` +1, `sys_sale_invoices` +1 |
| Super Admin raises the issued invoice to £150 | super admin | 302 | `gl_account_balances` ~2, `gl_journal_lines` ~2, `sys_sale_invoice_items` +1 -1 |
| Super Admin records a £100 payment on account from the tenant | super admin | 302 | `gl_account_balances` +1 ~1, `gl_journal_lines` +2, `gl_journals` +1, `sys_receipts` +1 |
| Super Admin applies the £100 to the invoice | super admin | 302 | `gl_account_balances` ~2, `gl_journal_lines` +2, `gl_journals` +1, `sys_payments` +1 |
| Super Admin applies the same receipt again | super admin | 302 | nothing |
| Super Admin undoes the applied credit | super admin | 302 | `gl_account_balances` ~2, `gl_journal_lines` +2, `gl_journals` +1 |
| Super Admin deletes the draft invoice | super admin | 302 | `sys_sale_invoice_items` -1, `sys_sale_invoices` -1 |
| Super Admin deletes the issued invoice | super admin | 302 | nothing |
| Super Admin cancels the issued invoice | super admin | 302 | `gl_account_balances` ~2, `gl_journal_lines` -2, `gl_journals` -1, `notification_logs` +2, `notifications` +1, `sys_sale_invoice_items` +1 -1 |
| Super Admin deletes the cancelled invoice | super admin | 302 | `sys_sale_invoice_items` -1, `sys_sale_invoices` -1 |

### Manual journals, closed periods and posted journals

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Super Admin opens a manual journal | super admin | 302 | `gl_journals` +1 |
| Super Admin adds the debit line (£75) | super admin | 302 | `gl_journal_lines` +1 |
| Super Admin adds the matching credit line | super admin | 302 | `gl_journal_lines` +1 |
| Super Admin opens a journal in the closed period | super admin | 302 | nothing |
| Super Admin adds a line to a journal in the closed period | super admin | 302 | nothing |
| Super Admin edits a line in the closed period | super admin | 302 | nothing |
| Super Admin deletes a line in the closed period | super admin | 302 | nothing |
| Super Admin deletes a journal in the closed period | super admin | 302 | nothing |
| Super Admin adds a line to an invoice's posted journal | super admin | 302 | nothing |
| Super Admin edits a line of an invoice's posted journal | super admin | 302 | nothing |
| Super Admin deletes an invoice's posted journal | super admin | 302 | nothing |

## Notes (not changed)

- **Test isolation for the invoice test.** Issuing an invoice emails a PDF made with the abandoned `niklasravnsborg/laravel-pdf` (mPDF) package. Within one PHP process, that stops every *later* test from loading the routes, so each Part 9 test runs in its own process. It doesn't affect the live site, where each process loads routes once. It's another reason to replace the package (go-live item S6).
- **Applying a receipt twice** is refused, so a receipt can't be spent twice.
- **Undoing an applied credit** posts a reversing journal rather than deleting the original, so the history stays in the ledger.
- **Cancelling an invoice** removes its issue journal. Receipts already taken stay on the customer's account as credit.
- **The module still has no account scoping** (as noted in the QA inventory). It must stay Super Admin-only until journals, accounts and reports are scoped per account.
