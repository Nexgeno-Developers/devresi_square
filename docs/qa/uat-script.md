# Resisquare UAT script – launch candidate

**Build:** `coming-soon` at 8c833a6 (3 Dec 2026) or later  
**Where:** staging, never production data. Do the final run on the production dress rehearsal (go-live item S4).  
**Replaces:** the 15 Oct scripts A–E in `docs/launch/ACCEPTANCE_SCRIPTS.md`. Those still apply; this script adds everything built since: pre-launch mode and the launch switch, chats, compliance bookings, co-owner access levels, trial expiry, contractor sign-up and review, extra work, disputes and payouts.  
**Defects:** log them in `docs/launch/UAT_PACK.md` (same severity scale, S0–S3).

---

## 1. Before you start

### 1.1 Staging set-up (developer, once)

| # | Check | Done |
|---|---|---|
| P1 | Staging runs the build above, `php artisan migrate` run, nothing pending. | |
| P2 | `config:cache` has been run, so staging behaves like production. | |
| P3 | Stripe **test mode** keys for both Stripe accounts (operating and rent) are set. Both webhooks point at staging (`/stripe/webhook`, `/stripe/rent/webhook`) and their signing secrets are set. | |
| P4 | Real outgoing mail works: send a test email from staging to an outside inbox. It must arrive, not land in spam. | |
| P5 | The scheduler runs every minute (`schedule:run` cron), so notifications, reminders and the queue are processed. | |
| P6 | At least one plan is active in Super Admin → SaaS → Plans, with a price and trial days. | |
| P7 | Two approved marketplace contractors exist near the test property's postcode: one general/plumbing, one gas engineer (or create them in section 9 first). | |
| P8 | The four accounting ledger settings are set **only if** the accounting module will be used (see the Part 9 report). | |
| P9 | The test-account passwords that were once committed to git have been changed (go-live item B3). | |

### 1.2 People and devices

Use real inboxes you can open (for example `you+landlord@…`, `you+tenant@…`). Use a new email for every sign-up.

| Role | Who | Device |
|---|---|---|
| Landlord (owner) | | Desktop |
| Co-owner, view-only | | Desktop |
| Co-owner, can edit | | Desktop |
| Tenant | | **Phone** (390px or a real phone) |
| Contractor (general) | | Phone |
| Gas engineer | | Desktop |
| Second landlord (for "someone else's data" checks) | | Desktop |
| Super Admin | | Desktop |

### 1.3 Stripe test cards

| Card | Use |
|---|---|
| `4242 4242 4242 4242` | Succeeds |
| `4000 0000 0000 9995` | Declined (insufficient funds) |
| `4000 0000 0000 0341` | Saves, but every later charge fails (renewal failure) |

Any future expiry date, any CVC, any postcode.

### 1.4 How to record

For each step, mark **Pass**, **Fail** (log a defect) or **Blocked**, and add a note. Take a screenshot of every failure. Every screen must also pass the general checks in section 15.

---

## 2. Pre-launch site (`PRELAUNCH_MODE=true`, `PRICING_PUBLIC=false`)

This is what the live site shows today. Nothing here may change at launch until the switch is flipped.

| # | Step | Expected | Result |
|---|---|---|---|
| 2.1 | Open the home page signed out. | "Coming soon" ribbon. **Get early access** and **Book a demo** buttons. No Sign in or Start free trial. | |
| 2.2 | Click **Get early access**, fill in the form, submit. | Thank-you message. The team inbox gets the branded early-access email. | |
| 2.3 | Click **Book a demo**, fill in the form, submit. | Thank-you message. The team inbox gets the demo-request email. | |
| 2.4 | Open `/pricing`. | The early-access page, not the plan cards. | |
| 2.5 | Open `/login` and `/register`. | "Coming soon". Nobody can sign in or sign up. | |
| 2.6 | Open `/register/contractor`. | Closed in the same way. | |
| 2.7 | Super Admin opens `/admin/login` and signs in. | Super Admin dashboard. | |

---

## 3. Launch switch (`PRELAUNCH_MODE=false`, `PRICING_PUBLIC=true`, then `php artisan config:cache`)

Do the rest of this script with the switch on.

| # | Step | Expected | Result |
|---|---|---|---|
| 3.1 | Open the home page signed out. | No ribbon, no early-access dialog. **Sign in** and **Start free trial** in the header; Sign in / Register links in the footer. | |
| 3.2 | Open `/pricing`. | Plan cards with the **final client prices**. The wording says a card is added at Stripe and nothing is charged during the trial. | |
| 3.3 | Footer and sign-up page. | Privacy and Terms links are present and open real pages (go-live item B2). | |
| 3.4 | Switch back to pre-launch and repeat 2.1. | The pre-launch page is exactly as before. Then switch on again. | |

---

## 4. Landlord sign-up and trial

| # | Step | Expected | Result |
|---|---|---|---|
| 4.1 | **Start free trial**. Choose the plan and monthly billing, fill in your details, submit. | OTP screen. A 6-digit code arrives by email within a minute. | |
| 4.2 | Enter a wrong code, then the right one. | Wrong code is refused with a clear message. Right code goes on to Stripe Checkout. | |
| 4.3 | Pay with `4000 0000 0000 9995`. | Stripe declines with a clear message and you can try another card. Note what the app shows if you leave Checkout at this point. | |
| 4.4 | Pay with `4242 4242 4242 4242`. | Back in the app, workspace open, trial shown. Nothing is charged today (check the Stripe dashboard). | |
| 4.5 | Check the inbox. | Welcome email, branded, links work. | |
| 4.6 | Open **Billing & Plan**. | Plan name, trial end date and price in £. No raw Stripe IDs. | |
| 4.7 | Click to manage billing. | The Stripe customer portal opens for this customer. Go back to the app. | |
| 4.8 | Sign out, then sign in again with the password. | Lands on the landlord dashboard. | |
| 4.9 | Use **Forgot password**. | Reset email arrives. The link works once and the new password signs in. | |

---

## 5. First home, properties, owners, documents

| # | Step | Expected | Result |
|---|---|---|---|
| 5.1 | Complete the first-home steps: address (use the postcode lookup), owners, lead tenant. | The property appears in the portfolio with its address as the title. | |
| 5.2 | Add a second property by hand, with a photo. | Saved and shown with the photo. | |
| 5.3 | Invite a co-owner with **view-only** access to property 1. | Invite email arrives. After setting a password, they see only property 1 and cannot edit it. | |
| 5.4 | Invite a second co-owner with **edit** access. | They can edit property 1. | |
| 5.5 | Upload a named document to property 1 and make it visible to the tenant. Upload a second one that is not visible. | Both listed for the landlord. Visibility is shown. | |
| 5.6 | Add a private note to the tenancy (after section 6). | Only the landlord team sees it. | |
| 5.7 | Archive property 2, then restore it. | Archived properties leave the active portfolio and come back. | |

---

## 6. Tenancy and tenant portal

| # | Step | Expected | Result |
|---|---|---|---|
| 6.1 | Create a tenancy on property 1: rent £1,000 monthly, due day, start date, deposit, lead tenant. | Tenancy page shows term, rent in £, and dates written out (for example 1 Jan 2027). | |
| 6.2 | Invite the tenant to the portal. | Invite email on the tenant's phone. | |
| 6.3 | Tenant sets a password on the phone. | Tenant home (not a staff dashboard), with bottom tabs on the phone. | |
| 6.4 | Tenant opens **My Tenancy**, confirms the details. | Landlord sees it as confirmed. | |
| 6.5 | Tenant asks for a correction (for example the rent day). | Landlord is told, approves or rejects it; the tenant sees the outcome. | |
| 6.6 | Tenant opens **Documents**. | Sees the visible document and can download it. Does not see the hidden one. | |
| 6.7 | Landlord resends the invite, then revokes and re-invites. | Resend sends a fresh email. After revoking, the tenant loses access to this tenancy; re-inviting restores it. | |
| 6.8 | Landlord records deposit protection: scheme, reference, dates; attach the prescribed information. | Saved; checklist updates. | |

---

## 7. Rent and money

Use the **rent** Stripe account for these payments.

| # | Step | Expected | Result |
|---|---|---|---|
| 7.1 | Landlord adds the bank details rent is paid into. | Shown to the tenant for bank transfer. A co-owner cannot set them. | |
| 7.2 | Landlord creates a rent invoice for the next period. | Invoice with a number and £ amount. Tenant gets the invoice email. | |
| 7.3 | Tenant opens **Rent** on the phone and pays by card with `4000 0000 0000 9995`. | Clear decline message. Invoice still unpaid. | |
| 7.4 | Tenant pays again with `4242…`. | Paid. The landlord sees it as paid **once** (one payment row, no double amount). The money is in the rent Stripe account. | |
| 7.5 | Second invoice: tenant chooses bank transfer; landlord records the payment by hand. | Invoice paid; part payments leave the right balance. | |
| 7.6 | Landlord voids a third invoice. | Tenant can no longer pay it. | |
| 7.7 | Recurring rent: set the tenancy to automatic invoices with the next period due today. Wait for the 00:15 run (or the developer runs `rent-invoices:generate-recurring`). | Exactly one invoice for the period, even if the job runs twice. | |
| 7.8 | Landlord's finance list and the tenant's rent list. | Both show the same paid and open amounts. | |

---

## 8. Repairs and the contractor marketplace

| # | Step | Expected | Result |
|---|---|---|---|
| 8.1 | Tenant reports a repair on the phone with a photo, in under 2 minutes. | Landlord and co-owners are told. Repair shows with the photo. | |
| 8.2 | **View-only co-owner** tries to send the repair to contractors or close it. | Refused. Nothing changes. | |
| 8.3 | Landlord sends the job to the two nearby contractors. | Each gets an email. Before award they see the town and outward postcode only, not the street, access notes or tenant contacts. | |
| 8.4 | Contractor asks a question including a phone number. | Landlord gets it with the number hidden. | |
| 8.5 | Both contractors quote. One declines instead, if you prefer. | Landlord sees the quotes with prices in £. | |
| 8.6 | Landlord accepts one quote. | The other offer closes. The winning contractor now sees the full address. A job chat opens for landlord, contractor and tenant. | |
| 8.7 | Contractor books the visit at the tenant's time. | Tenant is told; the visit appears on the tenant's calendar. | |
| 8.8 | Contractor proposes a different time instead. | Tenant gets a link to confirm; confirming works once. | |
| 8.9 | Everyone posts in the job chat. | Each message arrives in-app and by email. | |
| 8.10 | Contractor asks for £50 extra work. Landlord approves it. | Approved amount is added to the job total. | |
| 8.11 | Contractor marks the job complete with a photo. | Landlord and tenant are told. Landlord signs it off. | |
| 8.12 | After sign-off, contractor tries to book a new visit or mark it complete again. | Refused: "already confirmed". The job stays signed off. | |
| 8.13 | Contractor sends the invoice (bank details must be set in their profile). | Landlord sees the invoice. | |
| 8.14 | Landlord pays the contractor invoice by card (`4242…`). | Paid. Super Admin sees it under contractor payouts. | |
| 8.15 | Landlord rates the contractor. | Contractor is told. Rating twice is refused. | |
| 8.16 | Second repair: award it, then the contractor cancels; then raise a dispute on the first job. | Cancel returns the repair to "awaiting contractor". Dispute emails Resisquare; a second dispute is refused. | |
| 8.17 | Try to delete a repair that has a contractor job. | Refused; the landlord is told to close it instead. | |
| 8.18 | Third repair: hand it to the **Resisquare repair desk**. | Super Admin sees it on the repair desk and can take it, post progress and complete it; the landlord sees each step. | |

---

## 9. Contractor sign-up and Super Admin review

| # | Step | Expected | Result |
|---|---|---|---|
| 9.1 | New contractor signs up at `/register/contractor` and verifies the OTP. | Contractor area, profile to complete. No landlord workspace. | |
| 9.2 | Contractor fills in business details (trade, postcode, radius) and uploads photo ID and public liability insurance with cover and expiry. Sends for review. | "Pending review". Super Admin is emailed. | |
| 9.3 | Super Admin opens **Contractor checks**, rejects the photo ID with a reason, sends it back for changes. | Contractor is told what to fix. | |
| 9.4 | Contractor re-uploads and resends. Super Admin approves the whole application. | Contractor is told they are approved and can join the marketplace. | |
| 9.5 | Contractor joins the marketplace. | They can now be sent jobs (repeat 8.3 with them if time allows). | |
| 9.6 | Super Admin suspends the contractor. | Their open invitations are withdrawn; they can't quote. Reinstate brings them back. | |
| 9.7 | Super Admin removes a contractor. | They can't upload documents or change their business details any more. | |
| 9.8 | Super Admin sends old-module claim invitations (if any old contractors exist). | Claim link works once and expires after 72 hours. | |

---

## 10. Compliance

| # | Step | Expected | Result |
|---|---|---|---|
| 10.1 | Landlord adds Gas, EPC and EICR records with certificates and expiry dates; one expiring within 60 days. | Dashboard and compliance page show missing, expired or due soon correctly. | |
| 10.2 | Landlord shares the gas certificate with the tenant. | Tenant sees it under Documents. | |
| 10.3 | Landlord books a **gas safety check** through the marketplace and sends it to the gas engineer. | Engineer gets the invitation. | |
| 10.4 | Engineer quotes with a visit time. Landlord accepts. | Booked. Job chat opens. | |
| 10.5 | Landlord asks to move the visit; engineer accepts one of the offered times. | New time shown to both. | |
| 10.6 | Engineer completes the check and uploads the certificate with issue and expiry dates. | The certificate is filed on the property's gas record automatically. | |
| 10.7 | Landlord confirms; engineer invoices; landlord pays by card. | Invoice paid; Super Admin sees the payout due. | |
| 10.8 | Super Admin records the bank transfer to the engineer. | Engineer is told. Recording it twice is refused. | |

---

## 11. Messages, calendar and notifications

| # | Step | Expected | Result |
|---|---|---|---|
| 11.1 | Landlord writes in the tenancy chat; tenant replies on the phone. | Both see each other's message. Each gets an email (at most one every 15 minutes per chat). | |
| 11.2 | Tenant reports the chat to support. | Support inbox gets the report. | |
| 11.3 | Landlord books an inspection on the calendar and invites the tenant. | Tenant is told and sees it on their calendar; accepts it. Reminder arrives before the visit. | |
| 11.4 | Landlord moves, then cancels the visit. | Tenant is told each time. | |
| 11.5 | **View-only co-owner** opens the landlord's calendar or tries to move the visit. | Refused. | |
| 11.6 | Landlord turns off email for one notification type. | That event then arrives in-app only. | |
| 11.7 | Bell icon: mark one read, then all read. | Counts update; only your own notifications change. | |

---

## 12. Subscription life cycle

| # | Step | Expected | Result |
|---|---|---|---|
| 12.1 | Day before the trial ends (developer moves the date, or use a Stripe test clock). | Trial-ending email and in-app notice, once. | |
| 12.2 | In the customer portal set the card to `4000 0000 0000 0341`, then end the trial in Stripe (test clock or "end trial now"). | Payment fails. Account shows **past due** with a banner; the owner gets the payment-failed email. | |
| 12.3 | Update the card to `4242…` and retry the invoice in Stripe. | Account back to **active**. | |
| 12.4 | In the portal, cancel the subscription at the period end. | App shows that it will end; access continues until then. | |
| 12.5 | End it now in Stripe. | Account **cancelled**: business pages are blocked, Billing & Plan still opens and offers to buy again. A late "payment failed" from Stripe does not reopen it. | |
| 12.6 | Buy again from Billing & Plan. | Active again, no second trial. | |
| 12.7 | A local trial that ends without a card (if your sign-up path allows it). | Next morning (00:30 job) the account is suspended until the owner pays or Super Admin extends the trial. | |

---

## 13. Super Admin

| # | Step | Expected | Result |
|---|---|---|---|
| 13.1 | SaaS → Plans: enter the final prices (and Stripe price IDs if used). | Saved. A Stripe price ID whose amount doesn't match is refused. Existing subscribers keep their price. | |
| 13.2 | SaaS → Add-ons: set Stripe price IDs or deactivate add-ons (go-live item B5). | Owner can buy an active add-on; it shows on the subscription after Stripe confirms. | |
| 13.3 | Accounts: suspend a test account with a reason. | Owner is blocked and told to contact support. A Stripe renewal does not lift it. | |
| 13.4 | Reactivate it. | Back to its real billing state (trial, active or past due). | |
| 13.5 | Extend a trial by 14 days. | New end date shown to the owner; recorded in the audit log. | |
| 13.6 | Log in as an account owner, look around, leave. | Messages are hidden while logged in as them. Leaving returns to Super Admin. | |
| 13.7 | Cancel a paying test account. | Stripe subscription is cancelled first (check the Stripe dashboard); no refund. If Stripe fails, nothing changes. | |
| 13.8 | Contractor checks → Stuck and disputed jobs: resolve the dispute from 8.16. | Both sides are told. | |

---

## 14. "Someone else's data" checks

Do these with the second landlord, the tenant and the contractor, by pasting URLs from the first landlord's account.

| # | Step | Expected | Result |
|---|---|---|---|
| 14.1 | Second landlord opens landlord 1's property, tenancy, invoice, repair and document URLs. | Refused (branded 403 or 404). Nothing shown. | |
| 14.2 | Tenant opens another tenancy's or another tenant's invoice URL. | Refused. | |
| 14.3 | Contractor opens a job that isn't theirs, or the landlord dashboard. | Refused; "Back" goes to their jobs list. | |
| 14.4 | View-only co-owner tries to edit the tenancy, bill the tenant, set bank details, sign off a job. | All refused. | |
| 14.5 | A property manager invited to one property tries to open **Billing & Plan** or the Stripe portal. | Refused. | |
| 14.6 | Landlord tries Super Admin pages (`/admin/saas/plans`, `/admin/registrations/contractors`, `/admin/accounting/...`). | Refused. | |

---

## 15. General checks on every screen

- No error pages (500), Debugbar, "staging" or developer text.
- Titles are addresses and names, not ID numbers.
- Money in £ with two decimals; dates written out (1 Jan 2027).
- Tenant and contractor screens fit a 390px phone with no sideways scrolling; tenant has bottom tabs.
- Empty lists show a designed empty state, not a blank table.
- Every email: branded, correct names, links open the right page, readable on a phone.

---

## 16. Exit criteria and sign-off

- [ ] Sections 2–15 run on staging; section 4, 7, 8 and 12 repeated on the production dress rehearsal.
- [ ] Zero open S0 / S1 defects.
- [ ] Every S2 has an owner and a date.
- [ ] Stripe dashboards (operating and rent) agree with the app for every payment made.
- [ ] Emails were received in real inboxes, not spam.

| Section | Tester | Pass? | Date |
|---|---|---|---|
| 2 Pre-launch | | | |
| 3 Launch switch | | | |
| 4 Sign-up and trial | | | |
| 5 Properties | | | |
| 6 Tenancy and portal | | | |
| 7 Rent | | | |
| 8 Repairs and marketplace | | | |
| 9 Contractor review | | | |
| 10 Compliance | | | |
| 11 Messages and calendar | | | |
| 12 Subscription life cycle | | | |
| 13 Super Admin | | | |
| 14 Someone else's data | | | |

**UAT lead sign-off:** _________________ date ________  
**Client sign-off:** _________________ date ________
