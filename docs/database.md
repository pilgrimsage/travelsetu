# Database tables

Written by `php artisan docs:database`. Don't edit this file: change the comment in the migration and run the command again.

65 tables. Unless a table says otherwise it also has `id`, `agency_id` (the agency it belongs to), `created_at` and `updated_at`. Times are in UTC. Laravel's own tables for the queue and the cache are left out.

| Table | What it holds |
| --- | --- |
| [agencies](#agencies) | One travel agency. Holds its settings, digital card, trial and state. |
| [password_reset_tokens](#password_reset_tokens) | Laravel: open requests for a new password. |
| [plans](#plans) | What TravelSetu sells: prices, features and limits. Edited in the platform admin. |
| [sessions](#sessions) | Laravel: who is signed in, and where. |
| [ts_data_activity_logs](#ts_data_activity_logs) | Who did what in the agency. |
| [ts_data_ad_audiences](#ts_data_ad_audiences) | A group of people that is kept up to date on Meta Ads or Google Ads. |
| [ts_data_aftersales_rules](#ts_data_aftersales_rules) | After-sales messages: who gets them, when, and the text. |
| [ts_data_ai_services](#ts_data_ai_services) | Which AI vendor and model an agency uses for each kind of work, and what it costs. |
| [ts_data_ai_usages](#ts_data_ai_usages) | One row for each AI answer, with its tokens and cost. |
| [ts_data_appointments](#ts_data_appointments) | Calls and visits, booked by travellers or by the team. |
| [ts_data_automation_runs](#ts_data_automation_runs) | What an automation did. The unique key makes it run once for each subject. |
| [ts_data_automations](#ts_data_automations) | The switches for automatic work, with their settings. |
| [ts_data_bank_accounts](#ts_data_bank_accounts) | Bank details printed on invoices and shown on the payment page. |
| [ts_data_business_documents](#ts_data_business_documents) | Papers of the agency itself, such as its licence, with a link to share them. |
| [ts_data_calendar_events](#ts_data_calendar_events) | Entries the team adds to the calendar by hand. |
| [ts_data_calls](#ts_data_calls) | Phone calls by a person or AI, with recording, transcript and summary. |
| [ts_data_campaign_stats](#ts_data_campaign_stats) | What a campaign cost and brought, day by day. |
| [ts_data_campaigns](#ts_data_campaigns) | An ad or offer with its budget, audience and texts. |
| [ts_data_conversations](#ts_data_conversations) | One chat with a traveller or a supplier on one channel. |
| [ts_data_customers](#ts_data_customers) | A person the agency knows, kept across enquiries and trips. |
| [ts_data_deliveries](#ts_data_deliveries) | What was sent to whom about a trip. |
| [ts_data_follow_ups](#ts_data_follow_ups) | The reminders planned for a lead that went quiet. |
| [ts_data_integrations](#ts_data_integrations) | One outside service of an agency, with its encrypted keys and its own webhook address. |
| [ts_data_invitations](#ts_data_invitations) | Invitations to join the team. The link works once, for 7 days. |
| [ts_data_invoices](#ts_data_invoices) | What a traveller has to pay: advance, balance or something extra. |
| [ts_data_itineraries](#ts_data_itineraries) | The plan made for one lead. |
| [ts_data_itinerary_templates](#ts_data_itinerary_templates) | Plans to start from: the ready-made ones and those the agency saved. |
| [ts_data_itinerary_versions](#ts_data_itinerary_versions) | Each version of a plan: days, price, design, and what the traveller did with it. |
| [ts_data_lead_events](#ts_data_lead_events) | The history of a lead. A locked entry is proof, and the database refuses to change it. |
| [ts_data_lead_plans](#ts_data_lead_plans) | How one lead is followed up when it differs from the standard steps. |
| [ts_data_lead_transfers](#ts_data_lead_transfers) | Who handed a lead to whom, and why. |
| [ts_data_leads](#ts_data_leads) | One person asking for one trip. Stage, score and temperature are worked out on save. |
| [ts_data_ledger_entries](#ts_data_ledger_entries) | Lines a person adds to the account of a trip by hand, such as a refund. |
| [ts_data_message_templates](#ts_data_message_templates) | WhatsApp wordings and whether Meta approved them. |
| [ts_data_messages](#ts_data_messages) | Every message in and out, with its files and how far it got. |
| [ts_data_notes](#ts_data_notes) | Notes of the team on a lead, trip or customer. |
| [ts_data_notification_reads](#ts_data_notification_reads) | Which notifications a person has read. The notifications themselves are worked out from the data. |
| [ts_data_number_sequences](#ts_data_number_sequences) | Counters for lead, invoice, voucher and other numbers. |
| [ts_data_outreach](#ts_data_outreach) | Each after-sales message that went out, and whether it was opened, answered or led to a booking. |
| [ts_data_papers](#ts_data_papers) | Issued vouchers, proforma and tax invoices. Their figures are frozen, so a reprint is always the same. |
| [ts_data_payment_agreements](#ts_data_payment_agreements) | What the traveller agreed to, saved before any money moves. |
| [ts_data_payment_links](#ts_data_payment_links) | Links at the payment gateway for an invoice. |
| [ts_data_payments](#ts_data_payments) | Money that came in. |
| [ts_data_platform_campaigns](#ts_data_platform_campaigns) | A campaign as it runs on Meta Ads or Google Ads. One campaign can run on both. |
| [ts_data_price_items](#ts_data_price_items) | The price list. AI and the itinerary builder may quote nothing else. |
| [ts_data_profit_lines](#ts_data_profit_lines) | Cost and price lines behind the profit of a trip. |
| [ts_data_referrals](#ts_data_referrals) | Friends a traveller was asked for or sent. |
| [ts_data_reviews](#ts_data_reviews) | What travellers say about a trip, and the answer of the agency. |
| [ts_data_roles](#ts_data_roles) | A job in the agency and its rights on each page, 0 to 3. |
| [ts_data_saved_reports](#ts_data_saved_reports) | Reports somebody built and kept. |
| [ts_data_share_events](#ts_data_share_events) | Each time the digital card, a shared paper or a plan was sent, opened or saved. |
| [ts_data_subscription_invoices](#ts_data_subscription_invoices) | Bills from TravelSetu to an agency. |
| [ts_data_subscriptions](#ts_data_subscriptions) | The plan an agency is on, with its price and current period. |
| [ts_data_tasks](#ts_data_tasks) | Things to do, for a lead, a trip or just a person. |
| [ts_data_team_channel_members](#ts_data_team_channel_members) | Who is in which room, and how far they have read. |
| [ts_data_team_channels](#ts_data_team_channels) | Rooms of the team chat, and direct chats between two people. |
| [ts_data_team_messages](#ts_data_team_messages) | Messages of the team chat, with approvals and links to leads and tasks. |
| [ts_data_terms_versions](#ts_data_terms_versions) | Each published version of the booking terms. |
| [ts_data_traveller_documents](#ts_data_traveller_documents) | Passports, visas and other identity papers of a traveller. |
| [ts_data_travellers](#ts_data_travellers) | The people on a trip. |
| [ts_data_trip_files](#ts_data_trip_files) | Tickets, hotel vouchers and supplier papers of a trip. |
| [ts_data_trip_items](#ts_data_trip_items) | Hotels, cars, flights, permits and the other parts of a trip, with cost and price. |
| [ts_data_trips](#ts_data_trips) | A booking, made when a traveller confirms a plan. |
| [ts_data_webhook_events](#ts_data_webhook_events) | Raw events from Meta and Razorpay, kept for 30 days. |
| [users](#users) | People who sign in. Team members belong to one agency, platform admins to none. |

## agencies

One travel agency. Holds its settings, digital card, trial and state.

Has no `agency_id`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| name | varchar(255) |  |  |  |
| slug | varchar(255) |  |  | In the address of the digital card |
| prefix | varchar(8) |  |  | Start of the lead and trip numbers |
| plan_id | bigint unsigned |  |  | points to plans. |
| status | varchar(20) |  | trial | trial, active, past_due, suspended, cancelled |
| trial_ends_at | timestamp | yes |  |  |
| owner_id | bigint unsigned | yes |  | points to users. |
| timezone | varchar(64) |  | Asia/Kolkata |  |
| currency | char(3) |  | INR |  |
| country | char(2) |  | IN |  |
| tagline | varchar(255) | yes |  |  |
| website | varchar(255) | yes |  |  |
| support_email | varchar(255) | yes |  |  |
| support_phone | varchar(32) | yes |  |  |
| address_line | varchar(255) | yes |  |  |
| city | varchar(255) | yes |  |  |
| state | varchar(255) | yes |  |  |
| postal_code | varchar(16) | yes |  |  |
| business_type | varchar(255) | yes |  |  |
| gstin | varchar(20) | yes |  |  |
| pan | varchar(20) | yes |  |  |
| udyam | varchar(40) | yes |  |  |
| iata | varchar(40) | yes |  |  |
| iato | varchar(40) | yes |  |  |
| taai | varchar(40) | yes |  |  |
| logo_path | varchar(255) | yes |  |  |
| settings | json |  | _utf8mb4\'{}\' | Only what differs from travelsetu.defaults, read with Agency::setting() |
| card | json |  | _utf8mb4\'{}\' | What the digital card shows |
| form_key | varchar(40) |  |  | Key of the enquiry form and the booking page |
| suspended_at | timestamp | yes |  |  |
| suspended_by | varchar(20) | yes |  | billing, platform |
| suspended_reason | varchar(255) | yes |  |  |
| deleted_at | timestamp | yes |  |  |

Unique: `form_key`, `slug`

## password_reset_tokens

Laravel: open requests for a new password.

Has no `id`, `agency_id`, `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| email | varchar(255) |  |  |  |
| token | varchar(255) |  |  |  |

## plans

What TravelSetu sells: prices, features and limits. Edited in the platform admin.

Has no `agency_id`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| code | varchar(255) |  |  |  |
| name | varchar(255) |  |  |  |
| tagline | varchar(255) | yes |  |  |
| price_monthly | decimal(12,2) |  |  |  |
| price_yearly | decimal(12,2) | yes |  |  |
| currency | char(3) |  | INR |  |
| highlights | json |  | _utf8mb4\'[]\' | Lines on the price page |
| features | json |  | _utf8mb4\'[]\' | Keys of travelsetu.features |
| limits | json |  | _utf8mb4\'{}\' | Keys of travelsetu.limits, null means no limit |
| is_public | tinyint(1) |  | 1 |  |
| sort | smallint unsigned |  | 0 |  |

Unique: `code`

## sessions

Laravel: who is signed in, and where.

Has no `agency_id`, `created_at`, `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| user_id | bigint unsigned | yes |  |  |
| ip_address | varchar(45) | yes |  |  |
| user_agent | text | yes |  |  |
| payload | longtext |  |  |  |
| last_activity | int |  |  |  |

## ts_data_activity_logs

Who did what in the agency.

Has no `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| user_id | bigint unsigned | yes |  | points to users. |
| action | varchar(60) |  |  |  |
| subject_type | varchar(255) | yes |  |  |
| subject_id | bigint unsigned | yes |  |  |
| description | varchar(500) |  |  |  |
| properties | json |  | _utf8mb4\'{}\' | What changed |
| ip | varchar(45) | yes |  |  |

## ts_data_ad_audiences

A group of people that is kept up to date on Meta Ads or Google Ads.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| provider | varchar(20) |  |  | meta_ads, google_ads |
| account_id | varchar(40) |  |  |  |
| group | varchar(30) |  |  | Key of Audiences::GROUPS |
| kind | varchar(10) |  | people | people, or alike for others who look like them |
| external_id | varchar(40) | yes |  |  |
| status | varchar(20) |  | waiting | waiting, ready, small, failed |
| note | varchar(500) | yes |  | What went wrong, in words |
| people | int unsigned |  | 0 | How many were in the list sent last |
| fingerprint | varchar(64) | yes |  | Of the list sent last. The same list is not sent twice |
| pending | json | yes |  | What is still to do once the platform has read the list |
| is_practice | tinyint(1) |  | 0 |  |
| sent_at | timestamp | yes |  |  |

Unique: `agency_id + provider + account_id + group + kind`

## ts_data_aftersales_rules

After-sales messages: who gets them, when, and the text.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| key | varchar(40) | yes |  |  |
| type | varchar(5) |  | auto | auto, once |
| name | varchar(255) |  |  |  |
| segment | varchar(30) | yes |  | empty means everyone who is back home |
| trigger | json |  |  | after_trip with days, on_day with an occasion, quiet with months |
| channel | varchar(20) |  |  |  |
| message | text |  |  |  |
| template_id | bigint unsigned | yes |  | points to ts_data_message_templates. |
| enabled | tinyint(1) |  | 0 |  |
| last_run_at | timestamp | yes |  |  |
| completed_at | timestamp | yes |  |  |
| created_by | bigint unsigned | yes |  | points to users. |

## ts_data_ai_services

Which AI vendor and model an agency uses for each kind of work, and what it costs.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| key | varchar(20) |  |  |  |
| label | varchar(255) |  |  |  |
| use | varchar(255) | yes |  |  |
| vendor | varchar(30) |  |  |  |
| model | varchar(80) |  |  |  |
| api_key | text | yes |  | encrypted |
| rate | decimal(10,4) |  | 0.0000 | Price for one unit, for the spend page |
| unit | varchar(20) |  |  |  |
| enabled | tinyint(1) |  | 1 |  |
| checked_at | timestamp | yes |  |  |
| last_error | varchar(500) | yes |  |  |

Unique: `agency_id + key`

## ts_data_ai_usages

One row for each AI answer, with its tokens and cost.

Has no `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| service | varchar(20) |  |  |  |
| purpose | varchar(40) |  |  |  |
| vendor | varchar(30) |  |  |  |
| model | varchar(80) |  |  |  |
| lead_id | bigint unsigned | yes |  |  |
| user_id | bigint unsigned | yes |  | points to users. |
| units | decimal(10,2) |  | 1.00 |  |
| input_tokens | int unsigned |  | 0 |  |
| output_tokens | int unsigned |  | 0 |  |
| cost | decimal(12,4) |  | 0.0000 |  |

## ts_data_appointments

Calls and visits, booked by travellers or by the team.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| user_id | bigint unsigned | yes |  | points to users. |
| kind | varchar(20) |  | whatsapp_call |  |
| title | varchar(255) |  |  |  |
| starts_at | timestamp |  |  |  |
| ends_at | timestamp |  |  |  |
| status | varchar(12) |  | pending | proposed, pending, confirmed, done, no_show, cancelled |
| by_ai | tinyint(1) |  | 0 |  |
| meeting_link | varchar(500) | yes |  |  |
| note | text | yes |  |  |
| reminders | json |  | _utf8mb4\'[]\' | Hours before the start for which a reminder went out |
| token | varchar(48) |  |  | Key of the page where the traveller moves or cancels it |

Unique: `token`

## ts_data_automation_runs

What an automation did. The unique key makes it run once for each subject.

Has no `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| automation_id | bigint unsigned |  |  | points to ts_data_automations. |
| subject_type | varchar(255) | yes |  |  |
| subject_id | bigint unsigned | yes |  |  |
| dedupe_key | varchar(120) |  |  |  |
| outcome | varchar(20) |  | done |  |
| detail | varchar(500) | yes |  |  |

Unique: `agency_id + automation_id + dedupe_key`

## ts_data_automations

The switches for automatic work, with their settings.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| area | varchar(20) |  |  | crm, marketing |
| group | varchar(40) |  |  |  |
| key | varchar(40) |  |  | The name the code asks for |
| when_text | varchar(255) |  |  |  |
| then_text | varchar(255) |  |  |  |
| enabled | tinyint(1) |  | 1 |  |
| config | json |  | _utf8mb4\'{}\' | Numbers of the rule, such as days or an amount |
| runs | int unsigned |  | 0 |  |
| last_run_at | timestamp | yes |  |  |
| sort | smallint unsigned |  | 0 |  |
| created_by | bigint unsigned | yes |  | points to users. Set on rules the agency made itself |
| is_own | tinyint(1) |  | 0 | Made by the agency. Its config holds "if" and "then" |

Unique: `agency_id + key`

## ts_data_bank_accounts

Bank details printed on invoices and shown on the payment page.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| label | varchar(255) | yes |  |  |
| bank_name | varchar(255) |  |  |  |
| account_name | varchar(255) |  |  |  |
| account_number | text |  |  | encrypted |
| account_last4 | varchar(4) |  |  |  |
| ifsc | varchar(20) | yes |  |  |
| branch | varchar(255) | yes |  |  |
| is_primary | tinyint(1) |  | 0 |  |

## ts_data_business_documents

Papers of the agency itself, such as its licence, with a link to share them.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| name | varchar(255) |  |  |  |
| type | varchar(40) |  | other |  |
| path | varchar(255) |  |  |  |
| mime | varchar(100) | yes |  |  |
| size | bigint unsigned |  | 0 |  |
| is_shared | tinyint(1) |  | 0 |  |
| share_token | varchar(48) |  |  |  |
| uploaded_by | bigint unsigned | yes |  | points to users. |

Unique: `share_token`

## ts_data_calendar_events

Entries the team adds to the calendar by hand.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| type | varchar(20) |  |  | trip, customers, enquiries, employees, payments, hotels, transport, tasks |
| title | varchar(255) |  |  |  |
| description | text | yes |  |  |
| starts_at | timestamp |  |  |  |
| ends_at | timestamp | yes |  |  |
| all_day | tinyint(1) |  | 0 |  |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| trip_id | bigint unsigned | yes |  | points to ts_data_trips. |
| user_id | bigint unsigned | yes |  | points to users. |
| created_by | bigint unsigned | yes |  | points to users. |

## ts_data_calls

Phone calls by a person or AI, with recording, transcript and summary.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| ref | varchar(40) |  |  |  |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| user_id | bigint unsigned | yes |  | points to users. |
| by | varchar(10) |  |  | ai, human |
| stage | varchar(20) |  |  | nudge, follow_up, ai_call, human, after_booking, remarketing, requested |
| status | varchar(12) |  | done | scheduled, done, cancelled |
| scheduled_for | timestamp | yes |  |  |
| started_at | timestamp | yes |  |  |
| duration_seconds | int unsigned |  | 0 |  |
| outcome | varchar(30) | yes |  | connected, no_answer, callback, not_interested, wrong_number |
| interest | varchar(10) | yes |  | hot, warm, cold |
| mood | varchar(255) | yes |  |  |
| intent | varchar(500) | yes |  |  |
| budget_note | varchar(255) | yes |  |  |
| objection | varchar(500) | yes |  |  |
| next_step | varchar(500) | yes |  |  |
| next_step_at | timestamp | yes |  |  |
| accuracy | smallint unsigned | yes |  |  |
| collected | json |  | _utf8mb4\'[]\' | Facts the caller got |
| missing | json |  | _utf8mb4\'[]\' | Facts still to ask for |
| brief | text | yes |  |  |
| promise | varchar(500) | yes |  |  |
| promise_kept_at | timestamp | yes |  |  |
| highlights | json |  | _utf8mb4\'[]\' | Moments worth hearing, with the second they start |
| transcript | json |  | _utf8mb4\'[]\' | Who said what |
| consent_given | tinyint(1) | yes |  |  |
| recording_path | varchar(255) | yes |  |  |
| provider | varchar(20) |  | manual | manual, sandbox, or a voice provider |

Unique: `agency_id + ref`

## ts_data_campaign_stats

What a campaign cost and brought, day by day.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| campaign_id | bigint unsigned |  |  | points to ts_data_campaigns. |
| date | date |  |  |  |
| spend | decimal(14,2) |  | 0.00 |  |
| impressions | int unsigned |  | 0 |  |
| clicks | int unsigned |  | 0 |  |
| source | varchar(20) |  | manual | manual, sync, sandbox |
| platform_campaign_id | bigint unsigned | yes |  | points to ts_data_platform_campaigns. Empty for a day that was typed in by hand |
| leads | int unsigned |  | 0 | Leads as the platform counts them. Reports count our own leads |

Unique: `campaign_id + date`

## ts_data_campaigns

An ad or offer with its budget, audience and texts.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| platform | varchar(30) |  |  |  |
| name | varchar(255) |  |  |  |
| type | varchar(60) | yes |  |  |
| status | varchar(20) |  | draft | draft, active, paused, completed |
| audience | json |  | _utf8mb4\'{}\' | Age, places, languages and interests |
| channels | json |  | _utf8mb4\'[]\' | Where the ad runs |
| creative | json |  | _utf8mb4\'{}\' | Headline, text, button and first message |
| budget_daily | decimal(14,2) | yes |  |  |
| budget_total | decimal(14,2) | yes |  |  |
| starts_on | date | yes |  |  |
| ends_on | date | yes |  |  |
| paused_reason | varchar(255) | yes |  |  |
| created_by | bigint unsigned | yes |  | points to users. |
| deleted_at | timestamp | yes |  |  |
| judged_from | date | yes |  | Ad rules count from this day on. It moves when a person switches the campaign on again |

## ts_data_conversations

One chat with a traveller or a supplier on one channel.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| trip_id | bigint unsigned | yes |  | points to ts_data_trips. only for suppliers |
| kind | varchar(10) |  | traveller | traveller, supplier |
| channel | varchar(20) |  |  |  |
| external_id | varchar(191) |  |  | Phone number, email address or id of the other side |
| contact_name | varchar(255) |  |  |  |
| ai_mode | varchar(10) |  | draft | auto, draft, off |
| is_starred | tinyint(1) |  | 0 |  |
| unread_count | int unsigned |  | 0 |  |
| needs_human | tinyint(1) |  | 0 |  |
| needs_human_reason | varchar(255) | yes |  |  |
| last_message_preview | varchar(255) | yes |  |  |
| last_message_at | timestamp | yes |  |  |
| last_inbound_at | timestamp | yes |  |  |
| summary | json | yes |  | AI summary: mood, intent, objection and next step |
| summarised_at | timestamp | yes |  |  |

Unique: `agency_id + channel + external_id`

## ts_data_customers

A person the agency knows, kept across enquiries and trips.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| name | varchar(255) |  |  |  |
| email | varchar(255) | yes |  |  |
| phone | varchar(32) | yes |  |  |
| phone_norm | varchar(20) | yes |  | Digits with the country code, finds the same person again |
| language | varchar(40) | yes |  |  |
| company | varchar(255) | yes |  |  |
| gstin | varchar(20) | yes |  |  |
| address | varchar(255) | yes |  |  |
| city | varchar(255) | yes |  |  |
| state | varchar(255) | yes |  |  |
| country | char(2) | yes |  |  |
| born_on | date | yes |  |  |
| married_on | date | yes |  |  |
| source | varchar(255) | yes |  |  |
| labels | json |  | _utf8mb4\'[]\' | Such as repeat_audience, used for ad audiences |
| preferences | json |  | _utf8mb4\'{}\' | What the traveller likes, such as seat and meals |
| notes | text | yes |  |  |
| referred_by_id | bigint unsigned | yes |  | points to ts_data_customers. |
| marketing_paused_at | timestamp | yes |  |  |
| marketing_pause_reason | varchar(255) | yes |  |  |
| last_contacted_at | timestamp | yes |  |  |
| deleted_at | timestamp | yes |  |  |
| pan | text | yes |  | Income tax number of the one who pays, encrypted. The TCS rate is higher without it |

## ts_data_deliveries

What was sent to whom about a trip.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| message_id | bigint unsigned | yes |  | points to ts_data_messages. |
| sent_by | bigint unsigned | yes |  | points to users. |
| kind | varchar(20) |  |  | pack, papers, booking, ask |
| audience | varchar(12) |  |  | traveller, team, other |
| recipient | varchar(255) |  |  |  |
| channel | varchar(20) |  |  |  |
| items | json |  | _utf8mb4\'[]\' | Names of what went along |
| message | text | yes |  |  |

## ts_data_follow_ups

The reminders planned for a lead that went quiet.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| lead_id | bigint unsigned |  |  | points to ts_data_leads. |
| message_id | bigint unsigned | yes |  | points to ts_data_messages. |
| completed_by | bigint unsigned | yes |  | points to users. |
| rung | varchar(20) |  |  |  |
| mode | varchar(10) |  |  | auto, manual |
| status | varchar(12) |  | pending | pending, sent, done, cancelled, skipped, failed |
| reason | varchar(255) | yes |  |  |
| due_at | timestamp |  |  |  |
| completed_at | timestamp | yes |  |  |

## ts_data_integrations

One outside service of an agency, with its encrypted keys and its own webhook address.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| provider | varchar(40) |  |  |  |
| category | varchar(20) |  |  |  |
| status | varchar(20) |  | disconnected | disconnected, sandbox, connected, error |
| credentials | text | yes |  | encrypted |
| config | json |  | _utf8mb4\'{}\' | Switches and positions that are not secret, such as auto_reply |
| webhook_key | varchar(48) |  |  | Part of the webhook address |
| checked_at | timestamp | yes |  |  |
| last_error | varchar(500) | yes |  |  |
| connected_by | bigint unsigned | yes |  | points to users. |

Unique: `agency_id + provider`, `webhook_key`

## ts_data_invitations

Invitations to join the team. The link works once, for 7 days.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| role_id | bigint unsigned |  |  | points to ts_data_roles. |
| invited_by | bigint unsigned | yes |  | points to users. |
| name | varchar(255) | yes |  |  |
| email | varchar(255) |  |  |  |
| rights | json | yes |  | Own rights, empty when the person follows the role |
| token_hash | varchar(64) |  |  |  |
| expires_at | timestamp |  |  |  |
| accepted_at | timestamp | yes |  |  |

Unique: `token_hash`

## ts_data_invoices

What a traveller has to pay: advance, balance or something extra.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| number | varchar(40) |  |  |  |
| trip_id | bigint unsigned | yes |  | points to ts_data_trips. |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| kind | varchar(12) |  |  | advance, balance, extra |
| title | varchar(255) |  |  |  |
| amount | decimal(14,2) |  |  |  |
| currency | char(3) |  | INR |  |
| status | varchar(12) |  | draft |  |
| due_on | date | yes |  |  |
| sent_at | timestamp | yes |  |  |
| paid_at | timestamp | yes |  |  |
| token | varchar(48) |  |  | Key of the payment page |
| reminders | json |  | _utf8mb4\'[]\' | Days before the due date for which a reminder went out |
| note | varchar(500) | yes |  |  |
| created_by | bigint unsigned | yes |  | points to users. |
| tcs | decimal(14,2) |  | 0.00 | The part of amount that is TCS |
| tcs_percent | decimal(5,2) |  | 0.00 |  |

Unique: `agency_id + number`, `token`

## ts_data_itineraries

The plan made for one lead.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| ref | varchar(40) |  |  |  |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| template_id | bigint unsigned | yes |  | points to ts_data_itinerary_templates. |
| title | varchar(255) |  |  |  |
| destination | varchar(255) |  |  |  |
| nights | smallint unsigned |  |  |  |
| created_by | bigint unsigned | yes |  | points to users. |
| deleted_at | timestamp | yes |  |  |

Unique: `agency_id + ref`

## ts_data_itinerary_templates

Plans to start from: the ready-made ones and those the agency saved.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| name | varchar(255) |  |  |  |
| nickname | varchar(255) | yes |  |  |
| kind | varchar(10) |  | master | master, copy |
| source_id | bigint unsigned | yes |  | points to ts_data_itinerary_templates. |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| category | varchar(40) | yes |  |  |
| destination | varchar(255) |  |  |  |
| nights | smallint unsigned |  |  |  |
| hotel_category | varchar(40) | yes |  |  |
| design | varchar(20) |  | journal |  |
| content | json |  |  | Days, hotels, included, excluded, notes, overview |
| is_admin_only | tinyint(1) |  | 0 |  |
| is_ready_made | tinyint(1) |  | 0 | came with the account, does not count towards the plan |
| is_favourite | tinyint(1) |  | 0 |  |
| created_by | bigint unsigned | yes |  | points to users. |
| deleted_at | timestamp | yes |  |  |

## ts_data_itinerary_versions

Each version of a plan: days, price, design, and what the traveller did with it.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| itinerary_id | bigint unsigned |  |  | points to ts_data_itineraries. |
| number | smallint unsigned |  |  |  |
| status | varchar(12) |  | draft | draft, sent, approved, replaced |
| content | json |  |  | days, hotels, included, excluded, notes, overview |
| options | json |  | _utf8mb4\'{}\' | which fields and sections print, design, branding |
| currency | char(3) |  | INR |  |
| adults | smallint unsigned |  | 2 |  |
| children | smallint unsigned |  | 0 |  |
| price_item_id | bigint unsigned | yes |  | points to ts_data_price_items. |
| base_price | decimal(14,2) | yes |  |  |
| supplier_cost | decimal(14,2) | yes |  |  |
| discount_type | varchar(10) | yes |  | amount, percent |
| discount_value | decimal(14,2) |  | 0.00 |  |
| discount_reason | varchar(255) | yes |  |  |
| show_original_price | tinyint(1) |  | 0 |  |
| price_per_person | decimal(14,2) | yes |  |  |
| total | decimal(14,2) | yes |  |  |
| valid_until | date | yes |  |  |
| token | varchar(48) |  |  | Key of the page the traveller opens |
| sent_at | timestamp | yes |  |  |
| sent_via | varchar(20) | yes |  |  |
| viewed_at | timestamp | yes |  |  |
| views | int unsigned |  | 0 |  |
| approved_at | timestamp | yes |  |  |
| approved_by_name | varchar(255) | yes |  |  |
| change_request | text | yes |  |  |
| created_by | bigint unsigned | yes |  | points to users. |

Unique: `itinerary_id + number`, `token`

## ts_data_lead_events

The history of a lead. A locked entry is proof, and the database refuses to change it.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| lead_id | bigint unsigned |  |  | points to ts_data_leads. |
| user_id | bigint unsigned | yes |  | points to users. |
| kind | varchar(20) |  |  | enquiry, sent, money, agreed, call, chat, trip, review, status, transfer, step |
| title | varchar(255) |  |  |  |
| body | text | yes |  |  |
| source_type | varchar(255) | yes |  |  |
| source_id | bigint unsigned | yes |  |  |
| is_agreed | tinyint(1) |  | 0 |  |
| locked_at | timestamp | yes |  |  |
| locked_by | bigint unsigned | yes |  | points to users. |
| meta | json |  | _utf8mb4\'{}\' | Extra data, such as an amount |
| happened_at | timestamp |  |  |  |

## ts_data_lead_plans

How one lead is followed up when it differs from the standard steps.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| lead_id | bigint unsigned |  |  | points to ts_data_leads. |
| lanes | json |  |  | The steps in the four lanes of the sales funnel, with what is done |
| rules | json |  | _utf8mb4\'[]\' | Things to do or avoid with this person |
| busy_from | time | yes |  | No calls between these times |
| busy_to | time | yes |  |  |

Unique: `lead_id`

## ts_data_lead_transfers

Who handed a lead to whom, and why.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| lead_id | bigint unsigned |  |  | points to ts_data_leads. |
| from_user_id | bigint unsigned | yes |  | points to users. |
| to_user_id | bigint unsigned | yes |  | points to users. |
| created_by | bigint unsigned | yes |  | points to users. |
| stage | varchar(40) | yes |  |  |
| reason | varchar(500) |  |  |  |
| handover | json |  | _utf8mb4\'{}\' | Summary and next step for the person who takes over |

## ts_data_leads

One person asking for one trip. Stage, score and temperature are worked out on save.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| ref | varchar(40) |  |  |  |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| campaign_id | bigint unsigned | yes |  | points to ts_data_campaigns. |
| assigned_to | bigint unsigned | yes |  | points to users. |
| created_by | bigint unsigned | yes |  | points to users. |
| name | varchar(255) |  |  |  |
| email | varchar(255) | yes |  |  |
| phone | varchar(32) | yes |  |  |
| phone_norm | varchar(20) | yes |  | Digits with the country code, finds the same person again |
| handle | varchar(255) | yes |  | Name or id on Instagram or Messenger |
| language | varchar(40) | yes |  |  |
| channel | varchar(20) |  |  |  |
| source | varchar(255) | yes |  |  |
| destination | varchar(255) | yes |  |  |
| travel_date | date | yes |  |  |
| date_flexibility | varchar(40) | yes |  |  |
| nights | smallint unsigned | yes |  |  |
| adults | smallint unsigned | yes |  |  |
| children | smallint unsigned |  | 0 |  |
| trip_type | varchar(30) | yes |  |  |
| hotel_category | varchar(40) | yes |  |  |
| pickup | varchar(255) | yes |  |  |
| drop_off | varchar(255) | yes |  |  |
| budget_per_person | decimal(14,2) | yes |  |  |
| requests | text | yes |  |  |
| package_name | varchar(255) | yes |  | The package or ad they asked about |
| status | varchar(30) |  | new | See LeadStatus |
| stage | varchar(20) |  | new | derived, see Lead::deriveStage() |
| score | smallint unsigned |  | 0 | 0 to 100, worked out on save |
| temperature | varchar(10) |  | cold | cold, warm or hot, from the score |
| quoted_amount | decimal(14,2) | yes |  |  |
| booked_amount | decimal(14,2) | yes |  |  |
| quote_valid_until | date | yes |  |  |
| lost_reason | varchar(255) | yes |  |  |
| lost_at | timestamp | yes |  |  |
| confirmed_at | timestamp | yes |  |  |
| won_at | timestamp | yes |  |  |
| first_replied_at | timestamp | yes |  |  |
| last_inbound_at | timestamp | yes |  |  |
| last_outbound_at | timestamp | yes |  |  |
| next_follow_up_at | timestamp | yes |  |  |
| next_action | varchar(255) | yes |  |  |
| ai_suggestion | text | yes |  | The next step AI advises |
| needs_human | tinyint(1) |  | 0 |  |
| needs_human_reason | varchar(255) | yes |  |  |
| notes | text | yes |  |  |
| labels | json |  | _utf8mb4\'[]\' | Keys of LeadDesk::LABELS |
| automation | json |  | _utf8mb4\'{}\' | What is switched off for this lead |
| gates | json |  | _utf8mb4\'{}\' | Steps done once, such as offering a call |
| deleted_at | timestamp | yes |  |  |
| ad_trace | json | yes |  | The ad behind it: platform, lead id, ad id, form id, click id, and when the booking was reported back |

Unique: `agency_id + ref`

## ts_data_ledger_entries

Lines a person adds to the account of a trip by hand, such as a refund.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| tag | varchar(15) |  |  | see Ledger::TAGS |
| direction | varchar(6) |  |  | credit lowers what the traveller owes, debit raises it |
| amount | decimal(14,2) |  |  |  |
| note | varchar(500) | yes |  |  |
| entered_on | date |  |  |  |
| created_by | bigint unsigned | yes |  | points to users. |

## ts_data_message_templates

WhatsApp wordings and whether Meta approved them.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| name | varchar(255) |  |  |  |
| channel | varchar(20) |  | whatsapp |  |
| category | varchar(20) |  | marketing | marketing, utility |
| language | varchar(10) |  | en |  |
| body | text |  |  |  |
| approval | varchar(10) |  | none | none, waiting, approved, rejected |
| approval_note | varchar(255) | yes |  |  |
| external_id | varchar(255) | yes |  |  |
| created_by | bigint unsigned | yes |  | points to users. |

## ts_data_messages

Every message in and out, with its files and how far it got.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| conversation_id | bigint unsigned |  |  | points to ts_data_conversations. |
| user_id | bigint unsigned | yes |  | points to users. |
| direction | varchar(3) |  |  | in, out |
| author | varchar(12) |  |  | traveller, user, ai, system |
| type | varchar(20) |  | text | text, email, voice, file, template |
| subject | varchar(255) | yes |  |  |
| body | text | yes |  |  |
| attachments | json |  | _utf8mb4\'[]\' | Name, type, size and path of each file |
| status | varchar(12) |  | sent | draft, queued, sent, delivered, read, failed, received |
| error | varchar(500) | yes |  |  |
| provider | varchar(20) | yes |  |  |
| provider_message_id | varchar(191) | yes |  | Id of the message at the other service |
| meta | json |  | _utf8mb4\'{}\' | Template, whole email text and the like |
| sent_at | timestamp | yes |  |  |
| delivered_at | timestamp | yes |  |  |
| read_at | timestamp | yes |  |  |

Unique: `agency_id + provider + provider_message_id`

## ts_data_notes

Notes of the team on a lead, trip or customer.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| subject_type | varchar(255) |  |  |  |
| subject_id | bigint unsigned |  |  |  |
| user_id | bigint unsigned | yes |  | points to users. |
| body | text |  |  |  |
| is_pinned | tinyint(1) |  | 0 |  |

## ts_data_notification_reads

Which notifications a person has read. The notifications themselves are worked out from the data.

Has no `created_at`, `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| user_id | bigint unsigned |  |  | points to users. |
| key | varchar(120) |  |  |  |
| read_at | timestamp |  | CURRENT_TIMESTAMP |  |

Unique: `user_id + key`

## ts_data_number_sequences

Counters for lead, invoice, voucher and other numbers.

Has no `created_at`, `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| key | varchar(40) |  |  |  |
| period | varchar(10) |  |  |  |
| value | bigint unsigned |  | 0 |  |

Unique: `agency_id + key + period`

## ts_data_outreach

Each after-sales message that went out, and whether it was opened, answered or led to a booking.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| aftersales_rule_id | bigint unsigned | yes |  | points to ts_data_aftersales_rules. |
| customer_id | bigint unsigned |  |  | points to ts_data_customers. |
| message_id | bigint unsigned | yes |  | points to ts_data_messages. |
| channel | varchar(20) |  |  |  |
| body | text |  |  |  |
| dedupe_key | varchar(120) |  |  | Stops the same message from going out twice |
| status | varchar(10) |  | sent | sent, failed |
| sent_at | timestamp | yes |  |  |
| opened_at | timestamp | yes |  |  |
| replied_at | timestamp | yes |  |  |
| booked_at | timestamp | yes |  |  |

Unique: `agency_id + dedupe_key`

## ts_data_papers

Issued vouchers, proforma and tax invoices. Their figures are frozen, so a reprint is always the same.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| kind | varchar(15) |  |  | voucher, proforma, tax_invoice |
| number | varchar(40) |  |  |  |
| issued_on | date |  |  |  |
| amount | decimal(14,2) |  |  |  |
| snapshot | json |  |  | Figures, names and look on the day of issue |
| voided_at | timestamp | yes |  |  |
| created_by | bigint unsigned | yes |  | points to users. |

Unique: `agency_id + number`

## ts_data_payment_agreements

What the traveller agreed to, saved before any money moves.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| invoice_id | bigint unsigned |  |  | points to ts_data_invoices. |
| terms_version_id | bigint unsigned | yes |  | points to ts_data_terms_versions. |
| name | varchar(255) |  |  |  |
| amount | decimal(14,2) |  |  |  |
| method | varchar(20) | yes |  |  |
| terms | json |  |  | The clauses as the traveller saw them |
| ip | varchar(45) | yes |  |  |
| user_agent | text | yes |  |  |
| device | json |  | _utf8mb4\'{}\' | platform, screen, timezone, language |
| checksum | varchar(64) |  |  | SHA-256 over everything that was agreed |
| agreed_at | timestamp |  |  |  |

## ts_data_payment_links

Links at the payment gateway for an invoice.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| invoice_id | bigint unsigned |  |  | points to ts_data_invoices. |
| gateway | varchar(20) |  |  |  |
| external_id | varchar(255) |  |  |  |
| url | varchar(500) |  |  |  |
| amount | decimal(14,2) |  |  |  |
| status | varchar(12) |  | created | created, paid, cancelled, expired |
| expires_at | timestamp | yes |  |  |

## ts_data_payments

Money that came in.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| invoice_id | bigint unsigned |  |  | points to ts_data_invoices. |
| trip_id | bigint unsigned | yes |  | points to ts_data_trips. |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| agreement_id | bigint unsigned | yes |  | points to ts_data_payment_agreements. |
| amount | decimal(14,2) |  |  |  |
| currency | char(3) |  | INR |  |
| method | varchar(20) |  |  | upi, card, netbanking, wallet, bank_transfer, cash, cheque, other |
| gateway | varchar(20) | yes |  |  |
| gateway_payment_id | varchar(255) | yes |  |  |
| reference | varchar(255) | yes |  |  |
| note | varchar(500) | yes |  |  |
| paid_at | timestamp |  |  |  |
| recorded_by | bigint unsigned | yes |  | points to users. |
| tcs | decimal(14,2) |  | 0.00 | The part of amount that is TCS, fixed when the money came in |

Unique: `agency_id + gateway + gateway_payment_id`

## ts_data_platform_campaigns

A campaign as it runs on Meta Ads or Google Ads. One campaign can run on both.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| campaign_id | bigint unsigned |  |  | points to ts_data_campaigns. |
| provider | varchar(20) |  |  | meta_ads, google_ads |
| account_id | varchar(40) |  |  | The ad account it runs in |
| external_id | varchar(40) | yes |  | Its id on the platform. Empty until it was made there |
| status | varchar(20) |  | waiting | waiting, review, active, paused, refused, stopped, ended, failed |
| note | varchar(500) | yes |  | What the platform says about it, such as why an ad was refused |
| budget_daily | decimal(14,2) | yes |  |  |
| budget_total | decimal(14,2) | yes |  |  |
| parts | json |  | _utf8mb4\'{}\' | Ids of what belongs to it there: budget, ad set, ads, form |
| is_practice | tinyint(1) |  | 0 | Made in practice mode, so nothing runs anywhere |
| seen_at | timestamp | yes |  | When the platform last told us about it |

Unique: `agency_id + provider + external_id`, `campaign_id + provider + account_id`

## ts_data_price_items

The price list. AI and the itinerary builder may quote nothing else.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| name | varchar(255) |  |  |  |
| category | varchar(20) |  |  | package, hotel, transfer, activity, flight, visa, other |
| destination | varchar(255) | yes |  |  |
| nights | smallint unsigned | yes |  |  |
| hotel_category | varchar(40) | yes |  |  |
| season | varchar(255) | yes |  |  |
| valid_from | date | yes |  |  |
| valid_to | date | yes |  |  |
| unit | varchar(20) |  | person | person, night, vehicle, group |
| price | decimal(14,2) |  |  |  |
| supplier_cost | decimal(14,2) | yes |  | What the agency pays, never shown to a traveller |
| currency | char(3) |  | INR |  |
| status | varchar(12) |  | draft | draft, approved, archived |
| approved_by | bigint unsigned | yes |  | points to users. |
| approved_at | timestamp | yes |  |  |
| notes | varchar(500) | yes |  |  |

## ts_data_profit_lines

Cost and price lines behind the profit of a trip.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| trip_item_id | bigint unsigned | yes |  | points to ts_data_trip_items. |
| label | varchar(255) |  |  |  |
| cost | decimal(14,2) |  | 0.00 |  |
| sell | decimal(14,2) |  | 0.00 |  |
| source | varchar(12) |  | manual | manual, booking, itinerary |
| is_hidden | tinyint(1) |  | 0 |  |
| sort | smallint unsigned |  | 0 |  |

## ts_data_referrals

Friends a traveller was asked for or sent.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| customer_id | bigint unsigned |  |  | points to ts_data_customers. |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| name | varchar(255) |  |  |  |
| phone | varchar(32) | yes |  |  |
| status | varchar(12) |  | asked | asked, received, booked |
| note | varchar(500) | yes |  |  |

## ts_data_reviews

What travellers say about a trip, and the answer of the agency.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned | yes |  | points to ts_data_trips. |
| customer_id | bigint unsigned | yes |  | points to ts_data_customers. |
| token | varchar(48) |  |  | Key of the page where the traveller writes it |
| source | varchar(20) |  | link | link, google, manual |
| rating | smallint unsigned | yes |  |  |
| body | text | yes |  |  |
| would_recommend | tinyint(1) | yes |  |  |
| is_private | tinyint(1) |  | 0 | Not published, for the team only |
| reply | text | yes |  |  |
| reply_status | varchar(10) |  | none | none, draft, approved |
| replied_by | bigint unsigned | yes |  | points to users. |
| replied_at | timestamp | yes |  |  |
| requested_at | timestamp | yes |  |  |
| submitted_at | timestamp | yes |  |  |

Unique: `token`

## ts_data_roles

A job in the agency and its rights on each page, 0 to 3.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| key | varchar(40) |  |  |  |
| name | varchar(255) |  |  |  |
| rights | json |  | _utf8mb4\'{}\' | Page and level: 0 none, 1 viewer, 2 maker, 3 checker |
| is_system | tinyint(1) |  | 0 |  |
| sort | smallint unsigned |  | 0 |  |

Unique: `agency_id + key`

## ts_data_saved_reports

Reports somebody built and kept.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| user_id | bigint unsigned | yes |  | points to users. |
| name | varchar(255) |  |  |  |
| config | json |  |  | Columns, filters and period |

## ts_data_share_events

Each time the digital card, a shared paper or a plan was sent, opened or saved.

Has no `updated_at`.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| subject | varchar(20) |  |  | card, document, itinerary |
| subject_id | bigint unsigned | yes |  |  |
| kind | varchar(20) |  |  | sent, view, save, link |
| detail | varchar(60) | yes |  |  |

## ts_data_subscription_invoices

Bills from TravelSetu to an agency.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| subscription_id | bigint unsigned |  |  | points to ts_data_subscriptions. |
| plan_id | bigint unsigned |  |  | points to plans. |
| number | varchar(40) |  |  |  |
| cycle | varchar(10) |  | monthly |  |
| amount | decimal(12,2) |  |  | before tax, with the credit taken off |
| credit | decimal(12,2) |  | 0.00 | unused days of the plan before |
| tax_percent | decimal(5,2) |  | 0.00 |  |
| tax | decimal(12,2) |  | 0.00 |  |
| status | varchar(20) |  | due | due, paid, void |
| period_start | date |  |  |  |
| period_end | date |  |  |  |
| due_on | date |  |  |  |
| paid_at | timestamp | yes |  |  |
| gateway | varchar(20) | yes |  |  |
| gateway_link_id | varchar(255) | yes |  |  |
| gateway_payment_id | varchar(255) | yes |  |  |
| checkout_url | varchar(500) | yes |  |  |

Unique: `number`

## ts_data_subscriptions

The plan an agency is on, with its price and current period.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| plan_id | bigint unsigned |  |  | points to plans. |
| status | varchar(20) |  | trialing | trialing, active, past_due, cancelled |
| cycle | varchar(10) |  | monthly |  |
| amount | decimal(12,2) |  | 0.00 |  |
| gateway | varchar(20) | yes |  |  |
| gateway_id | varchar(255) | yes |  |  |
| current_period_start | timestamp | yes |  |  |
| current_period_end | timestamp | yes |  |  |
| cancel_at_period_end | tinyint(1) |  | 0 |  |

## ts_data_tasks

Things to do, for a lead, a trip or just a person.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| title | varchar(500) |  |  |  |
| note | text | yes |  |  |
| kind | varchar(12) |  | task | task, reminder, personal, or rule when an automation asked for it |
| due_at | timestamp | yes |  |  |
| assigned_to | bigint unsigned | yes |  | points to users. |
| created_by | bigint unsigned | yes |  | points to users. |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| trip_id | bigint unsigned | yes |  | points to ts_data_trips. |
| done_at | timestamp | yes |  |  |
| done_by | bigint unsigned | yes |  | points to users. |
| campaign_id | bigint unsigned | yes |  | points to ts_data_campaigns. Set when a rule asks a person to look at an ad |

## ts_data_team_channel_members

Who is in which room, and how far they have read.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| team_channel_id | bigint unsigned |  |  | points to ts_data_team_channels. |
| user_id | bigint unsigned |  |  | points to users. |
| last_read_at | timestamp | yes |  |  |

Unique: `team_channel_id + user_id`

## ts_data_team_channels

Rooms of the team chat, and direct chats between two people.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| key | varchar(80) |  |  |  |
| name | varchar(255) |  |  |  |
| kind | varchar(8) |  | team | team, direct |
| icon | varchar(30) | yes |  |  |
| created_by | bigint unsigned | yes |  | points to users. |

Unique: `agency_id + key`

## ts_data_team_messages

Messages of the team chat, with approvals and links to leads and tasks.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| team_channel_id | bigint unsigned |  |  | points to ts_data_team_channels. |
| user_id | bigint unsigned | yes |  | points to users. |
| body | text |  |  |  |
| tag | varchar(10) | yes |  | urgent, fyi, approval |
| mentions | json |  | _utf8mb4\'[]\' | Ids of the people named in it |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| task_id | bigint unsigned | yes |  | points to ts_data_tasks. |
| approval | varchar(10) | yes |  | pending, approved, declined |
| approved_by | bigint unsigned | yes |  | points to users. |
| approved_at | timestamp | yes |  |  |

## ts_data_terms_versions

Each published version of the booking terms.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| version | int unsigned |  |  |  |
| lines | json |  |  | The clauses, in order |
| published_by | bigint unsigned | yes |  | points to users. |

Unique: `agency_id + version`

## ts_data_traveller_documents

Passports, visas and other identity papers of a traveller.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| traveller_id | bigint unsigned |  |  | points to ts_data_travellers. |
| type | varchar(20) |  |  |  |
| number | text | yes |  | encrypted |
| number_last4 | varchar(4) | yes |  |  |
| name_on_document | varchar(255) | yes |  |  |
| expires_on | date | yes |  |  |
| status | varchar(12) |  | missing | missing, in_process, received, verified, rejected |
| path | varchar(255) | yes |  |  |
| file_name | varchar(255) | yes |  |  |
| mime | varchar(100) | yes |  |  |
| size | bigint unsigned |  | 0 |  |
| note | varchar(255) | yes |  |  |
| from_traveller | tinyint(1) |  | 0 |  |
| verified_by | bigint unsigned | yes |  | points to users. |
| verified_at | timestamp | yes |  |  |

Unique: `traveller_id + type`

## ts_data_travellers

The people on a trip.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| name | varchar(255) |  |  |  |
| ticket_name | varchar(255) | yes |  |  |
| relation | varchar(40) | yes |  |  |
| born_on | date | yes |  |  |
| gender | varchar(20) | yes |  |  |
| phone | varchar(32) | yes |  |  |
| is_lead | tinyint(1) |  | 0 |  |
| sort | smallint unsigned |  | 0 |  |

## ts_data_trip_files

Tickets, hotel vouchers and supplier papers of a trip.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| trip_item_id | bigint unsigned | yes |  | points to ts_data_trip_items. |
| category | varchar(20) |  | other | ticket, hotel, permit, insurance, supplier, internal, other |
| name | varchar(255) |  |  |  |
| path | varchar(255) |  |  |  |
| mime | varchar(100) | yes |  |  |
| size | bigint unsigned |  | 0 |  |
| for_traveller | tinyint(1) |  | 1 |  |
| uploaded_by | bigint unsigned | yes |  | points to users. |

## ts_data_trip_items

Hotels, cars, flights, permits and the other parts of a trip, with cost and price.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| trip_id | bigint unsigned |  |  | points to ts_data_trips. |
| kind | varchar(20) |  |  | See TripItemKind |
| name | varchar(255) |  |  |  |
| vendor | varchar(255) | yes |  |  |
| vendor_phone | varchar(32) | yes |  |  |
| vendor_email | varchar(255) | yes |  |  |
| reference | varchar(255) | yes |  |  |
| cost | decimal(14,2) |  | 0.00 |  |
| sell | decimal(14,2) |  | 0.00 |  |
| status | varchar(12) |  | pending | pending, requested, confirmed, cancelled |
| details | json |  | _utf8mb4\'{}\' | The fields of its kind, see TripItemKind::fields() |
| note | text | yes |  |  |
| requested_at | timestamp | yes |  |  |
| confirmed_at | timestamp | yes |  |  |
| sort | smallint unsigned |  | 0 |  |

## ts_data_trips

A booking, made when a traveller confirms a plan.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| ref | varchar(40) |  |  |  |
| lead_id | bigint unsigned | yes |  | points to ts_data_leads. |
| customer_id | bigint unsigned |  |  | points to ts_data_customers. |
| itinerary_version_id | bigint unsigned | yes |  | points to ts_data_itinerary_versions. |
| owner_id | bigint unsigned | yes |  | points to users. |
| title | varchar(255) |  |  |  |
| destination | varchar(255) |  |  |  |
| destination_type | varchar(15) |  | domestic | domestic, permit, international |
| starts_on | date |  |  |  |
| ends_on | date |  |  |  |
| adults | smallint unsigned |  | 2 |  |
| children | smallint unsigned |  | 0 |  |
| group_type | varchar(30) | yes |  |  |
| total | decimal(14,2) |  |  |  |
| currency | char(3) |  | INR |  |
| status | varchar(20) |  | awaiting_advance |  |
| wants | json |  | _utf8mb4\'{}\' | What the traveller asked for, such as hotel and vehicle |
| requests | text | yes |  |  |
| document_rules | json |  | _utf8mb4\'{}\' | Which papers are required and which are optional |
| checklist | json |  | _utf8mb4\'{}\' | What the team ticked on the documents page |
| emergency_contacts | json |  | _utf8mb4\'[]\' | Names and numbers on the trip page |
| profit_mode | varchar(10) |  | package | package, items |
| package_cost | decimal(14,2) | yes |  |  |
| package_sell | decimal(14,2) | yes |  |  |
| portal_token | varchar(48) |  |  | Key of the trip page |
| portal_code_hash | varchar(255) | yes |  | The sign-in code of the trip page |
| portal_code_expires_at | timestamp | yes |  |  |
| portal_code_attempts | smallint unsigned |  | 0 |  |
| itinerary_signed_at | timestamp | yes |  |  |
| itinerary_signed_name | varchar(255) | yes |  |  |
| pack_approved_at | timestamp | yes |  |  |
| pack_approved_by | bigint unsigned | yes |  | points to users. |
| pack_sent_at | timestamp | yes |  |  |
| completed_at | timestamp | yes |  |  |
| cancelled_at | timestamp | yes |  |  |
| cancel_reason | varchar(255) | yes |  |  |
| deleted_at | timestamp | yes |  |  |
| collects_tcs | tinyint(1) |  | 0 | New invoices of this trip get TCS on top |
| tcs_note | varchar(200) | yes |  | Why a trip abroad has no TCS |

Unique: `agency_id + ref`, `portal_token`

## ts_data_webhook_events

Raw events from Meta and Razorpay, kept for 30 days.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| provider | varchar(30) |  |  |  |
| event_id | varchar(191) |  |  |  |
| event_type | varchar(80) | yes |  |  |
| payload | json |  |  | The event as it came in |
| status | varchar(20) |  | received | received, processed, ignored, failed |
| error | varchar(500) | yes |  |  |
| processed_at | timestamp | yes |  |  |

Unique: `agency_id + provider + event_id`

## users

People who sign in. Team members belong to one agency, platform admins to none.

| Column | Type | May be empty | Default | Notes |
| --- | --- | --- | --- | --- |
| role_id | bigint unsigned | yes |  | points to ts_data_roles. |
| name | varchar(255) |  |  |  |
| email | varchar(255) |  |  |  |
| phone | varchar(32) | yes |  |  |
| language | varchar(40) | yes |  |  |
| speciality | varchar(255) | yes |  |  |
| photo_path | varchar(255) | yes |  |  |
| email_verified_at | timestamp | yes |  |  |
| password | varchar(255) |  |  |  |
| two_factor_secret | text | yes |  |  |
| two_factor_recovery_codes | text | yes |  |  |
| two_factor_confirmed_at | timestamp | yes |  |  |
| is_platform_admin | tinyint(1) |  | 0 |  |
| is_active | tinyint(1) |  | 1 |  |
| takes_leads | tinyint(1) |  | 1 | New leads may be given to this person |
| last_lead_at | timestamp | yes |  | Keeps the turns fair when leads are shared out |
| rights | json | yes |  | own rights, empty when the person follows the role |
| preferences | json |  | _utf8mb4\'{}\' | Own choices, such as the look of a list |
| last_seen_at | timestamp | yes |  |  |
| remember_token | varchar(100) | yes |  |  |

Unique: `email`
