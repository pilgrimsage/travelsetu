# TravelSetu on MySQL 8.4

This package installs a fresh TravelSetu database. It contains three plans and no customer data or passwords. It does not transfer records from PostgreSQL. Keep the default PostgreSQL settings for existing PostgreSQL installations.

## Check the host first

1. In phpMyAdmin, open the home page and check **Database server**. The tested engine is Oracle MySQL 8.4. MariaDB and MySQL 5.7 are unsupported. phpMyAdmin itself is an administration tool.
2. Choose 64-bit PHP 8.3 or newer for the website and scheduled tasks. PHP 8.4 was used for testing. Enable PDO MySQL, ctype, cURL, DOM, EXIF, fileinfo, GD, iconv, intl, mbstring, OpenSSL, SimpleXML, tokenizer, XML, XMLReader, XMLWriter and ZIP. Allow enough PHP memory for document exports.
3. Confirm the host allows InnoDB, views, triggers, stored functions, a separate runtime login with per-object grants, HTTPS, a custom document root and scheduled PHP commands. Some hosts require the provider to create the function or apply grants. If unavailable, keep real agency data off this installation until the host supplies these capabilities.

## SSH setup for a fresh installation

First check PHP on the server. Use the same 64-bit PHP binary for the web app, SSH and cron. In phpMyAdmin run `SELECT VERSION(), @@version_comment;` to identify the actual server. With the MySQL CLI available, you can also check from SSH.

```sh
php -v
php -m
mysql -h DB_HOST -u INSTALLER_LOGIN -p -e "SELECT VERSION(), @@version_comment;"
```

Upload the ZIP to your home directory. Replace the sample paths, host and account names. The following assumes a new directory and an empty database. Skip both SQL commands if you already imported the two files through phpMyAdmin. Use the installer login for the import and an administrator with GRANT OPTION for the grants.

```sh
mkdir -p "$HOME/travelsetu"
cd "$HOME/travelsetu"
unzip "$HOME/TravelSetu-MySQL.zip"
mysql -h DB_HOST -u INSTALLER_LOGIN -p DB_NAME < 01-travelsetu.sql
cp 02-runtime-grants.sql local-grants.sql
nano local-grants.sql
# Replace TS_DATABASE, TS_USER and TS_HOST before running the next command.
mysql -h DB_HOST -u GRANT_ADMIN -p DB_NAME < local-grants.sql
cd app
cp -n .env.mysql.example .env
chmod 600 .env
nano .env
```

Set the URL, database host, database name, restricted runtime login and SMTP details. If your hosting panel runs PHP as a different account, arrange read access to .env for that account only. Keep APP_KEY blank until the next step. Generate a key only on the first installation.

```sh
grep -qx 'APP_KEY=' .env && php artisan key:generate --force
php artisan config:clear
php artisan tenancy:check
php artisan storage:link
php artisan platform:admin
```

Stop if a command fails. Confirm the tenancy check succeeds before opening the site. Set the web root to `$HOME/travelsetu/app/public` in the hosting panel. Follow the background work section below. No Composer or Node.js installation is required for this ZIP.

## Install using File Manager and phpMyAdmin

1. Create an **empty, dedicated** database and two logins. The installer owns the schema and needs permission to create views, routines and triggers. Keep that login as their definer. Start the app login with no privileges. Avoid database-wide grants on the app login.
2. Select the empty database in phpMyAdmin. Use **Import** to load `01-travelsetu.sql` as the installer. It includes Laravel's migration history, table definitions, default plans, one function, 60 views and two triggers. If any statement fails, stop and resolve the error before using the database. MySQL schema changes can commit individually.
3. In a copy of `02-runtime-grants.sql`, replace `TS_DATABASE`, `TS_USER` and `TS_HOST` with the database name, app username and login host, including any hosting account prefixes. Have the database administrator run it. The host in the grant is the MySQL account host, often localhost. The app must not have access to any `ts_data_*` table.
4. Extract the ZIP outside the public web directory. The folder named `app` contains the Laravel project, vendor libraries and built assets. Point the domain to its **public** subdirectory. For Apache enable rewrite rules and retain `public/.htaccess`. Allow PHP to write to `storage` and `bootstrap/cache`. Keep the SQL, private uploads and configuration outside the document root.
5. Copy `app/.env.mysql.example` to `app/.env`. Enter your HTTPS URL, database host, port, database name and restricted login. Open `generate-key.html` locally on your own device, copy the generated APP_KEY line and keep a secure backup of the key. Generate it once per installation. Configure SMTP for account verification and password resets. Review private file storage, billing and company settings before going live.
6. With the app login, run `php artisan tenancy:check` from the project root. If there is no terminal, use a one-time scheduled command and read its output in a private log. In phpMyAdmin, signed in as the app login, `SELECT COUNT(*) FROM leads` should give zero without an agency, and `SELECT * FROM ts_data_leads LIMIT 0` must be denied.
7. Run `php artisan storage:link` once for public media. Register the first agency using the website. Creating a separate platform administrator requires an interactive `php artisan platform:admin` session. Ask the host for terminal access if necessary. No sample logins are installed.

## Background work

Run the scheduler every minute and keep a queue worker running. Replace both absolute paths below with the hosting account's actual paths. Use the same PHP version as the web app.

```sh
cd /home/ACCOUNT/travelsetu/app && /usr/bin/php artisan schedule:run
cd /home/ACCOUNT/travelsetu/app && /usr/bin/php artisan queue:work --queue=messages,schedule,default --stop-when-empty --timeout=300 --tries=1
```

On cron-only hosts schedule the second command every minute with overlap prevention. Check the host's process time limits. Test registration, email delivery, a lead, an invoice and private uploads before admitting customers. Use two test agencies to verify isolation.

## For developers

With a clean source checkout, use Composer and npm as described in README.md. For a fresh MySQL database, use the installer login for `php artisan migrate` and `php artisan db:seed --class=PlanSeeder` instead of importing the SQL. Apply runtime grants and switch to the restricted login before serving traffic. Clear cached config after changing credentials. Do not run migrations or demo seeders on an imported installation as part of setup.

MySQL uses updatable views with WITH CASCADED CHECK OPTION over ts_data_ tables. TenantContext sets session variables on connection and context changes. The application controls system access, so never expose a SQL console or the runtime credentials to agency users. Use a dedicated schema. Future tenant migrations must alter the underlying tables, rebuild affected views, update MySqlTenancy::REQUIRED_VIEWS and grant the runtime login access to new views. Keep PostgreSQL policies in place.

Run the suite with a disposable, separate database and a schema owner. The tests recreate tables and views. Use a local test environment with sandbox settings.

```sh
DB_CONNECTION=mysql DB_PORT=3306 DB_DATABASE=travelsetu_test php vendor/bin/phpunit
DB_CONNECTION=pgsql DB_PORT=5432 DB_DATABASE=travelsetu_test php vendor/bin/phpunit
```
