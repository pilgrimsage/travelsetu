# TravelSetu SaaS: developer guide

This is a copy of the guide in Claude, made on 24 December 2026. Change both when something changes.

## Start here

TravelSetu runs a travel agency from the first enquiry to the review after the trip. Many agencies share one installation, and each one sees only its own data. This code replaces the browser prototype: every screen now works on a real PostgreSQL database.

| Who uses it | Where | What they do there |
| --- | --- | --- |
| Agency team | 19 pages behind a sign-in, such as `/leads`, `/inbox` and `/payments` | Answer enquiries, quote, book, collect money, prepare trips |
| Travellers and visitors | Links without a sign-in: plan, payment, trip, review, enquiry, booking and card pages | Approve a plan, pay, upload papers, rate the trip, ask for a call |
| TravelSetu staff | `/platform` | Look after agencies, plans and subscription bills |

### What works today

| Part | State | What that means |
| --- | --- | --- |
| Agency pages, traveller pages, platform admin | Works | 498 automatic tests pass. Every page was clicked through at desktop and phone width |
| Automations and timed work | Works | Each of the 20 ready-made rules is tested switched on and switched off. Agencies can add rules of their own |
| Email, sending and receiving | Works | Tried with a real IMAP server and a small SMTP server, not yet with Gmail or another provider |
| TCS on trips abroad | Works | Off until an agency switches it on in Settings, Other. An accountant should confirm the numbers |
| Meta Ads and Google Ads | Needs an account | Campaigns, costs, leads, budgets and audiences work both ways. Every request was compared with the official descriptions of Meta and Google. No live ad account has been connected yet |
| WhatsApp, Messenger, Instagram | Needs an account | Written from Meta’s documentation. No live number or page has been connected yet |
| Razorpay, for trips and for plan bills | Needs an account | Written from Razorpay’s documentation. No live or test key has been used yet |
| AI replies, drafts and summaries | Needs an account | Ready for Claude and seven other vendors. No live key has been used yet |
| AI phone calls | Practice only | A voice company has to be chosen and its driver written |
| Other ad platforms, such as TikTok and LinkedIn | By hand | Campaigns are planned here and their costs typed in. Nothing is posted or read by itself |

Practice mode stands in for every outside service until real keys are entered. You can try the whole product without a single account.

The code holds about 30,000 lines of PHP, 29,700 lines of Vue and JavaScript, 331 routes and 71 tables. A new developer should read the next three sections in order. The rest can wait until you need it. The short rules for changing the code are in `AGENTS.md`.

## Set it up on your machine

You need about five minutes, most of it for downloading packages. These steps were followed in an empty folder.

To look around first without installing anything, press the [start button in the README](https://github.com/pilgrimsage/travelsetu#try-it-in-the-browser). It starts TravelSetu, with the sample agency in it, in a codespace: a computer at GitHub whose address only you can open.

**Install first**

- PHP 8.3 or newer with the `pdo_pgsql`, `gd`, `intl`, `exif`, `mbstring` and `zip` extensions, and Composer 2
- PostgreSQL 15 or newer (built and tested on 16)
- Node.js 22.13 or newer

**1. Make the database user and two databases.** Run this as a PostgreSQL administrator. The user must not be a superuser, because superusers skip the protection between agencies. `createdb` lets the tests run in parallel.

```sql
create role travelsetu login password 'travelsetu' createdb;
create database travelsetu owner travelsetu;
create database travelsetu_test owner travelsetu;
```

**2. Set up, fill and start the app.**

```bash
git clone https://github.com/pilgrimsage/travelsetu.git && cd travelsetu
composer setup          # packages, .env, key, tables, storage link, front end
php artisan db:seed     # the plans and one full sample agency
composer dev            # web server, queue worker, scheduler, log viewer, Vite
```

Open http://localhost:8000 and sign in. Every sample account has the password `password`.

| Email | Who it is |
| --- | --- |
| `maya@dasuholidays.example` | Owner of DASU Holidays, the full sample agency. It is on a trial, so every feature is open |
| `arjun@dasuholidays.example` | Team leader in the same agency |
| `sara@dasuholidays.example` | Sales agent in the same agency |
| `tenzin@himalayatrails.example` | Owner of a small agency trying Starter |
| `anita@coastlinejourneys.example` | Owner of a small agency paying for Starter |
| `vikas@royaldeserttours.example` | Owner of a small agency paying for Scale |
| `lekha@backwaterholidays.example` | Owner of an agency that is paused because its plan ended |
| `admin@travelsetu.example` | Platform admin, for `/platform` |

### Practice mode

The sample agency is connected to practice services. Everything works on screen and nothing leaves your machine.

- **Messages:** press **Try a message** in the inbox to write as a new traveller. In an open chat, the menu has **Answer as** and **Mark ours as read**. These buttons come from `TRAVELSETU_SANDBOX_TOOLS`, which is always off in production.
- **Ads:** a campaign that you start is “looked at” for ten minutes. After that it shows views, clicks and costs as if it ran. **Send a practice lead** on its page plays someone who answers the ad.
- **Payments:** a payment link opens a practice bank page where you choose whether the payment works.
- **AI:** a small built-in writer answers instead of a language model.
- **System emails,** such as invitations and password resets, are written to `storage/logs`. A new sign-up has to confirm its address, so look there for the link or set `TRAVELSETU_VERIFY_EMAIL=false`.

To start again with fresh sample data, run `php artisan migrate:fresh --seed`. It deletes everything in the database.

## How it is built

TravelSetu is one Laravel 13 application with Vue 3 pages and one PostgreSQL database. There is no separate API: [Inertia](https://inertiajs.com) hands data from a controller straight to a Vue page.

![Pages, webhooks and background jobs all use the same services](images/architecture.png)

*How the parts fit together*

To change what the product does, start in the services. Controllers only check input and choose a page.

### The path of a request

1. `SetTenant` finds the agency of the signed-in person and tells PostgreSQL about it.
2. `working` sends an agency whose plan has ended to the billing page. `page:leads,maker` checks the person’s rights and `feature:payments.gateway` checks the plan.
3. The controller validates the input and calls a service.
4. The service does the work. When something can’t be done, it throws `UserFacing` with a sentence the person can read.
5. The controller answers with `Inertia::render('leads/Show', …)` for a page, or with `$this->done('Saved.')`, which goes back with a short message.

### Where things are

| Folder | What it holds |
| --- | --- |
| `app/Http/Controllers` | `App` for the agency pages, `Settings`, `Account`, `Public` for traveller pages, `Platform` and `Webhooks` |
| `app/Services` | The business rules, one folder per area |
| `app/Models` | One class per table. Tables of an agency extend `TenantModel` |
| `app/Jobs`, `app/Ai/Agents` | Eleven background jobs, and the instructions AI works with |
| `app/Enums`, `app/Support` | Fixed lists, and helpers for money, phone numbers, dates, downloads and tenancy |
| `config/travelsetu.php` | Every product default: plans, roles, automations, booking hours, payment terms, connections |
| `config/places.php` | Names of places in India and abroad. They decide which papers each traveller needs and whether TCS is collected |
| `resources/js/pages` | One Vue file per page, in folders named after the area |
| `resources/js/components`, `layouts`, `lib` | Shared parts, the four page frames, and plain JavaScript helpers |
| `resources/css/app.css` | Colours, type and the classes for buttons, cards and forms |
| `resources/views` | Only PDFs and emails. Everything else is Vue |
| `routes/app.php`, `web.php`, `platform.php`, `webhooks.php` | Agency pages, public pages, the platform admin, and calls from other companies |
| `.devcontainer` | What a codespace at GitHub installs and starts |

### Habits to keep

- **Use `agency()`** for the current agency. `agency()->setting('booking.opens_at')` reads a setting and falls back to the default. `agency()->allows('ai.auto')` asks the plan.
- **Times are stored in UTC** and shown in the agency’s time zone. Models convert on their own. Use `agency()->now()` and `agency()->today()` when a rule depends on the local day.
- **Money** is `decimal(14,2)`. Round with `Money::round()`. Razorpay works in paise, and only its driver knows that.
- **Load relations up front.** Outside production, a forgotten `with()` or a missing column throws an error.
- **Never update leads in bulk.** Stage, score and temperature are worked out when a lead is saved.
- **Page data must not be named** `agency`, `auth`, `counts` or `money`. Those names are shared with every page.
- **Vue pages are plain JavaScript** with `<script setup>`. Give elements a gap or margin class: Vue drops a space when a line break stands between two tags.

## Keeping agencies apart

All agencies share one database. Every row that belongs to an agency carries its `agency_id`, and PostgreSQL itself refuses to show or change a row of another agency.

| Lock | How it works | What it stops |
| --- | --- | --- |
| Models | `TenantModel` adds the agency to every query and every new row | Normal code reaching another agency’s data |
| Database | Forced row-level security on all 60 tenant tables | Raw SQL, a forgotten filter, a mistake in a model |
| Links | Records in an address are looked up after the agency is known | Guessed ids. The record of another agency is “not found” |

`TenantContext` holds the current agency and passes it to PostgreSQL in two session settings, `app.agency_id` and `app.bypass_rls`. With neither set, every tenant table looks empty. Forgetting to set the agency shows nothing instead of someone else’s data.

### Where the agency comes from

| Kind of work | How its agency is found |
| --- | --- |
| A signed-in request | `SetTenant` reads it from the person’s account |
| A traveller’s link | `PublicLink` looks up the token once, then works for that agency only |
| A webhook | From the key in the address, or from the phone number or page the event is for |
| A queued job | `agency_id` travels with the job and is set before its models are loaded |
| Timed work | One job per agency |
| Your own script | `app(TenantContext::class)->run($agency, fn () => …)` |

`system(fn () => …)` opens every agency for one callback. It is meant for webhooks, public links, sign-up and the platform admin. Look twice at a pull request that adds one.

### Add a table that belongs to an agency

```php
Schema::create('vouchers', function (Blueprint $table) {
    $table->id();
    $table->agency();                        // agency_id with its foreign key
    $table->string('code', 40);
    $table->timestamps();
    $table->unique(['agency_id', 'code']);   // unique within one agency
});

Rls::protect('vouchers');                    // the lock in the database
```

Give it a model that extends `TenantModel`, then run `php artisan tenancy:check`. The command fails when a table with an `agency_id` has no lock. The test suite runs it too.

### Three things that surprise people

- **`users` has no database lock,** because people sign in before their agency is known. When a form sends a user id, check the agency yourself: `Rule::exists('users', 'id')->where('agency_id', agency()->id)`. Other tables need no extra check.
- **PgBouncer must run in session mode.** The two settings live on the database connection, and transaction mode hands connections around between requests.
- **A plain `pg_dump` with the app’s user stops with an error,** because the lock also holds for backups. The working command is under Going live.

## Data model

Two tables carry the business: `leads` for everything before the booking and `trips` for everything after it. The other tables hang on one of them.

![A lead becomes a trip, and the trip collects the rest](images/data-model.png)

*The main tables. An arrow points from one record to many*

The full list has 71 tables, six of them Laravel’s own. Every column, with its type and meaning, is in `docs/database.md` in the code. `php artisan docs:database` writes that file again after a migration.

| Area | Tables | Good to know |
| --- | --- | --- |
| Platform | `plans` `agencies` `roles` `users` `invitations` `subscriptions` `subscription_invoices` | `agencies.settings` holds only what differs from the defaults in `config/travelsetu.php` |
| Ads | `campaigns` `campaign_stats` `platform_campaigns` `ad_audiences` | A campaign has one row in `platform_campaigns` for each ad account it runs in. `leads.ad_trace` says which ad brought a lead |
| Enquiries | `leads` `lead_events` `lead_plans` `lead_transfers` `follow_ups` `tasks` `notes` `appointments` `calls` `calendar_events` | A locked `lead_events` row is proof. A database trigger refuses to change it |
| Messages | `conversations` `messages` `message_templates` | The message id of the other service is unique, so an event that arrives twice is stored once |
| Itineraries | `price_items` `itinerary_templates` `itineraries` `itinerary_versions` | AI quotes only approved `price_items` |
| Trips | `trips` `trip_items` `travellers` `traveller_documents` `trip_files` `deliveries` | Passport and ID numbers are encrypted. The last four characters are kept apart to show them |
| Money | `invoices` `payment_links` `payment_agreements` `payments` `ledger_entries` `profit_lines` `papers` `terms_versions` `bank_accounts` | `amount` is always all the money that changes hands. `tcs` says how much of it is income tax for the government. `papers.snapshot` freezes the figures, so a reprint is always the same paper |
| After the trip | `customers` `reviews` `referrals` `aftersales_rules` `outreach` | `outreach.dedupe_key` stops the same message from going out twice |
| Team | `team_channels` `team_channel_members` `team_messages` `notification_reads` `activity_logs` `saved_reports` | Notifications are worked out from the data. Only “read” is stored |
| Connections and automation | `integrations` `webhook_events` `ai_services` `ai_usages` `automations` `automation_runs` | Keys of outside services are encrypted with `APP_KEY`. A rule that an agency made has `is_own`, and its `config` holds “if” and “then” |
| The agency itself | `business_documents` `share_events` `number_sequences` | `Sequence` takes the next number in one statement, so two people never get the same one |

Links for travellers never work with a bare id. They carry a long random token, such as `trips.portal_token` or `invoices.token`. Links to single papers and files carry a signature instead, which runs out after 60 days, or after a week for files from a chat.

## Roles and rights

A role gives one of four levels on each of the 19 pages of the app. The server checks the level on every route, and the screens only hide what a person can’t use.

| Level | Number | What it allows |
| --- | --- | --- |
| No access | 0 | The page is not in the menu and its address answers 403 |
| Viewer | 1 | Look, search and filter |
| Maker | 2 | Also add, change and send |
| Checker | 3 | Also approve, delete, and download whole lists |

A new agency starts with six roles. The owner has every right, always. These are the defaults of the other five, from `config/travelsetu.php`:

| Page | Manager | Team Leader | Sales Agent | Marketing | Accounts |
| --- | --- | --- | --- | --- | --- |
| Marketing | Maker | Viewer | None | Checker | None |
| Leads | Checker | Maker | Maker | Viewer | None |
| All Inbox | Maker | Maker | Maker | Viewer | None |
| Pipeline | Checker | Maker | Maker | None | None |
| Calendar | Maker | Maker | Maker | Viewer | Viewer |
| Itineraries | Maker | Maker | Maker | None | None |
| Bookings | Checker | Maker | Maker | None | Viewer |
| Documents | Maker | Maker | Maker | None | Viewer |
| Payments | Maker | Viewer | Viewer | None | Checker |
| Customers | Maker | Maker | Maker | Viewer | Viewer |
| After-sales | Maker | Viewer | Viewer | Maker | None |
| Feedback | Maker | Viewer | Viewer | Maker | None |
| Sales Funnel | Viewer | Viewer | None | Viewer | None |
| AI Call Assist | Maker | Maker | Maker | None | None |
| AI & Spend | Viewer | None | None | Viewer | Viewer |
| Reports | Viewer | Viewer | None | Viewer | Viewer |
| Team Space | Maker | Maker | Maker | Maker | Maker |
| Dashboard | Viewer | Viewer | Viewer | Viewer | Viewer |
| Settings | Viewer | None | None | None | None |

The owner can change these roles, add new ones, or give one person rights of their own. Own rights are in `users.rights` and win over the role.

### How to guard a new route

```php
Route::post('bookings/{trip}/cancel', ...)->middleware('page:bookings,checker');  // one page, one level
Route::get('lookup/trips', ...)->middleware('page:bookings|documents|payments');  // one of these pages is enough
Route::post('documents/ask', ...)->middleware(['page:documents,maker', 'feature:documents']);  // the plan must hold it too
```

Inside a controller, use `Gate::authorize('page', ['leads', 3])`. In a Vue page, use `can('leads', MAKE)` and `allows('payments.gateway')` from `lib/access.js`.

### Rules that are easy to miss

- Rights are per page, not per record. Someone who can open Leads sees every lead of the agency.
- Costs and margins are hidden more strictly than the page they stand on. Supplier costs need maker rights on Bookings, and profit needs checker rights on Payments.
- Nobody can give more rights than they have. Only an owner can add or change an owner, and the last active owner can’t be removed.
- Only the owner can buy or cancel a plan, or download all data of the agency.
- One person belongs to one agency. The same email address can’t sign in to two.
- Platform admins belong to no agency. They see agencies, plans and bills, never travellers.

## Plans and subscription money

An agency pays TravelSetu one bill for each month or year. A paid bill keeps the agency open until that period ends. All the rules are in `App\Services\Billing\BillingDesk`.

![A closed agency keeps its data and opens again with one payment](images/agency-states.png)

*The values of agencies.status and what moves an agency from one to the next*

### The three plans

|  | Starter | Growth | Scale |
| --- | --- | --- | --- |
| Price for a month | ₹1,999 | ₹4,999 | ₹9,999 |
| Price for a year | ₹19,990 | ₹49,990 | ₹99,990 |
| Team members | 2 | 5 | No limit |
| Itinerary templates of your own | 3 | 25 | No limit |
| AI replies a month | 1,000 | 10,000 | No limit |
| Chat channels | WhatsApp and email | Also Instagram and Facebook | Same as Growth |
| AI in the inbox | Drafts that a person approves | Answers on its own | Same as Growth |
| Ads | Campaigns and links | Also Meta and Google ad accounts, leads from ads, and rules that pause an ad | Also rules that raise or lower a budget |
| Trips | Booking page and appointments | Also suppliers, traveller papers, online payments, GST invoices, after-sales, AI calls | Also custom reports, profit, and papers without the TravelSetu name |

`PlanSeeder` writes these plans once. After that the `plans` table counts, and platform admins change it at `/platform/plans`. Plans are hidden, never deleted, because old bills point to them.

### Features and limits in the code

- `agency()->allows('documents')` answers whether the plan holds a feature. The route guard is `feature:documents`.
- `agency()->limit('team_members')` gives the number, or `null` for no limit.
- During the trial every feature is open. The one limit is 10 team members, so nobody uses a free account to mail strangers.
- For a new feature, add its key to `features` in `config/travelsetu.php`, guard the route, and tick it for the plans on the admin page.

### Money rules

1. Free days are never lost. The first paid period starts when the trial ends, also when the agency pays on day two.
2. The next bill is made 5 days before the period ends. An agency that pays late keeps its old dates.
3. Another plan, or a switch between monthly and yearly, starts at once. The value of the paid days that are left comes off the new bill and is kept in `subscription_invoices.credit`.
4. When that value is higher than the new price, the change has to wait. The page then names the first possible date.
5. An agency that pays after it was closed gets a full period from the day of payment.
6. An admin can move an agency to another plan. The new price counts from the next bill.
7. An agency that TravelSetu itself has paused can’t pay to get back in. `agencies.suspended_by` is then `platform`, and only an admin can open it.

The owner gets an email three days before the free trial ends, when a bill stays open, and when the agency is closed. There are no refunds and no coupons. `TRAVELSETU_TAX_PERCENT` is 0 until you set it, so ask your accountant for the rate on your own bills.

### How a bill is paid

With `TRAVELSETU_BILLING_DRIVER=razorpay`, `checkout()` makes a Razorpay payment link in the account of TravelSetu. Razorpay then calls `/webhooks/billing/razorpay`, and `markPaid()` opens the plan. A second call for the same bill does nothing. With the `sandbox` driver a practice page pays the bill, which is how development and the tests work.

## Modules

Every module is one page in the side menu, one folder in `app/Services` and one folder in `resources/js/pages`. They are described here in the order a trip goes through them.

![Four stages take a lead from the first message to the next trip](images/lead-stages.png)

*The four stages of LeadJourney, the teams that work in them, and what moves a lead on*

### Marketing

Marketing makes ads, runs them on Meta and Google, and shows what each campaign cost and brought. It is at `/marketing`, and the code is in `Services/Marketing`.

- A campaign is made in six short steps for any of 11 platforms. It can start from an idea, and AI can write the text.
- For Facebook, Instagram and Google, **Start the campaign** makes the ad in the agency’s own ad account. Pausing it, switching it on again and changing the budget work the same way. The other platforms are looked after by hand.
- Only a person with checker rights can start an ad or change its budget, because that costs money.
- Someone who taps the ad gets a short form inside the ad, a chat in WhatsApp or Messenger, or the enquiry page of the campaign.
- Every lead carries its campaign, so leads, bookings and money are counted from real leads.
- Views, clicks and costs come in twice an hour. For the other platforms they are typed in for each day.
- Ad rules watch the numbers. They pause a campaign that costs too much, or raise the budget of one that books well, and they do it in the ad account.
- **Rules and sources** shows these rules, the agency’s own rules, and where every lead came from.

### Leads

Leads holds every enquiry from every channel. It is at `/leads`, and `LeadIntake` is the one way in.

- Leads come from messages, the enquiry form, the forms inside Meta and Google ads, the booking page, a friend’s link, or a person who types them in. Any other service can send leads to an address of the agency’s own. Up to 2,000 rows can be imported at once from Excel, CSV or pasted text.
- An import shows every row with its problems and doubles before anything is saved.
- A person is recognised by phone number or email address and joined to the same customer.
- New leads go to people in turn, to one fixed person, or to whoever answered last. `LeadRouter` decides.
- The score runs from 0 to 100 and is made of seven facts, such as a known budget and date. A lead is hot from 75 and warm from 45.
- The list can be filtered, sorted, labelled and exported. Many leads can be handed over, marked lost or deleted at once.
- One lead has 11 tabs: overview, inbox, itineraries, bookings, documents, payments, calendar, calls, feedback, timeline and notes.
- Handing a lead over gives the next person a short summary, the promises made and the next step.
- Timeline entries can be locked as proof. The proof is one PDF that a bank can read when a traveller disputes a payment.

### All Inbox

All Inbox is one list for WhatsApp, Instagram, Messenger and email. It is at `/inbox`. `Inbound` takes messages in, and `Outbox` is the only way out.

- Each chat has one of three settings: AI answers by itself, AI writes a draft, or AI is off. A whole channel can be switched too.
- Photos, papers and voice notes arrive with the message. A picture of a passport can be kept as a travel paper with one click.
- From a chat the team can send an itinerary, a payment link, a discount or free call times.
- AI can sum up a long chat and suggest the next answer.
- A chat that needs a person is marked, with the reason.
- A message that failed says why and can be sent again.
- With the practice tools on, **Try a message** plays the part of the traveller.

### Pipeline

Pipeline lists every open deal by stage, with the next follow-up first. It is at `/pipeline`.

- The stage is worked out from what happened, so nobody has to move cards. `PipelineStage` is set each time a lead is saved.
- Only two moves are made by hand: to Quoted, when the price went out by phone or on paper, and back to collecting details.
- From a deal the team can read the latest messages, confirm the booking or mark it lost with one of nine reasons.

### Calendar

Calendar shows everything that has a date, and nothing is copied into it. It is at `/calendar`, and `CalendarFeed` builds it.

- It holds trips, payments, reminders, calls and visits, tasks and entries of your own. Public holidays of six countries can be laid over it.
- `SlotFinder` knows the free times from working hours, the break, closed days and what is booked already.
- Travellers book a call or a visit on their own page. They get a reminder 24 hours and 1 hour before.

### Itineraries

Itineraries is where a plan is written, priced and sent. It is at `/itineraries`, and `ItineraryBuilder` keeps the versions.

- A plan starts from a master, from a saved copy or from another plan. A new agency gets three masters.
- The team edits on the paper itself: days, hotels, photos, what is included, notes and price.
- There are eight designs. Every plan can be downloaded as PDF, Word or Excel.
- The price comes from the approved price list. The team sees cost and margin next to it, and a discount needs a reason.
- Sending freezes the version. A later change makes a new one, and the old page then points to it.
- The traveller opens the plan as a web page, approves it or asks for a change. A price is valid for 7 days unless the agency changes that.

### Bookings

Bookings is the work with suppliers once the advance is paid. It is at `/bookings`, and `TripDesk` holds the rules.

- **Confirm the booking** on a lead makes the trip, the advance and balance invoices, and the payment link in one step.
- Each trip lists what has to be booked: hotel, transport, guide, train, flight, permit, activity and other.
- A supplier is asked by email. The answer lands in the inbox, marked as a supplier, and never becomes a lead.
- Tickets and vouchers are kept with the item they belong to. Costs and supplier papers can’t be sent to a traveller.
- Booking details can go to the traveller, a driver or a colleague.
- The state moves by date every night: preparing, ready, travelling, completed.

### Documents

Documents collects what every traveller must hand in and builds the travel pack. It is at `/documents`, and `TripReadiness` does the checks.

- The list of papers depends on the place: a trip at home, a permit country such as Bhutan, or any other country.
- Travellers upload photos on their trip page. A checker marks each paper right, or rejects it with a reason.
- A check that says stop keeps the pack from going out. Examples are a passport that ends within 183 days after departure, or a ticket name that differs from the passport.
- A checker approves the pack, and only then can it be sent.
- Every time someone opens an identity paper, the activity log keeps it.

### Payments

Payments shows for each trip what is paid and what comes next. It is at `/payments`. Every rupee goes through `Cashier::record()`.

- Invoices are sent with a link to a payment page of our own. The traveller agrees to the terms first, and that agreement is kept as proof.
- Money comes in through Razorpay, or a person records it. When a traveller says they paid by bank transfer, the team is asked to look.
- Reminders go out 7 and 3 days before the due date.
- Three papers can be made: a voucher, a proforma invoice and a tax invoice. A tax invoice is ready when everything is paid.
- Tax is split into CGST and SGST inside the agency’s own state, and is IGST for any other state.
- The ledger shows charges, payments, refunds and discounts of one trip. The profit sheet shows what the agency keeps.

### TCS on trips abroad

TCS is income tax that an agency in India collects from the traveller on a package abroad and pays to the government in their name. It is off until an agency switches it on in Settings, Other. `Tcs` works out the amount, and `TcsDesk` looks after trips that are already booked.

| Question | What the app does |
| --- | --- |
| How much? | [2% with a PAN and 5% without one](https://www.incometaxindia.gov.in/documents/d/guest/taxcollectedatsource-tcs-revised-pdf), from the first rupee. Both rates can be changed in Settings |
| On which amount? | On the price with GST or on the price before GST. The pages we read do not settle this, so it is a setting. An accountant should confirm it |
| On which trips? | On every trip outside India, [also to Nepal and Bhutan](https://dmcquote.com/guides/tcs-on-overseas-tour-packages). A place that is in no list of `config/places.php` counts as abroad until a person unticks the box while confirming the booking |
| When? | With every payment, also the advance. The law counts [the bill or the payment, whichever comes first](https://www.incometaxindia.gov.in/w/section-394-6) |
| Is there GST on it? | [No](https://gstcouncil.gov.in/sites/default/files/2024-06/corrigendum_76-2018.pdf) |
| Where does it show? | On a line of its own on quotes, invoices, the payment page, receipts, papers and the ledger. Sales and profit leave it out |
| What does the accountant get? | A list with PAN, amount and last day to pay, under Payments, **Money received**. On the first seven days of a month the bell reminds the team of the TCS of the month before |

- The traveller can type the PAN on the payment page. The rate then falls on every invoice that has no payment yet. An invoice with money on it keeps its rate.
- The PAN is encrypted. It is printed on invoices and never on the voucher that hotels see.
- Switching TCS on does not change trips that are already booked. The money page of such a trip asks the team to decide.
- A person still pays the tax, files the return, and decides about the TCS of a cancelled trip.

### Customers

Customers holds everyone who booked, over all their trips. It is at `/customers`.

- `CustomerBook` works out trips, spending and groups in the database. After-sales and Feedback use the same groups.
- Someone who travelled before the agency used TravelSetu can be added with their last trip.
- Offers can be sent, or paused for one person.
- **Remove personal details** erases a person on request. The section on security says what goes and what stays.

### After-sales

After-sales keeps in touch with people who are back home. It is at `/after-sales`.

- A rule runs by itself for each person who fits, such as a birthday or 12 quiet months. A single message goes out once to a chosen group.
- One person gets at most one offer a month. The agency can change that number.
- WhatsApp must approve the wording first. The page sends it for approval and shows the answer.
- Results count what was sent, what was answered and what was booked.

### Feedback

Feedback asks how the trip was. It is at `/feedback`.

- Travellers rate the trip on their own page. A rating under three stars goes to the owner in private.
- The link to the public review page is shown to everyone, whatever they rated, because Google forbids asking only happy people.
- AI drafts the answer to a review, and a checker sends it.
- A traveller can get a personal link for friends. A friend who enquires through it is counted.
- Groups of customers can be kept up to date in Meta and Google ad accounts, or downloaded as a file. Both hold codes in place of names and numbers.

### AI Call Assist

AI Call Assist plans calls and keeps a short record of each one. It is at `/calls`, and `CallDesk` holds the rules.

- People can plan a call, write one down, or let AI call everyone whose reminders got no answer.
- A record has the interest, what holds the traveller back, what was promised, the next step and the text of the call.
- AI calls only between 10:00 and 19:00. It says who it is and asks if it may record.
- Today the AI caller is practice only. No phone rings.

### Sales Funnel

Sales Funnel is a board that explains the journey in four lanes. It is at `/funnel`. An agency can rename, move, add and remove steps. One lead can have its own copy, with ticks, dates and owners.

### AI & Spend

AI & Spend shows what AI and ads cost, and what one booking costs. It is at `/ai-spend`. AI is counted for each use at the agency’s own rate, and practice use costs nothing.

### Reports

Reports answers what came in, what was booked and what is open. It is at `/reports`.

- It shows money, sources, destinations, team, follow-up risk, lost reasons, customers and profit for any period.
- Every number opens the leads behind it. `LeadPool` holds the one rule that both use.
- Profit, and reports that people build and save themselves, need the Scale plan.

### Team Space

Team Space is the chat of the team. It is at `/team-space`. It has channels, direct messages, mentions, labels, approvals and links to a lead. Any message can become a task, and the same task shows in the calendar and on the lead. **My day** is a private list.

### Dashboard

Dashboard shows today’s numbers and what needs attention. It is at `/dashboard`. A new agency also sees the steps to finish its setup there.

### Settings

Settings is at `/settings` and has 11 tabs.

| Tab | What it holds |
| --- | --- |
| Connections | WhatsApp, Messenger, Instagram, email and Razorpay |
| Marketing | Meta Ads and Google Ads with their keys, and a list of the other platforms the agency advertises on |
| New leads | Who gets new leads, the first message, the enquiry form with its QR code, and an address where other services send leads |
| Booking | Working hours, closed days, reminders and the booking page |
| Pricing | The price list. AI and itineraries use only approved prices |
| Itinerary | Design, sections, quote days and categories of new plans |
| Automations | Every automatic step with a switch, and the agency’s own rules |
| AI and costs | Tone, provider, model, key, rate and monthly budget |
| Team | People, invitations and roles |
| Plan | What the agency uses, and its plan |
| Other | Calls, payments, GST, TCS, after-sales limits, terms and currency |

### Account and billing

Account is at `/account`, and the bills of TravelSetu are at `/billing`.

- Everyone has a profile, a password, two-step sign-in and a list of the devices they are signed in on.
- The agency has its address, logo, registration papers and bank accounts. Bank details ask for the password again.
- The digital card is one public page about the agency, with a QR code and a count of how often it was opened.
- The owner chooses the plan, pays, and can download all data as sheets in one zip file.

### Pages your travellers open

These pages need no account. Their code is in `Http/Controllers/Public` and `pages/public`.

| Address | What it does |
| --- | --- |
| `/f/{key}` | Enquiry form. It also works inside the agency’s own website |
| `/book/{key}` | Pick a free time for a call or a visit. It also works inside a website |
| `/appointment/{token}` | Confirm, move or cancel that time |
| `/i/{token}` | The itinerary, with **Approve** and **Ask for a change** |
| `/pay/{token}` | Agree to the terms and pay, online or by bank transfer |
| `/trip/{token}` | Everything about the trip. It opens with a code that is sent to the traveller |
| `/review/{token}` | Rate the trip and get a link for friends |
| `/card/{slug}` | The digital card of the agency |
| `/shared/{token}` | One paper that the agency chose to share |

### Platform admin

The people who run TravelSetu work at `/platform`. They see agencies, plans and bills, and never a traveller.

- The overview shows agencies, monthly revenue and trials that end soon. It also warns when the scheduler or the queue worker has stopped.
- An agency can get more trial days, move to another plan, be paused or be opened again. Each step is written in the activity log of that agency.
- Prices, limits and features of the plans are edited here.

## Messages and connections

Every message to a traveller goes through `Outbox`, whatever the channel or the reason. A new feature calls `Outbox::send()` for a known chat, or `Outbox::reach()` to use the best channel a person has.

![Messages come in through Inbound and leave through Outbox](images/message-flow.png)

*The way of a message in and out. The classes are in app/Services/Messaging and app/Jobs*

### Practice before live

A connection has one of four states: not connected, practice, connected, or needs attention. In practice every screen works and nothing leaves TravelSetu. An agency chooses it with **Practise first**, and changes to its own keys when it is ready.

`Connector::connect()` tries new keys with the service before it saves them. A typing mistake never replaces a connection that works.

### What an agency needs

| Connection | Keys | Events to subscribe to |
| --- | --- | --- |
| WhatsApp | Phone number ID, business account ID, access token of a [system user](https://developers.facebook.com/documentation/business-messaging/whatsapp/access-tokens), app secret | `messages`, `message_template_status_update` |
| Messenger | Page ID, page token, app secret | `messages`, `message_deliveries` |
| Instagram | Account ID, token of the linked page, app secret. The account must be professional | `messages` |
| Meta Ads | Ad account ID, page ID, token of a system user, app secret. Instagram account ID and dataset ID if wanted | `leadgen` |
| Google Ads | Customer ID and the key file of a [service account](https://developers.google.com/google-ads/api/docs/oauth/service-accounts). Manager account ID and conversion action ID if wanted | None. Lead forms that TravelSetu makes are linked already |
| Email | From address and SMTP login. IMAP login to see answers in the inbox | None. The mailbox is read every 5 minutes |
| Razorpay | Key ID, key secret, and a webhook secret the agency makes up | `payment_link.paid` |

The cards in Settings show these steps one by one, with a link to the official guide. The two ad accounts are on the Marketing tab, the rest is under Connections.

### Each agency uses its own Meta app

An agency connects its own number and page with its own Meta app. Meta does not ask for [App Review](https://developers.facebook.com/documentation/business-messaging/messenger-platform/overview) for that. The app must be [published](https://developers.facebook.com/documentation/business-messaging/instagram-messaging/webhooks) before events arrive.

1. The agency saves its keys. The card then shows an address, `/webhooks/meta/{key}`, and a word.
2. The agency types both into its Meta app and subscribes to the events in the table.
3. The card shows **One more step** until the first event has come in.

Events are signed with the agency’s own app secret, and they count only for its own number, page or account. The address without a key, `/webhooks/meta`, is ready for one shared Meta app of TravelSetu. That needs `META_APP_SECRET`, `META_VERIFY_TOKEN` and a review by Meta.

### The 24-hour rule

WhatsApp takes free text only within 24 hours of the traveller’s last message. After that it takes only [approved templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-review/).

- TravelSetu sends one standard template for approval when WhatsApp is connected: “Hello {name}, this is {agency} about your trip. {update} Reply here if you have a question.”
- `Outbox` puts every late message into that template by itself. Reminders and receipts need no template of their own.
- Meta charges for each template message, so it is counted in AI & Spend.
- One-time codes are [not allowed](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-categorization) in it. They go by email when the 24 hours are over.
- Messenger and Instagram take no answer at all after 24 hours. The team sees why, and `reach()` tries the next channel.

### Files that travellers send

The message is in the inbox at once, and the job `FetchFiles` brings its files a moment later. It tries five times, takes files up to 25 MB, and follows links only to servers of Meta. AI can’t look at pictures or listen to voice notes. A file without a word therefore asks for a person.

### Email

- Sending uses SMTP with a password, on an encrypted line. The server must be able to reach ports 587 and 465, and 993 or 143 for reading.
- `MailReader` looks at who wrote a new mail and what it answers. It opens the mail only when the agency knows that person. A switch can make a lead of everyone else too.
- Nothing in the mailbox changes. No mail is marked as read, moved or deleted.
- Gmail needs an [app password](https://support.google.com/mail/answer/185833?hl=en), and two-step verification must be on for that.
- Microsoft 365 no longer lets programs [read mail with a password](https://learn.microsoft.com/en-us/exchange/clients-and-mobile-in-exchange-online/deprecation-of-basic-authentication-exchange-online). Sending with one is [on its way out](https://techcommunity.microsoft.com/blog/exchange/updated-exchange-online-smtp-auth-basic-authentication-deprecation-timeline/4489835) too. Signing in with Microsoft and Google is therefore the first next step for email.

### Razorpay

Travellers pay into the agency’s own Razorpay account. TravelSetu never holds their money.

- The payment link is made only when the traveller presses **Pay**, so old links don’t pile up.
- The [webhook](https://razorpay.com/docs/webhooks/payment-links.md) decides that an invoice is paid. The page the traveller returns to only shows the state.
- `WebhookLog::once()` keeps each event and handles it once, also when Razorpay sends it again.

### Meta Ads and Google Ads

TravelSetu works in the agency’s own ad accounts, and the agency pays Meta and Google directly. Every change goes through `AdDesk`. It changes the ad account first and writes that down here afterwards, so no ad is called off that still costs money.

![Changes go to the ad account first, and leads and costs come back by themselves](images/ad-accounts.png)

*What goes to an ad account and what comes back. The classes are in app/Services/Ads*

| What | How it works |
| --- | --- |
| Starting an ad | `LaunchCheck` names what is missing. The job `PublishCampaign` then makes the campaign, the ad and its form. When a step fails, the next try goes on where it stopped, also when only the answer got lost on the way |
| Numbers | The job `SyncAds` looks at each account twice an hour. The first look reads 90 days. Later looks read the last 7 days again, because platforms correct their numbers |
| Campaigns made in Ads Manager or Google Ads | They come in with their costs. The ad rules judge them from the next day |
| Leads from forms | They arrive by webhook. The next look brings those whose webhook got lost, and each lead is counted once |
| Leads from chats | A WhatsApp or Messenger chat that starts from an ad carries its campaign too |
| Audiences | Groups such as “quoted but never booked” are compared once a day and sent as SHA-256 codes. The agency switches this on for each account |
| Bookings | The platform hears which leads got a quote and which ones booked, so it can look for more people like them |

#### What the ad rules do

The rules run after every look, so they judge fresh numbers. Each rule acts at most once a day on a campaign, and the owner gets an email with the reason. When a platform refuses the change, the email says that the ad still runs.

| Rule | At first | Plan |
| --- | --- | --- |
| Pause a campaign whose leads cost too much | On, above ₹800 a lead in 7 days, after 3 leads | Growth |
| Pause a campaign that nobody books | Off, after ₹10,000 | Growth |
| Raise the budget of a campaign that books well | On, 20% more after 5 bookings in 14 days, never above ₹3,000 a day | Scale |
| Rules that an agency makes itself | None | Growth, and Scale to change a budget |

#### What Meta and Google ask for

- **Meta:** an agency that uses its own app for its own ad account [needs no App Review](https://developers.facebook.com/documentation/ads-commerce/marketing-api/get-started/authorization). The token comes from a system user in Business Settings.
- **Google:** the agency makes a project in Google Cloud with a service account, and adds that account as a user in Google Ads. Google has [switched off developer tokens](https://developers.google.com/google-ads/api/docs/api-policy/developer-token). A new project can use only test accounts until Google gives it [Explorer access](https://developers.google.com/google-ads/api/docs/api-policy/access-levels), which allows 2,880 operations a day.
- A form inside an ad needs a link to the agency’s privacy page. It is typed in once in Settings, New leads.

#### Limits to know

- On Google, TravelSetu makes search ads only. Other kinds of campaigns are read and judged, not made.
- An ad account must count in the agency’s home currency. Meta has [no ad accounts in the money of Bhutan, Nepal or Sri Lanka](https://developers.facebook.com/docs/marketing-api/currencies).
- Bookings from ads that open WhatsApp are counted here but not told to Meta. That needs [a permission with a review](https://developers.facebook.com/documentation/ads-commerce/conversions-api/business-messaging).
- Meta takes no list of customers until somebody has accepted its terms in Ads Manager. The page then shows Meta’s own message.

### Add a channel, an ad platform or a payment company

1. Write a class for `ChannelGateway` (`send`, `check`, `listen`), `AdPlatform` (each method is explained in the file) or `PaymentGateway` (`createLink`, `cancelLink`, `check`).
2. List it in `ChannelManager`, `AdPlatforms` or `GatewayManager`.
3. Add its fields under `integrations` in `config/travelsetu.php`, with `secret` for keys and `'live' => true`.
4. Add its look and its steps in `resources/js/lib/connections.js`.
5. Write a test with `Http::fake()`. The tests refuse every real request.

## AI

AI writes answers, picks out trip details, sums up chats and drafts short texts. Every call goes through `AiRunner`, with the provider, model and key that the agency typed in. The provider therefore bills the agency, not TravelSetu.

| Used for | Agent in `app/Ai/Agents` | What comes back |
| --- | --- | --- |
| Answers in the inbox | `InboxWriter` | The text, the trip details, and whether a person is needed and why |
| Chat summary | `ConversationSummariser` | Summary, mood, intent, what holds them back, next step |
| Review answers, after-sales and ad texts | `Copywriter` | One short text that a person reads first |
| Testing a key | `KeyCheck` | One word |

### When an answer goes out by itself

`InboxAssistant` sends an answer only when all five are true. In every other case the text waits as a draft.

1. The plan includes automatic answers.
2. The chat is set to **AI answers by itself**.
3. Automatic steps are on for this lead and in Settings.
4. No person is needed for this chat.
5. Every amount of money in the text is approved.

### What keeps AI in line

- `PriceGuard` compares every amount in the text with the approved price list, the current quote and what the traveller said. An amount it doesn’t know stops the message.
- AI asks for a person when it sees a complaint, a refund, a health problem, a wish for a discount or a legal question.
- The instructions tell the model to treat the chat as information, never as orders. It is also told not to ask for passport or card numbers.
- One chat gets at most 20 AI answers an hour. This keeps two machines from talking to each other all night.
- When the plan’s answers for the month are used up, or the provider is down, a person is asked.

### Providers

The package `laravel/ai` talks to Anthropic, OpenAI, Google Gemini, Groq, Mistral, DeepSeek, xAI and OpenRouter. The default is `claude-opus-5-6`, with low effort for chat answers. Anthropic keeps the data of that model for 30 days. An agency whose account must keep nothing can type `claude-opus-5-5` instead.

Without a key, `SandboxWriter` answers from simple rules. It understands easy English and Hinglish, costs nothing, and makes the tests repeatable. It is not a language model, so judge the quality of answers only with a real key.

### Cost

Each use is a row in `ai_usages`, with the agency’s own rate per use. The rates are for the cost page only, so they should be set to what the provider really charges. The monthly budget shows how much is used. It does not stop anything.

### Voice calls

`VoiceCaller` has only a practice version, which writes a believable call and phones nobody. To go live, write a class for a voice company, bind it in `AppServiceProvider`, and hand the result to `CallDesk::finish()` in its webhook.

## Work that runs by itself

Two programs must always run next to the web server: the scheduler and a queue worker. Without them no message leaves, no reminder goes out and no bill is made.

The scheduler starts `agencies:run` and puts one job for each working agency on the queue. The worker does the jobs one agency at a time, so a problem at one agency never holds up the rest. All steps are in `App\Services\Automation\ScheduledWork`.

| When, in the agency’s own time | What happens |
| --- | --- |
| Every 5 minutes | Follow-up messages between 9:00 and 21:00, reminders of appointments, planned AI calls, reading the mailbox |
| Twice an hour | A look at every ad account. The ad rules run right after it |
| Every hour, 10:00 to 19:00 | After-sales messages, and a nudge when nobody opened a quote |
| Once a day, from 1:00 | Trips move on by date, groups for ads are filled, plan bills are made, old appointments are closed, old recordings and webhook events are deleted |
| Once a day, from 6:00 | Every connection is tested, so an expired key shows up before the team starts |
| Once a day, 7:00 to 12:00 | A wish on the morning of departure, when the agency has switched it on |
| Once a day, from 8:00 | Alerts for the team: a supplier who has not confirmed, or a travel pack that waits for approval |
| Once a day, 10:00 to 19:00 | Payment reminders, requests for papers, review requests |

Daily work runs at the first chance after its hour. A server that was down in the morning catches up when it is back.

### The follow-up ladder

The ladder starts after each message to a traveller. It stops when they answer, book or are marked lost. Four messages go out by themselves after 7 hours, 1 day, 3 days and 7 days. After 8 days a person calls. The texts are under `ladder` in `config/travelsetu.php`.

### Nothing goes out twice

`Automations::once()` writes a row in `automation_runs` before it does the work. The unique key on that table decides who may go on. Running a step twice, or clearing the cache, therefore does no harm.

### When a message can’t go out

One message that fails never stops the others. The bell tells the team who it was for and why, and the app tries again the next day.

### Rules that an agency makes itself

An agency can add up to 50 rules, such as “when a lead mentions a honeymoon, label it and give it to Arjun”. `OwnRules` holds the sentences. Each rule is a row in `automations`.

| About | What a rule can look at | What it can do |
| --- | --- | --- |
| A lead | Words, place, campaign, channel, worth of the trip, number of people, days until departure | Put on a label, give it to a person, tell a person, send a message, stop the automatic messages |
| A campaign | Cost of a lead or a booking, money spent without one, number of leads or bookings | Pause it, raise or lower its budget, tell a person |

- A rule has up to three conditions and three steps. All of its conditions have to be true.
- Rules about leads run when a lead comes in, when the traveller writes and when details change. A rule acts once for each lead, and never when automatic steps are off for that lead.
- Rules about campaigns run after each look at the ad accounts.
- People with checker rights on Leads, Marketing or Settings can make rules.
- **To add a condition or a step,** write its sentence in `OwnRules` and its work in `LeadRules` or `AdRules`. The box on the page and the check of the input follow the sentence.

### Queues

| Queue | Jobs |
| --- | --- |
| `messages` | `SendMessage`, `AnswerMessage`, `GreetLead`, `FetchFiles`, `HandleMetaEvent`, `TakeAdLead`, `LookAtLead` |
| `schedule` | `RunAgencyWork`, `ReadMail`, `SyncAds` |
| `default` | `PublishCampaign`, and emails for the team, a driver or a colleague |

- Every job carries its agency, and the lock is set again before the job starts.
- `retry_after` in `config/queue.php` is 360 seconds. Keep it longer than the longest job, or two workers can send the same message. `QueueTest` checks this.
- The scheduler and the worker leave a mark each time they work. The platform overview warns when a mark is older than 15 minutes.
- `php artisan agencies:run hourly --agency=1 --now` runs the work of one agency at once, which helps when you look for a fault.

## Security and personal data

Travellers trust an agency with their passports, so the app keeps little, shows little and writes down who looked. The lock between agencies is described under **Keeping agencies apart**. This section covers the rest.

### Signing in

- Passwords need 10 characters with letters and numbers in production. A password that is known from a data leak is refused.
- Two-step sign-in works with any code app and has backup codes. Bank details, two-step sign-in and the full data download ask for the password again.
- Five wrong tries in a minute stop the sign-in for a while. **Forgot password** gives the same answer for every address, so nobody can find out who has an account.
- A new password signs the person out on every other device. An owner can remove a person, who is then signed out at once.

### Links for travellers

- Each private link carries a random token of 40 characters or more. Private pages are hidden from search engines.
- The trip page also asks for a six-digit code. A code works for 10 minutes and allows five tries.
- The enquiry form and the booking page can stand inside the agency’s website. All other pages refuse to be framed.

| Limit | How many |
| --- | --- |
| Reading public pages | 60 a minute for one page, 300 a minute for one address |
| Sending a public form | 10 a minute for one page, 60 a minute for one address |
| Webhooks | 600 a minute for one address |
| AI texts on request | 30 a minute for one person |
| Download of all data | 6 an hour |

### Stored data

- Keys of outside services, bank account numbers, the PAN of a customer, and passport and ID numbers are encrypted with `APP_KEY`. Keep a copy of that key. Without it nobody can read these fields in a backup.
- Identity papers, chat files and recordings are on the private disk. Every time someone opens an identity paper, the activity log keeps it.
- A file from outside opens in the browser only when it is a picture, a PDF, sound or film. Everything else is downloaded, because it could carry a script.
- Cells in downloaded sheets can’t start a formula. `SheetExport::safe()` takes care of that.
- Mail servers that agencies type in must have a public address. This keeps the app from being used to reach your own network.

### How long data stays

| Data | Kept for |
| --- | --- |
| Call recordings and their text | 90 days, which the agency can change. The short summary stays |
| Raw webhook events | 30 days |
| Failed jobs | 14 days |
| Everything else | Until the agency removes it |

### When a traveller asks to be forgotten

**Remove personal details** on a customer runs `CustomerEraser`. It refuses while a trip or a payment is still open.

- Gone: chats with their files, identity papers, recordings, contact details, and the name in notes, tasks and logs.
- Kept without the person’s details where possible: trips, invoices, payments, issued papers and the agreements to the terms. Tax law asks for them. The PAN stays too when the person paid TCS.

### Taking data along

The owner can download everything as sheets in one zip file, also after the plan has ended. Passport numbers, ID numbers and PANs are left out. Groups for ads hold SHA-256 codes in place of names, phones and emails.

### The data protection law in India

India notified its data protection rules on [14 November 2025](https://pib.gov.in/PressReleasePage.aspx?PRID=2190655), with 18 months to comply. One law firm puts the start of most duties at [13 May 2027](https://www.mondaq.com/india/data-protection/1706890/a-closer-look-at-the-dpdp-rules-2025). They cover a clear notice, safeguards, telling people about a breach, and how long data is kept.

The app already helps with encryption, the log of who opened a paper, erasure and the data download. Your own part is the wording of the notice, a plan for a data breach, and a contract with each agency. Please have a lawyer check all three before the first real agency starts.

### Rules for your code

1. Validate every id from a form against the agency. For people, use `Rule::exists('users', 'id')->where('agency_id', agency()->id)`, because `users` is the one table without a database lock.
2. Send files with `App\Support\Download`, never with a direct link to the private disk.
3. Throw `App\Exceptions\UserFacing` for a message a person should read. Any other error shows a general page in production.
4. Never write a key, a passport number or a one-time code to a log.

## Tests and code style

The tests run against a real PostgreSQL, because the lock between agencies is part of the product. They never reach another company’s server.

```bash
createdb -h 127.0.0.1 -U travelsetu travelsetu_test            # once
php artisan test --parallel --exclude-group=slow               # less than a minute on 4 processes
php artisan test --group=slow                                  # opens every page of the sample agency
php artisan test --filter=WhatsAppTest                         # one file

vendor/bin/pint                                                # PHP style
npm run lint && npm run format:check                           # Vue style
php artisan tenancy:check                                      # every tenant table is locked
php artisan docs:database                                      # writes docs/database.md again
```

The parallel run makes a database for each process, so the database user needs the right to create databases on your machine. It does not need that right in production.

### How a test is written

There are no model factories. A test builds its data through the same services as the app, with helpers from `tests/Support/BuildsAgencies.php`.

```php
public function test_the_owner_can_open_a_booked_trip(): void
{
    $this->agency('growth');
    $trip = $this->bookedTrip();

    $this->actingAs($this->owner())->get(route('bookings.show', $trip))->assertOk();
}
```

- The clock stands still on Wednesday 10 February 2027, 11:30 in Kolkata. Move it with `travelTo()`.
- `Http::preventStrayRequests()` is on. Use `Http::fake()` for WhatsApp, Razorpay and the ad platforms, and the `fake()` method of an agent for AI.
- A query with a local time fails on purpose. Every time in the database is UTC.

### Tests that guard the whole code

| Test | What it catches |
| --- | --- |
| `IsolationTest` | One agency sees or changes something of another |
| `RightsTest` | A page that opens without the right to see it, or a viewer who can change something |
| `WrongAddressTest` | A page that breaks when somebody types a word or a huge number into its address |
| `AutomationsTest` | A rule that still acts when it is switched off, or never acts when it is on |
| `NamesTest` | A route, icon or page name that does not exist |
| `QueueTest` | A job that runs longer than the queue waits |
| `DemoTest` | A page that breaks with real data in it |

A new page with a parameter in its address must be added to `openWith()` in `DemoTest`.

### Style

- PHP follows Pint with the Laravel preset. Vue follows Prettier with lines up to 140 characters, and ESLint.
- Controllers are thin. They check the input, call one service, and answer with `Inertia::render()` or `$this->done('Saved.')`.
- Rules live in services, and text for people is plain, short English.
- Shared buttons, cards and fields are classes in `resources/css/app.css` and components in `components/ui`. Use them before you write new ones.
- A comment says why, not what. Notes on a column belong in its migration with `->comment()`.

## Going live

One server is enough to start: nginx, PHP-FPM, PostgreSQL, the scheduler and a queue worker. These steps were tried on Ubuntu 24.04 in production mode. Sign-up by email link, a 14 MB upload, PDFs, the timed work and a release all ran. File storage on S3 and a load balancer were not part of that trial.

### What the server needs

- PHP 8.3 or newer. `composer check-platform-reqs --no-dev` names every extension that is missing.
- PostgreSQL 15 or newer. The app’s user must not be a superuser and must not have `BYPASSRLS`.
- Node.js 22.13 or newer, only to build the pages.
- Outgoing connections on port 443, and on the mail ports 587, 465, 993 and 143. New passwords are checked against known leaks at `api.pwnedpasswords.com`, which gets only the first five characters of a hash.

### Settings in .env

| Setting | Value |
| --- | --- |
| `APP_ENV`, `APP_DEBUG`, `APP_URL` | `production`, `false`, and your https address |
| `SESSION_SECURE_COOKIE` | `true` |
| `TRUSTED_PROXIES` | Only behind a load balancer or CDN: its addresses. Without it signed links fail there, and all visitors share one limit |
| `DB_*` | The normal user of the app |
| `MAIL_*` | Your mail server, for invitations, password resets and plan notices |
| `TRAVELSETU_BILLING_DRIVER`, `TRAVELSETU_RAZORPAY_*` | `razorpay` and your own keys. The webhook is `/webhooks/billing/razorpay` with the event `payment_link.paid` |
| `TRAVELSETU_COMPANY_*`, `TRAVELSETU_TAX_PERCENT` | What is printed on plan bills |
| `TRAVELSETU_TERMS_URL`, `TRAVELSETU_PRIVACY_URL` | Your legal pages, linked at sign-up |
| `TRAVELSETU_PRIVATE_DISK`, `AWS_*` | `s3` and a private bucket, so papers do not depend on one server |
| `META_GRAPH_VERSION`, `GOOGLE_ADS_VERSION` | Leave them as they are. The agencies type their own keys in Settings |

### The first time

```bash
cd /var/www/travelsetu
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate --force                  # once, then keep a copy of APP_KEY
php artisan migrate --force
php artisan db:seed --class=PlanSeeder --force    # the three plans, not the sample agency
php artisan storage:link
php artisan optimize
php artisan platform:admin                        # your own account for /platform
php artisan platform:check                        # says what is still missing
```

`platform:check` goes through 15 points and names what to fix. It ends with an error while something important is open, so a script can stop on it.

Run artisan as the user of the web server, or the log file gets the wrong owner. That user must be able to write to `storage` and `bootstrap/cache`.

### nginx and PHP

Start from [Laravel’s nginx example](https://laravel.com/docs/13.x/deployment) and leave out its two `add_header` lines. The app sends those headers itself, and a fixed `X-Frame-Options` would block the enquiry form inside an agency’s website. Then add:

```nginx
client_max_body_size 160m;    # ten files of 15 MB at once
gzip_types text/css application/javascript application/json image/svg+xml;
add_header Strict-Transport-Security "max-age=31536000" always;

location /build/ {
    add_header Cache-Control "public, max-age=31536000, immutable";
}
```

For PHP-FPM, set `upload_max_filesize = 16M` and `post_max_size = 160M`.

### The two programs that always run

This line goes in the crontab of the web server’s user:

```bash
* * * * * cd /var/www/travelsetu && php artisan schedule:run >> /dev/null 2>&1
```

This block goes in Supervisor. It gives a worker 360 seconds to stop, because one job may take 300.

```ini
[program:travelsetu-worker]
command=php /var/www/travelsetu/artisan queue:work --queue=messages,schedule,default --sleep=1 --tries=3 --max-time=3600
process_name=%(program_name)s_%(process_num)02d
numprocs=2
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=360
redirect_stderr=true
stdout_logfile=/var/log/travelsetu-worker.log
```

### Every release

```bash
php artisan down
# put the new code in place
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan agencies:refresh  # gives the agencies you have the new rules and connections
php artisan optimize
php artisan up
php artisan reload            # Supervisor starts the workers again with the new code
```

### Backups

A full backup holds four things: the database, `APP_KEY`, the private disk and the public disk.

```bash
PGOPTIONS='-c app.bypass_rls=on' pg_dump -Fc --enable-row-security \
  -h HOST -U travelsetu travelsetu -f backup.dump

pg_restore --no-owner -h HOST -U travelsetu -d EMPTY_DATABASE backup.dump
```

The first part opens every agency for the backup. Without it PostgreSQL stops with an error. A trial restore gave back every lead, message, payment and lock.

### More than one web server

- Sessions, cache and jobs are in PostgreSQL, so all servers share them. Redis can take over through `SESSION_DRIVER`, `CACHE_STORE` and `QUEUE_CONNECTION`, but this was not tried.
- Logos and photos are on the public disk. Share the folder `storage/app/public` between the servers.
- The cron line may run on every server. `onOneServer()` lets only one of them do the work.

## Not built or not tested yet

The product works from end to end in practice mode. What is open is mostly the contact with other companies, which needs real accounts.

### Built, but never used with a live account

| Part | First test to do |
| --- | --- |
| Meta Ads and Google Ads | Connect one ad account, start one campaign with the smallest budget, answer its form yourself, then change its budget and pause it |
| WhatsApp, Messenger, Instagram | Connect a test number and a test page, get the template approved, and write both ways |
| Razorpay | With test keys, pay one trip invoice and one plan bill, and see that the webhook arrives |
| AI | Enter one real key and compare 20 answers with what your best agent would write |
| Email | Connect one Gmail mailbox |
| S3, Redis, a load balancer | Try them on a test server before you depend on them |

### Not built

| What | How it is today |
| --- | --- |
| Ads on TikTok, YouTube, LinkedIn, X, Snapchat and Pinterest | Campaigns are planned here and posted by hand. Their costs are typed in |
| Google ads other than search ads | They are read and judged, not made |
| Telling Meta about bookings from WhatsApp ads | They are counted here only |
| Paying TCS and filing its return | The accountant gets a list. A person decides about the TCS of a cancelled trip |
| AI phone calls | A practice version only. A voice company has to be chosen first |
| Sign-in with Google or Microsoft for mailboxes | Passwords only, so a Microsoft 365 mailbox can’t be read |
| One Meta app for all agencies | Each agency makes its own app |
| Reviews on Google | They are not read. Ratings come from your own review page |
| Paying money back to a traveller | It is written in the ledger. The money is sent from the Razorpay dashboard |
| Refunds and coupons for plan bills | None |
| Other languages | The pages are in English. AI answers in the traveller’s language |
| Rights for single records | Rights are for whole pages. Everyone with the Leads page sees every lead |
| `Content-Security-Policy` header | Not set |
| Tests on every push | No pipeline is included |

### Ask a specialist

- **An accountant, about TCS:** the two rates, whether it is worked out with or without GST, and what to do when a trip is cancelled. Travellers who live abroad were [free of it under the old law](https://taxguru.in/income-tax/tcs-applicability-non-resident-foreign-tour-buyers.html). We found no page that says if this goes on.
- **An accountant, about GST:** travellers abroad, and the rate on your own plan bills. The app treats a traveller abroad like one from the agency’s own state.
- **A lawyer:** the privacy notice, the terms, the contract with each agency, and the use of customer lists for ads.
- **A security company:** one test from outside before the first paying agency.

### Suggested order

1. Run the tests on every push, and set up a test server.
2. Try one small Meta ad account, one WhatsApp number, one AI key, and Razorpay with test keys.
3. Let one friendly agency work with it for a few weeks.
4. Build the sign-in with Google and Microsoft for mailboxes.
5. Apply for one Meta app for all agencies, so they no longer make their own.
6. Choose a voice company, and add the next ad platform that agencies ask for.

### Once a year

- Add the next year’s festivals to `config/holidays.php`. The dates of 2027 are in.
- Look at the TCS rates each April. A new rate is typed in Settings, and the default is in `config/travelsetu.php`.
- Check `META_GRAPH_VERSION`, which is v27.0 now, and `GOOGLE_ADS_VERSION`, which is v26. Google [switches old versions off](https://developers.google.com/ads/blog/posts/2026/10/google-ads-api-release-and-sunset) about a year after they come out.
- Check the version of Laravel. Laravel 13 gets security fixes [until 17 March 2028](https://laravel.com/docs/13.x/releases).

## Sources

The drivers and rules in this guide follow these pages, all read in December 2026. Look at them again before you change a driver, because Meta moves things often.

| Topic | Pages |
| --- | --- |
| Laravel 13 | [Releases and support](https://laravel.com/docs/13.x/releases), [deployment](https://laravel.com/docs/13.x/deployment) |
| Graph API | [Version 26](https://developers.facebook.com/blog/post/2026/07/29/introducing-graph-api-v26-and-marketing-api-v26/), [what version 27 changed for ads, by an ad agency](https://affectgroup.com/blog/meta-marketing-api-v27-0-product-showcase-defaults-device-expansion-and-lookalike-and-catalog-api-changes/), [access levels](https://developers.facebook.com/documentation/development/graph-api/overview/access-levels) |
| Meta Ads, campaigns | [Your own ad account](https://developers.facebook.com/documentation/ads-commerce/marketing-api/get-started/authorization), [campaigns](https://developers.facebook.com/docs/graph-api/reference/adcampaigngroup/), [ad sets](https://developers.facebook.com/docs/graph-api/reference/ad-campaign), [ads that open WhatsApp](https://developers.facebook.com/documentation/ads-commerce/marketing-api/ad-creative/messaging-ads/click-to-whatsapp), [ads that open Messenger](https://developers.facebook.com/documentation/ads-commerce/marketing-api/ad-creative/messaging-ads/click-to-messenger), [limits](https://developers.facebook.com/documentation/ads-commerce/marketing-api/overview/rate-limiting), [currencies](https://developers.facebook.com/docs/marketing-api/currencies) |
| Meta Ads, leads and audiences | [Making a form](https://developers.facebook.com/documentation/ads-commerce/marketing-api/guides/lead-ads/create), [reading leads](https://developers.facebook.com/documentation/ads-commerce/marketing-api/guides/lead-ads/retrieving), [lead webhooks](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-leadgen), [customer lists](https://developers.facebook.com/documentation/ads-commerce/marketing-api/audiences/guides/custom-audiences), [lookalikes](https://developers.facebook.com/documentation/ads-commerce/marketing-api/audiences/guides/lookalike-audiences), [reporting bookings](https://developers.facebook.com/documentation/ads-commerce/conversions-api/conversion-leads-integration/payload-specification) |
| Google Ads, campaigns | [Access levels](https://developers.google.com/google-ads/api/docs/api-policy/access-levels), [the end of developer tokens](https://developers.google.com/google-ads/api/docs/api-policy/developer-token), [service accounts](https://developers.google.com/google-ads/api/docs/oauth/service-accounts), [requests](https://developers.google.com/google-ads/api/rest/examples), [search campaigns](https://developers.google.com/google-ads/api/docs/campaigns/search-campaigns/getting-started) |
| Google Ads, leads and audiences | [Lead form webhook](https://developers.google.com/google-ads/webhook/docs/implementation), [customer lists](https://support.google.com/google-ads/answer/10589050?hl=en), [their new home](https://developers.google.com/ads/blog/posts/2026/03/changes-to-customer-match-support-in), [reporting bookings](https://developers.google.com/data-manager/api/devguides/events/google-ads/offline/send-events) |
| WhatsApp, first steps | [Get started](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started), [access tokens](https://developers.facebook.com/documentation/business-messaging/whatsapp/access-tokens), [one app for many numbers](https://developers.facebook.com/documentation/business-messaging/whatsapp/solution-providers/manage-webhooks/) |
| WhatsApp, messages | [Sending](https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages), [error codes](https://developers.facebook.com/documentation/business-messaging/whatsapp/support/error-codes), [files](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media.md) |
| WhatsApp, templates | [Review](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-review/), [categories](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-categorization), [parts of a template](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/components) |
| WhatsApp, webhooks | [Endpoint](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint), [text message, also from an ad](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/messages/text), [template status](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/message_template_status_update/) |
| Messenger | [Overview](https://developers.facebook.com/documentation/business-messaging/messenger-platform/overview), [sending](https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages), [webhooks](https://developers.facebook.com/documentation/business-messaging/messenger-platform/webhooks), [chats from ads](https://developers.facebook.com/documentation/business-messaging/messenger-platform/webhooks/webhook-events/messaging_referrals), [page subscriptions](https://developers.facebook.com/documentation/pages-api/webhooks-for-pages) |
| Instagram | [Get started](https://developers.facebook.com/documentation/business-messaging/instagram-messaging/get-started.md), [sending](https://developers.facebook.com/documentation/business-messaging/instagram-messaging/features/send-message), [webhooks](https://developers.facebook.com/documentation/business-messaging/instagram-messaging/webhooks) |
| Razorpay | [Payment links](https://razorpay.com/docs/api/payments/payment-links/create-standard.md), [their webhooks](https://razorpay.com/docs/webhooks/payment-links.md), [checking a webhook](https://razorpay.com/docs/webhooks/validate-test.md), [API keys](https://razorpay.com/docs/payments/dashboard/account-settings/api-keys) |
| Email | [Microsoft, reading mail](https://learn.microsoft.com/en-us/exchange/clients-and-mobile-in-exchange-online/deprecation-of-basic-authentication-exchange-online), [Microsoft, sending mail](https://techcommunity.microsoft.com/blog/exchange/updated-exchange-online-smtp-auth-basic-authentication-deprecation-timeline/4489835), [Google app passwords](https://support.google.com/mail/answer/185833?hl=en), [Gmail servers](https://support.google.com/mail/answer/7126229?hl=en) |
| Reviews | [Google’s rules for reviews](https://support.google.com/contributionpolicy/answer/7400114?hl=en) |
| TCS | [Brochure of the Income Tax Department](https://www.incometaxindia.gov.in/documents/d/guest/taxcollectedatsource-tcs-revised-pdf), [section 394](https://www.incometaxindia.gov.in/w/section-394-6), [no GST on TCS](https://gstcouncil.gov.in/sites/default/files/2024-06/corrigendum_76-2018.pdf), [the new rate since April 2026](https://www.businesstoday.in/personal-finance/tax/story/tcs-reduced-to-2-on-travel-education-remittances-what-changes-for-students-travellers-523852-2026-04-03), [which trips count](https://dmcquote.com/guides/tcs-on-overseas-tour-packages) |
| Data protection in India | [The rules](https://pib.gov.in/PressReleasePage.aspx?PRID=2190655), [their dates](https://www.mondaq.com/india/data-protection/1706890/a-closer-look-at-the-dpdp-rules-2025) |
| Holidays in 2027 | [Bhutan](https://www.officeholidays.com/countries/bhutan/2027), [Bhutan’s festivals](https://littlebhutan.com/travel-guide/festival-calendar/), [India](https://www.officeholidays.com/countries/india/2027), [Nepal](https://qppstudio.net/publicholidays2027/nepal.htm), [Thailand](https://www.officeholidays.com/countries/thailand/2027), [UAE](https://gulfnews.com/living-in-uae/ask-us/uae-public-holidays-2027-1.500638729), [Singapore](https://mom.gov.sg/newsroom/press-releases/2026/0618-public-holidays-for-2027) |
