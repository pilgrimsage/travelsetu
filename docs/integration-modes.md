# Integration modes

## Platform settings

Set these in the server's private .env file. Leave APP_ENV=production and APP_DEBUG=false on the server. Run `php artisan config:cache` after changes and restart long-running processes so they read the new config.

| Setting | testing | production | skip |
| --- | --- | --- | --- |
| TRAVELSETU_MAIL_MODE | Laravel log mailer, no SMTP | Configured MAIL_MAILER, set it to smtp with valid credentials | Array mailer discards outgoing platform mail |
| TRAVELSETU_BILLING_MODE | Local sandbox checkout can activate a plan without money | Razorpay subscription checkout with platform keys | No new checkout or renewal invoice. Existing trial and subscription expiry still apply. |

An omitted mode keeps the previous MAIL_MAILER, TRAVELSETU_VERIFY_EMAIL and TRAVELSETU_BILLING_DRIVER settings. Explicit modes take precedence. Production mail always requires verification. Testing logs may contain private links. Keep them private. Mode changes do not cancel outstanding external payment links or discard legitimate payment notifications.

For a closed test installation without SMTP or plan payments use

```dotenv
TRAVELSETU_MAIL_MODE=skip
TRAVELSETU_SKIP_EMAIL_VERIFICATION=true
TRAVELSETU_BILLING_MODE=skip
```

This lets all unverified users through the email check on that installation. Use only with restricted access and dummy accounts. The switch leaves verification timestamps untouched. Set it back to false before public access. It has no effect outside explicit testing or skip mail mode. No verification link appears on the signup page. Password resets and invitations need working mail. The readiness check still reports missing production services.

## Agency settings

Each agency controls its own services. Use Settings → Connections for email, WhatsApp, Messenger, Instagram and traveller Razorpay. Use the marketing settings for Meta Ads and Google Ads. Testing uses local simulations and can create real application records, including simulated payments. Use dummy data only. Production checks the provider credentials. Skip disconnects and removes saved connection keys after confirmation. Keep a secure copy before switching. Disconnecting does not stop external ad campaigns. Providers without a live API only support local tracking and skip. The built-in website form has an on/off control.

In Settings → AI and costs choose the mode for replies and summaries separately. Testing uses built-in answers and switching from a saved provider requires confirmation to remove its key. Skip stops that service and retains its key. Production requires a key. Voice has only a simulator. The WhatsApp cost toggle controls accounting. Change delivery under Connections.

A testing service does not change the mode of other services. Set every connected channel to testing or skip when practising. Existing jobs, external integrations and customer records may remain. Do not mix simulated payments with real invoices.

## Checks

Run `php artisan test --filter=ConnectionTest` on the isolated test database. Verify the mode badges with two agencies, sign up privately with mail skipped, and restore production settings before admitting customers. Run `php artisan platform:check` and `php artisan tenancy:check`. The mode settings do not alter tenant protection.
