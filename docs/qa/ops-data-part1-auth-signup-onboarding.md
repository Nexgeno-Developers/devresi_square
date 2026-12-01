# Operations and data pass – Part 1: sign-up, sign-in, onboarding, account switching

Run on 27 Nov 2026 on local `resi/head`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part1AuthSignupOnboardingTest.php` (7 tests, 37 operations). Every data change below is pinned in the test, so it fails if an operation starts touching a different set of tables.

## Result

37 operations, all behaving correctly after two fixes. Every refused operation changed nothing.

| | |
|---|---|
| Operations run | 37 |
| Correct first time | 35 |
| Fixed | 2 (password reset) |
| Refused as expected, no data changed | 11 |

## Fixes

1. **A password reset left "remember me" sign-ins working.** Someone signed in on another device with "remember me" stayed signed in after the owner reset the password. The reset now issues a new remember token, which ends those sign-ins. (`PasswordResetController::reset`)
2. **Every reset attempt checked every stored link, expired or not.** Each check is a slow password-hash comparison, so a pile of old links made every attempt slower. Expired links are now cleared first and only live links are checked. Behaviour is otherwise unchanged: an expired link is still refused and removed. (`PasswordResetController::resetRecordForToken`)

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed.

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Book a demo form | guest | 302 | `form_submissions` +1 |
| Unknown form type | guest | 404 | nothing |
| Demo form, missing email | guest | 302 with error | nothing |
| Sign up as landlord | guest | 302 to code page | `registrations` +1 (pending, password hashed) |
| Sign up again with the same email | guest | 302 with error | nothing |
| Resend sign-up code | guest | 302 | `registrations` ~1 (new code) |
| Enter a wrong code | guest | 302 with error | nothing |
| Enter the right code (Stripe unavailable) | guest | 302 to dashboard | `users` +1, `model_has_roles` +1 (Landlord), `accounts` +1 (trialing), `account_users` +1, `account_subscriptions` +1, `registrations` ~1 (approved; code and password hash cleared) |
| Sign up as contractor | guest | 302 to code page | `registrations` +1 |
| Contractor enters the right code | guest | 302 to profile | `users` +1, `model_has_roles` +1 (Contractor), `contractor_profiles` +1, `contractor_review_events` +1, `registrations` ~1. No landlord workspace. |
| Sign in, wrong password | guest | 302 with error | nothing |
| Sign in | landlord | 302 to dashboard | nothing |
| Sign out | landlord | 302 to login | nothing |
| Sign in after the account turned sign-in off | landlord | 302 with error, signed out | nothing |
| Reset link for an unknown email | guest | 302, same message | nothing (does not reveal whether the email exists) |
| Ask for a reset link | guest | 302 | `password_reset_tokens` +1 |
| Reset with a wrong token | guest | 302 with error | only expired links of other users removed |
| Reset the password | guest | 302 to login | `users` ~1 (password and remember token), `password_reset_tokens` -1 |
| Reuse the same reset link | guest | 302 with error | nothing |
| Reset with a link older than the expiry | guest | 302 with error | `password_reset_tokens` -1 (the expired link) |
| Onboarding: save step | landlord | 200 | `accounts` ~1 (step) |
| Onboarding: add property by hand | landlord | 200 | `properties` +1, `owner_group` +1, `owner_group_users` +1, `accounts` ~1 |
| Onboarding: add owners | landlord | 200 | `owner_group_users` +1 (co-owner), `users` ~1 (lead owner's name and phone are the landlord's own), `accounts` ~1 |
| Onboarding: upload photo ID | landlord | 200 | `uploads` +1, `documents` +1 |
| Onboarding: upload an .exe | landlord | 422 | nothing |
| Onboarding: add tenancy and invite tenant | landlord | 200 | `tenancies` +1, `tenant_members` +1, tenant `users` +1 with `model_has_roles` +1 and `account_users` +1, `property_participants` +1, `properties` ~1 (let status), household chat `conversations` +1 with `conversation_participants` +2, move-in `events` +1 with `eventables` +2, invite email `notification_logs` +1, tenant in-app notice `notifications` +1, invite link `password_reset_tokens` +1 |
| Onboarding: finish | landlord | 200 | `accounts` ~1 |
| Onboarding: add property after finishing | landlord | 403 | nothing |
| Onboarding: dismiss | landlord | 200 | nothing (session only) |
| Onboarding: tenant tries to add a property | tenant | 403 | nothing |
| Super Admin switches into an account | Super Admin | 302 | `users` ~1 (chosen account remembered) |
| Landlord switches into another account | landlord | 403 | nothing |
| Leave impersonation without having started it | landlord | 403 | nothing |
| Run migrations from the browser | landlord | 403 | nothing |
| Change .env keys | landlord | 403 | nothing |
| Send an SMTP test email | landlord | 403 | nothing |
| Run migrations as a guest | guest | 403 | nothing |

## Notes (not changed)

- Sign-in records nothing: there is no last-login time or sign-in history. Add one if support needs to see when someone last signed in.
- The landlord welcome email and the co-owner email go straight to the mailer, not through `notification_logs`, so a failed send is not retried and doesn't show in delivery history. The tenant invite and the newer trial and failed-payment notices are logged.
- `users.can_login` and `users.status` are not checked at sign-in. Access is controlled per account by `account_users.can_login` and `status`, which is checked and works. Nothing in the app turns the user-level flags off today.
- The public demo form, sign-in, sign-up, code entry and password reset all have rate limits.
- Not covered here: phone (SMS) codes, because no SMS provider is chosen; and invite links from Stripe Checkout, which are covered in Part 7.
