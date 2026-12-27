# TravelSetu

See [MySQL hosting instructions](docs/mysql.md) for MariaDB, MySQL and Hostinger.

TravelSetu runs a travel agency from the first enquiry to the review after the trip. Many agencies share one installation, and each one sees only its own data.

Built with Laravel 13, Inertia 3, Vue 3, Tailwind 4 and MySQL.

## Try it in the browser

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/pilgrimsage/travelsetu?ref=feature%2Fmysql-support&quickstart=1)

This button starts TravelSetu, with the sample agency in it, on a computer at GitHub. The first start takes a few minutes. Then TravelSetu opens in a second tab, and the terminal shows its address and the sign-in.

- Only you can open that address. To show it to others, or to receive webhooks, set the port to Public under **Ports**. Everybody with the address can then sign in with the sample password, so enter no real keys there.
- It stops after 30 minutes without use and keeps what you typed. Start it again at [github.com/codespaces](https://github.com/codespaces). GitHub deletes it after 30 days without use.
- `php artisan migrate:fresh --drop-views --seed` brings back the untouched sample data. After a change to the Vue code, run `npm run build`.
- GitHub gives personal accounts some free hours every month and [charges for more](https://docs.github.com/en/billing/concepts/product-billing/github-codespaces).

## Start on your own computer

You need PHP 8.3 or newer, Composer 2, MySQL 8.4 or MariaDB 11.8 and Node.js 22.13 or newer. Run this on an isolated development server as a database administrator. Use separate restricted credentials in production.

```sql
CREATE DATABASE IF NOT EXISTS travelsetu;
CREATE DATABASE IF NOT EXISTS travelsetu_test;
CREATE USER IF NOT EXISTS 'travelsetu'@'localhost' IDENTIFIED BY 'travelsetu';
GRANT ALL ON travelsetu.* TO 'travelsetu'@'localhost';
GRANT ALL ON `travelsetu\_test%`.* TO 'travelsetu'@'localhost';
```

Then, in this folder:

```bash
composer setup          # packages, .env, key, tables, storage link, front end
php artisan db:seed     # the plans and one full sample agency
composer dev            # web server, queue worker, scheduler, log viewer, Vite
```

Open http://localhost:8000 and sign in as `maya@dasuholidays.example`, or as `admin@travelsetu.example` for the platform admin. Every sample account has the password `password`.

Outside services start in practice mode. Everything works on screen and nothing leaves your machine.

## Commands

| Command | What it does |
| --- | --- |
| `composer dev` | Starts everything for development |
| `php artisan test --parallel --exclude-group=slow` | The quick tests, less than a minute on 4 processes |
| `php artisan test --group=slow` | Opens every page of the sample agency |
| `vendor/bin/pint` | Formats the PHP code |
| `npm run lint`, `npm run format` | Checks and formats the Vue code |
| `php artisan tenancy:check` | Checks that every table of an agency is locked |
| `php artisan docs:database` | Writes `docs/database.md` from the database |
| `php artisan agencies:refresh` | Gives the agencies you already have what a new version added, such as a connection or an automation. Run it after every update |
| `php artisan platform:check` | Says what is missing before the site goes live |

## Read next

- [Developer guide](docs/developer-guide.md): how it is built, every module, connections, going live, and what is not built yet
- [Database tables](docs/database.md): every table and column
- [AGENTS.md](AGENTS.md): the short rules for changing this code, for people and for AI assistants
