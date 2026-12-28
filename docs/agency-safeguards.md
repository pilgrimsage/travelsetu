# Agency safeguards and release checks

## What the application enforces

- Tenant models return no rows without an agency. Login still needs to find users before the agency is selected. Explicit system work retains its existing access.
- Eloquent instance updates and deletes include the current agency ID, including for user records and partial selects. Models loaded under another agency with a known owner raise a logic error. A partial select without an agency ID can affect zero rows without an exception. Reload the record in the correct context before using it.
- The model checks do not cover raw SQL, bulk queries without scopes or arbitrary changes to session variables. Keep the tenant views, separate migration credentials and the runtime access check. Do not onboard real customers with a failing tenancy check.
- Production boot prohibits destructive commands covered by Laravel's DB facade. This does not stop manual SQL or destructive changes in migrations. Keep a tested backup before deploying.

## Before release

1. Use an isolated MySQL or MariaDB test database named travelsetu_test. Never run the test suite against the hosted database. Run `php artisan test --filter=IsolationTest`, then the full suite described in AGENTS.md.
2. In staging, provision two test agencies. Open a lead in one. Verify that the other agency cannot view it, change it or see it in search. Check that an agency job and a public link return to the previous context.
3. With the restricted runtime account, run `php artisan tenancy:check`. For the reported Hostinger issue, ask the provider for separate logins with object-level grants on the same database. The runtime login must use the application views and necessary shared tables without privileges on ts_data_* tables. If granular grants are unavailable, move the database to a host that supports them or complete a separately reviewed isolation redesign.
4. Confirm skipped checkout disables all plans, including the current trial. Check that disconnected and testing channels are excluded from live counts. Skip a dashboard step, reload, and restore it. Verify the choice stays private to the current user.
5. Build frontend assets using `npm ci` and `npm run build`. Deploy the matching public/build directory with the PHP release. Run `php artisan config:cache` and `php artisan platform:check`. These changes require no schema migration or new environment keys.

Skipping a dashboard step only changes personal preferences. It never grants a feature, marks a provider connected or changes a billing or verification setting.
