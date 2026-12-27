# Rules for changing this code

TravelSetu is one Laravel 13 app with Inertia 3, Vue 3 (plain JavaScript, `<script setup>`), Tailwind 4 and MySQL. The whole story is in [docs/developer-guide.md](docs/developer-guide.md).

## Agencies stay apart

- Every table of an agency has `$table->agency()` in its migration, a checked view registered in `MySqlTenancy::REQUIRED_VIEWS`, and a model that extends `TenantModel`. Run `php artisan tenancy:check` with the restricted runtime login after a migration.
- `users` has no lock in the database. Check a user id from a form with `Rule::exists('users', 'id')->where('agency_id', agency()->id)`.
- `TenantContext::system()` opens all agencies. Use it only for webhooks, public links, sign-up and the platform admin.

## Where code goes

- Business rules live in `app/Services`. Controllers check the input, call one service and answer with `Inertia::render()` or `$this->done('Saved.')`.
- Guard every route with `page:<page>,<level>`, and with `feature:<key>` when the plan decides.
- Throw `App\Exceptions\UserFacing` with a sentence a person can read when something can't be done.
- A message to a traveller always goes through `Outbox`. An AI call always goes through `AiRunner`. A download always goes through `App\Support\Download`.
- A campaign in an ad account is only changed through `App\Services\Ads\AdDesk`, never by calling Meta or Google from a controller.
- Defaults, plans, roles, connections and automations are in `config/travelsetu.php`, names of places in `config/places.php`. `php artisan agencies:refresh` brings new ones to the agencies that are there already.
- `ItineraryDocument.php` and `resources/js/lib/itinerary.js` build the same shape. Change both.

## Things that go wrong

- Times are stored in UTC. Use `agency()->now()` and `agency()->today()` for the local day.
- The `amount` of an invoice or a payment has the TCS in it. For what the agency earns, use `Invoice::price()` or take `tcs` off.
- Never update leads in bulk. Stage, score and temperature are worked out when a lead is saved.
- Load relations up front. Outside production a forgotten `with()` throws an error.
- Page props must not be named `agency`, `auth`, `counts` or `money`.
- Vue drops the space when a line break stands between two tags, so use a gap or margin class.
- A job may take 300 seconds at most, and `retry_after` in `config/queue.php` must stay longer.
- Sample data uses `.example` addresses and `+91 55500` numbers, so nothing can reach a real person.

## Before you finish

```bash
php artisan test --parallel --exclude-group=slow
php artisan test --group=slow        # after a change to pages or sample data
vendor/bin/pint
npm run lint && npm run format:check && npm run build
php artisan docs:database            # after a migration
```

Tests use MySQL (`travelsetu_test`) and never reach the internet. Build data with the helpers in `tests/Support/BuildsAgencies.php`. A new page with a parameter in its address goes into `openWith()` in `tests/Feature/DemoTest.php`.

Text for people is plain, short English. Comments say why, not what.
