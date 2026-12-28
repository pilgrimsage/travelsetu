# TravelSetu on Hostinger, MariaDB and MySQL

## Check the server before installing

In phpMyAdmin, run `SELECT VERSION(), @@version_comment;`. Choose the Laravel connection by the returned server name. Both use the PHP extension `pdo_mysql`.

| Server | Setting |
| --- | --- |
| MariaDB, including Hostinger Web and Cloud hosting | `DB_CONNECTION=mariadb` |
| Oracle MySQL | `DB_CONNECTION=mysql` |

Local test targets are MariaDB 11.8 and MySQL 8.4. For Hostinger, use the host and credentials shown in hPanel. The usual port is 3306. Verify both CLI and website PHP are 64-bit PHP 8.3 or newer. Run `php -v` and `php -m` in SSH.

**Check permissions first.** TravelSetu requires a dedicated database, an installer able to create stored functions, triggers and updatable views, and a separate runtime login with per-object privileges. Ask the provider whether your plan supports them. If any are unavailable, use a database server that supports them before loading agency data. Do not disable the isolation checks. See [Hostinger's database overview](https://www.hostinger.com/support/1583226-which-database-management-system-is-used-at-hostinger/) and [import limitations](https://www.hostinger.com/support/1864324-how-to-upload-and-set-up-your-database-at-hostinger/).

## Install over SSH

1. Extract the release outside the web root, for example in `$HOME/travelsetu`. The release ZIP contains production dependencies and built assets. If using a Git checkout instead, install dependencies with `composer install --no-dev --no-scripts --optimize-autoloader` and run `npm ci && npm run build`.
2. For a **fresh installation**, create an empty database. Copy `.env.mysql.example` to `.env`, select the driver above, and set the HTTPS URL, installer credentials, database name, SMTP and storage settings. Keep the site inaccessible during setup. Existing installations should keep their application key and data. Back up before updating.
3. Run the following in the directory containing artisan. Stop on any error. The migrations create engine-specific indexes and agency views. Use only the plan seeder in production.

```sh
chmod 600 .env
php artisan config:clear
grep -qx 'APP_KEY=' .env && php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --class=PlanSeeder --force
```

4. Have the database administrator create a runtime login with no inherited database-wide privileges. Replace `TS_DATABASE`, `TS_USER` and `TS_HOST` in a private copy of `database/runtime-grants.sql`. Apply those grants as administrator. Keep the installer account as the view definer. The runtime login must never have direct access to `ts_data_*`.
5. Replace the installer login in `.env` with the runtime credentials. Run these checks before exposing the site. The schema owner will deliberately fail the tenancy check.

```sh
php artisan config:clear
php artisan tenancy:check
php artisan storage:link
php artisan platform:admin
```

6. Point the domain only to `public/`. PHP needs write access to `storage` and `bootstrap/cache`. Configure the background commands below and run `php artisan platform:check`. Validate two isolated test agencies, file uploads and email delivery before go-live.

## Background work

Run the scheduler every minute and keep a queue worker running. Replace both absolute paths below with the hosting account's actual paths. Use the same PHP version as the web app.

```sh
cd /home/ACCOUNT/travelsetu && /usr/bin/php artisan schedule:run
cd /home/ACCOUNT/travelsetu && /usr/bin/php artisan queue:work --queue=messages,schedule,default --stop-when-empty --timeout=300 --tries=1
```

On cron-only hosts schedule the second command every minute with overlap prevention. Check the host's process time limits. Test registration, email delivery, a lead, an invoice and private uploads before admitting customers. Use two test agencies to verify isolation.

## Development

Use the installer account only on a dedicated development database. Test runs recreate the separate travelsetu_test database and views. Use `DB_CONNECTION=mariadb` or `DB_CONNECTION=mysql` when running PHPUnit.

TenantContext sets connection variables. Each tenant view enforces WITH CASCADED CHECK OPTION. Future migrations should update underlying tables, refresh affected views and update MySqlTenancy::REQUIRED_VIEWS and the grants file. Never expose database credentials or arbitrary SQL execution to agencies.
