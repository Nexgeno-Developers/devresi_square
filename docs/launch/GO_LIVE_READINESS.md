# Go-live readiness check (2 Dec 2026)

Branch checked: `coming-soon` (de87d10). It contains everything on `resi/head`, `feature/messaging`, `Production-v1` and `main`.

**Verdict: the code is close to ready, but it isn't ready to launch today.** Tests pass. The items below must be done first. Most of them are configuration and content, not code.

## Update, 2 Dec 2026 (later the same day)

- **Launch is now a settings change only.** The home page follows `PRELAUNCH_MODE`. When it's on, the page is byte-for-byte what it was before this change. When it's off, the page shows Sign in, Start free trial, and footer Sign in/Register links, with no ribbon and no early-access dialog. (B1 fixed.)
- `resi/head` is merged in. `coming-soon` already had newer wording on every public page, so only the UI-lab login screen changed.
- `docs/qa-test-accounts.md` is no longer tracked and is now in `.gitignore`. It is still in the git history, so **the passwords in it still need changing** wherever those accounts exist. (B3 partly done.)
- SMS OTP credentials (Twilio, Fast2SMS, Nexmo), mail-from and the email views now read `config()`, so they survive `config:cache` (new file `config/sms.php`). (S1 partly done.)
- The pricing page wording now matches the real sign-up flow: a card is added at Stripe and nothing is charged during the trial. (S2 fixed.)
- `main` is fast-forwarded to `coming-soon`, so CI runs on what ships. (S7 fixed.)

## Update, 3 Dec 2026

- **Privacy Policy, Terms of Service and Cookie Policy are live** at `/privacy-policy`, `/terms` and `/cookie-policy`, using the client's final wording (RESISQUARE LTD, company number 14713050, 128 City Road, London EC1V 2NX, hello@resisquare.co.uk; set in `config/legal.php`). Every public footer shows the company line and Privacy Policy · Terms of Service · Cookie Policy · Cookie Settings. A cookie banner and Cookie Settings panel ask before any analytics, marketing or functional cookies; today the site sets only necessary cookies, and Calendly's in-page widget waits for functional consent. (B2 done.)
- Home page copy tidied: no fixed month in the demo, "updated this morning", "Across 4 countries", and "The problem" above the costs section. The pricing page preview lists Compliance and Calendar, and the Book a demo pop-up is only added to the page when it is opened.
- Both early-access forms (the pop-up and the pricing page) post to the same endpoint and save to the same list (`form_submissions`, type `early_access`).

## What passed

- Full test suite: **512 tests, 5,047 assertions, all green** (isolated DB `resisquare_qa_suite`, fresh migrate + seed).
- `composer audit`: no security advisories.
- Pre-launch switches work: `PRELAUNCH_MODE` closes login/register (Super Admin still signs in at `/admin/login`), and `PRICING_PUBLIC` switches `/pricing` between the early-access form and the plan cards.
- Plan checkout works without Stripe price IDs: it charges the plan's price from the database (`price_data`). If a Stripe price ID is set, the admin form checks that it matches the price shown in the app.
- Debug OTP route works only in local with debug on. `/migrate` and `/clear-cache` are Super Admin only.
- Scheduler, webhook event list, rollback plan and runbooks exist (`GA_GATE.md`, `OPS_RUNBOOK.md`, `PRODUCTION_MAIL_AND_STRIPE.md`).

## Blockers (must fix before go-live)

| # | Item | Why it matters | Fix |
|---|---|---|---|
| B1 | **Home page is hard-coded for pre-launch** | Turning off `PRELAUNCH_MODE` still shows the "Coming soon" ribbon and "Get early access" buttons. There is no Login link and no "Start free trial" button (`resources/views/frontend/landing.blade.php`). | Make the ribbon, header, hero, closing section and footer depend on `config('prelaunch.enabled')`, and bring back Login and Start free trial when it's off. |
| B2 | **No public Privacy Policy or Terms page** | UK GDPR requires a privacy notice. The sign-up page doesn't link to terms. `docs/launch/privacy/PRIVACY_NOTICE.md` is still a draft with "[LEGAL ENTITY NAME]" placeholders. | Get the final wording, add `/privacy` and `/terms` pages, and link them from the footer and the sign-up page. |
| B3 | **Test-account passwords were committed and pushed** | `docs/qa-test-accounts.md` went in with commit 074af32 and is on `origin/coming-soon`. | Remove the file from git, and change those passwords anywhere the accounts exist (staging/prod). |
| B4 | **Final plan prices** (waiting on client) | Seeded prices are placeholders: Landlord Basic £29/£290, Estate Agent Company £149/£1,490, add-ons £5–£20. | Enter the prices in Super Admin → SaaS → Plans. See "Adding the prices" below. |
| B5 | **Add-on Stripe price IDs** | Add-on checkout fails with "Stripe price ID is missing" when an add-on has no price ID. Plans fall back to the stored price; add-ons don't. | Create live Stripe prices for each add-on and enter the IDs, or deactivate the add-ons for launch. |
| B6 | **Production `.env` and Stripe** | Needs live keys, two separate Stripe accounts (operating and rent), webhooks, and real mail. | Set them, then run `php artisan launch:assert-money-config --env=production` and `php artisan launch:assert-ops --env=production`. Both must pass. |

## Should fix (risky but not blocking)

| # | Item | Detail |
|---|---|---|
| S1 | **`env()` called outside config files** (SMS, mail-from and email views fixed. `ENVIRONMENT`/`FILESYSTEM_DRIVER` in `app/helpers.php` deliberately left alone, because it decides asset paths on the live server. First check whether production runs `config:cache`.) | `app/helpers.php` (`ENVIRONMENT`, `FILESYSTEM_DRIVER`, `AWS_URL`) and `RegistrationController::smsOtpProviderIsReady()` (Twilio and others) read `env()` directly. After `php artisan config:cache`, which the deploy steps run, these return null. Asset and upload URLs can change, and SMS OTP silently counts as "not configured". Move them into `config/*.php`. Also check that staging works with the config cached. |
| S2 | **Wording conflict on pricing** | `pricing.blade.php` says "No card details required to start". The sign-up terms say the user adds a card at Stripe checkout after verifying. Pick one and fix the other. |
| S3 | **Ops data pass done** (all 9 parts; parts 8 and 9 on 3 Dec) | Reports in `docs/qa/ops-data-part1…9-*.md`. Real Stripe, SMS and email checks on staging are still item S4. |
| S4 | **Live checks on staging** | Still open from QA: real Stripe sign-up → trial → charge, failed payment, rent card payment, OTP email delivery (SPF/DKIM/DMARC), SMS provider choice. |
| S5 | **Production data clean-up** | The local dev DB has 19 inactive "Billing Limit" / "Money Guard" test plans from test runs. Check that production `plans` has only real plans. Seeded staging accounts 1, 2 and 374 are expired trials. |
| S6 | **Abandoned PDF package** | `niklasravnsborg/laravel-pdf` is abandoned (it still works). Plan to replace it after launch. |
| S7 | **Branch housekeeping** | `coming-soon` is 133 commits ahead of `main`, and CI runs only on `main`/`SaaS-*`. Merge to `main` (or deploy from a tagged release) so CI covers what ships. |

## Adding the prices and going live (once prices are final)

1. Super Admin → SaaS → Plans: set the monthly/annual price, trial days and limits for each plan. Deactivate any plan that isn't launching.
2. Optional, recommended: create matching live Stripe Prices and paste the `price_…` IDs (the form checks they match). Do the same for add-ons (B5).
3. Production `.env`: `PRICING_PUBLIC=true`, `PRELAUNCH_MODE=false`. Then run `php artisan config:cache`.
4. Run both `launch:*` assert commands, then follow the go-live smoke test in `GA_GATE.md`: sign up → OTP → first home → invite tenant → rent invoice → payment. Then watch logs and webhooks for 2 hours.
