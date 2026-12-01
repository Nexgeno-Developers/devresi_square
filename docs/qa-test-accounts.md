# QA test accounts (local, isolated dev environment only)

Accounts created during the responsive QA pass. Inboxes are disposable
Guerrilla Mail addresses; they expire after about an hour of no use, but the
app accounts stay in the local database.

| Role | Email | Password | Notes |
|---|---|---|---|
| Super Admin | admin@resisquare.test | Password123! | Supplied by the project owner |
| Landlord | cjnaeibv@guerrillamailblock.com | QaLandlord!2026 | Self sign-up via /register, Landlord Basic monthly, 7-day trial |
| Contractor (seeded) | contractor@resisquare.test | Password123! | From StagingSaasTestDataSeeder; dummy bank details saved during QA (sort code 00-00-00, account 00000000) |
| Tenant (seeded) | tenant@resisquare.test | Password123! | From StagingSaasTestDataSeeder |
| Legacy contractor (unclaimed) | feaimjfq@guerrillamailblock.com | none yet | User 7791; legacy profile with a 72-hour claim link, created for /contractor/claim/{user} |

## Reading test email

Sign-up codes, invites and password resets go out through the app's normal
SMTP setup. Send them to a disposable address, then read it with the Guerrilla
Mail API (no account needed):

- New address: `https://api.guerrillamail.com/ajax.php?f=get_email_address`
- List mail: `f=get_email_list&offset=0&sid_token=<sid>`
- Read one: `f=fetch_email&email_id=<id>&sid_token=<sid>`

A successful landlord sign-up ends with a redirect to Stripe checkout.

- Walkthrough landlord (account 623, owns compliance booking 4): walkthrough-landlord@resisquare.test / Password123! (password reset locally during QA on 13 Nov 2026)
- Walkthrough contractor (Ada Gas, user 1432, in compliance job chat 3359): walkthrough-gas@resisquare.test / Password123! (password reset locally on 16 Nov 2026 for messaging screenshots)
- Landlord with a tenancy chat (Lara Landlord, user 2, owner of account 1; tenancy chat with tenant@resisquare.test): landlord.owner@resisquare.test / Password123! (seeded)
