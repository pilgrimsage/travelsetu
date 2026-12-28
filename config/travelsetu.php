<?php

/*
|--------------------------------------------------------------------------
| TravelSetu product rules
|--------------------------------------------------------------------------
|
| Every default a new agency starts with lives here: plans, role rights,
| automations, booking hours, payment terms. An agency can change most of
| them in Settings. Its own values are stored in agencies.settings and are
| merged over "defaults" by Agency::setting().
|
*/

return [

    'trial_days' => (int) env('TRAVELSETU_TRIAL_DAYS', 14),

    // A trial opens every feature. Only the team has a limit, so nobody can use
    // a free account to send invitations to strangers.
    'trial_limits' => ['team_members' => 10],

    // Days an agency keeps working after a failed renewal.
    'grace_days' => 7,

    // New owners must confirm their email before they can use the app.
    'verify_email' => match (env('TRAVELSETU_MAIL_MODE')) {
        'production' => true,
        'testing', 'skip' => ! (bool) env('TRAVELSETU_SKIP_EMAIL_VERIFICATION', false),
        default => (bool) env('TRAVELSETU_VERIFY_EMAIL', true),
    },

    'private_disk' => env('TRAVELSETU_PRIVATE_DISK', 'local'),

    // Lets the team play the traveller's side, and shows the code of a trip page
    // on the page itself. Never on in production, whatever .env says.
    'sandbox_tools' => env('APP_ENV', 'production') !== 'production' && (bool) env('TRAVELSETU_SANDBOX_TOOLS', false),

    // Mail servers on your own machine or network, without a real certificate.
    // Never on in production, where agencies type these names in themselves.
    'allow_private_hosts' => env('APP_ENV', 'production') !== 'production' && (bool) env('TRAVELSETU_ALLOW_PRIVATE_HOSTS', false),

    // Pages with your own legal texts. The sign-up page and the front page link to them.
    'legal' => [
        'terms' => env('TRAVELSETU_TERMS_URL'),
        'privacy' => env('TRAVELSETU_PRIVACY_URL'),
    ],

    'billing' => [
        'driver' => match (env('TRAVELSETU_BILLING_MODE', env('TRAVELSETU_BILLING_DRIVER', 'sandbox'))) {
            'sandbox', 'testing' => 'sandbox',
            'razorpay', 'production' => 'razorpay',
            'skip' => 'skip',
            default => throw new InvalidArgumentException('Invalid TRAVELSETU_BILLING_MODE. Use testing, production or skip.'),
        },
        // GST on the plans, 18 in India once your company is registered. 0 adds nothing.
        'tax_percent' => (float) env('TRAVELSETU_TAX_PERCENT', 0),
        // Printed on the bills agencies get from us.
        'seller' => [
            'name' => env('TRAVELSETU_COMPANY_NAME', 'TravelSetu'),
            'address' => env('TRAVELSETU_COMPANY_ADDRESS'),
            'gstin' => env('TRAVELSETU_COMPANY_GSTIN'),
            'email' => env('TRAVELSETU_COMPANY_EMAIL'),
        ],
        'razorpay' => [
            'key' => env('TRAVELSETU_RAZORPAY_KEY'),
            'secret' => env('TRAVELSETU_RAZORPAY_SECRET'),
            'webhook_secret' => env('TRAVELSETU_RAZORPAY_WEBHOOK_SECRET'),
        ],
    ],

    'meta' => [
        'graph_version' => env('META_GRAPH_VERSION', 'v27.0'),
        'app_secret' => env('META_APP_SECRET'),
        'verify_token' => env('META_VERIFY_TOKEN'),
    ],

    // Google retires each version of its Ads API after about a year.
    'google' => ['ads_version' => env('GOOGLE_ADS_VERSION', 'v26')],

    /*
    |--------------------------------------------------------------------------
    | Plans
    |--------------------------------------------------------------------------
    | Seeded into the plans table by PlanSeeder. After that the table is the
    | source of truth and platform admins edit it. null = no limit.
    */
    'plans' => [
        [
            'code' => 'starter',
            'name' => 'Starter',
            'tagline' => 'For one person selling trips on WhatsApp.',
            'price_monthly' => 1999,
            'price_yearly' => 19990,
            'highlights' => ['WhatsApp and email', 'AI drafts, you approve', '3 itinerary templates of your own', 'Appointment booking'],
            'features' => ['channel.whatsapp', 'channel.email', 'ai.draft', 'appointments'],
            'limits' => ['team_members' => 2, 'itinerary_templates' => 3, 'ai_replies' => 1000],
        ],
        [
            'code' => 'growth',
            'name' => 'Growth',
            'tagline' => 'For a small team running ads and trips every week.',
            'price_monthly' => 4999,
            'price_yearly' => 49990,
            'highlights' => ['All four chat channels', 'AI replies on its own, in English and Hinglish', 'Ad automation and lead sync', 'Supplier and document tracking', 'Razorpay links and GST invoices', '5 team members'],
            'features' => ['channel.whatsapp', 'channel.email', 'channel.instagram', 'channel.facebook', 'ai.draft', 'ai.auto', 'appointments', 'ads.automation', 'suppliers', 'documents', 'payments.gateway', 'payments.gst', 'aftersales', 'calls.ai'],
            'limits' => ['team_members' => 5, 'itinerary_templates' => 25, 'ai_replies' => 10000],
        ],
        [
            'code' => 'scale',
            'name' => 'Scale',
            'tagline' => 'For agencies with several desks and a big ad budget.',
            'price_monthly' => 9999,
            'price_yearly' => 99990,
            'highlights' => ['Everything in Growth', 'Unlimited templates and team', 'Automatic ad budget shifting', 'Custom reports and profit & loss', 'White label documents', 'Priority support'],
            'features' => ['channel.whatsapp', 'channel.email', 'channel.instagram', 'channel.facebook', 'ai.draft', 'ai.auto', 'appointments', 'ads.automation', 'ads.budget_shift', 'suppliers', 'documents', 'payments.gateway', 'payments.gst', 'aftersales', 'calls.ai', 'reports.advanced', 'white_label', 'support.priority'],
            'limits' => ['team_members' => null, 'itinerary_templates' => null, 'ai_replies' => null],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Paid features
    |--------------------------------------------------------------------------
    | What a plan can switch on. Platform admins tick these in Plans, routes
    | check them with the "feature" middleware and services with
    | Agency::allows(). Everything is open during a trial.
    */
    'features' => [
        'channel.whatsapp' => 'WhatsApp',
        'channel.email' => 'Email',
        'channel.instagram' => 'Instagram messages',
        'channel.facebook' => 'Facebook Messenger',
        'ai.draft' => 'AI drafts a person approves',
        'ai.auto' => 'AI replies on its own',
        'appointments' => 'Booking page and appointments',
        'ads.automation' => 'Ad rules and lead sync',
        'ads.budget_shift' => 'Automatic ad budget shifting',
        'suppliers' => 'Asking suppliers for rooms and cars',
        'documents' => 'Traveller documents and trip packs',
        'payments.gateway' => 'Online payment links',
        'payments.gst' => 'GST invoices',
        'aftersales' => 'After-sales messages',
        'calls.ai' => 'AI phone calls',
        'reports.advanced' => 'Custom reports and profit',
        'white_label' => 'Pages and papers without our name',
        'support.priority' => 'Priority support',
    ],

    'limits' => [
        'team_members' => 'Team members',
        'itinerary_templates' => 'Itinerary templates of your own',
        'ai_replies' => 'AI replies a month',
    ],

    /*
    |--------------------------------------------------------------------------
    | Role rights
    |--------------------------------------------------------------------------
    | 0 no access, 1 viewer, 2 maker (create and edit), 3 checker (approve and
    | delete). Keys are the values of App\Enums\Page.
    */
    'roles' => [
        'owner' => ['name' => 'Owner', 'rights' => '*'],
        'manager' => ['name' => 'Manager', 'rights' => [
            'marketing' => 2, 'leads' => 3, 'inbox' => 2, 'pipeline' => 3, 'calendar' => 2, 'itineraries' => 2,
            'bookings' => 3, 'documents' => 2, 'payments' => 2, 'customers' => 2, 'aftersales' => 2, 'feedback' => 2,
            'funnel' => 1, 'calls' => 2, 'spend' => 1, 'reports' => 1, 'teamspace' => 2, 'dashboard' => 1, 'settings' => 1,
        ]],
        'team_leader' => ['name' => 'Team Leader', 'rights' => [
            'marketing' => 1, 'leads' => 2, 'inbox' => 2, 'pipeline' => 2, 'calendar' => 2, 'itineraries' => 2,
            'bookings' => 2, 'documents' => 2, 'payments' => 1, 'customers' => 2, 'aftersales' => 1, 'feedback' => 1,
            'funnel' => 1, 'calls' => 2, 'spend' => 0, 'reports' => 1, 'teamspace' => 2, 'dashboard' => 1, 'settings' => 0,
        ]],
        'sales_agent' => ['name' => 'Sales Agent', 'rights' => [
            'marketing' => 0, 'leads' => 2, 'inbox' => 2, 'pipeline' => 2, 'calendar' => 2, 'itineraries' => 2,
            'bookings' => 2, 'documents' => 2, 'payments' => 1, 'customers' => 2, 'aftersales' => 1, 'feedback' => 1,
            'funnel' => 0, 'calls' => 2, 'spend' => 0, 'reports' => 0, 'teamspace' => 2, 'dashboard' => 1, 'settings' => 0,
        ]],
        'marketing' => ['name' => 'Marketing', 'rights' => [
            'marketing' => 3, 'leads' => 1, 'inbox' => 1, 'pipeline' => 0, 'calendar' => 1, 'itineraries' => 0,
            'bookings' => 0, 'documents' => 0, 'payments' => 0, 'customers' => 1, 'aftersales' => 2, 'feedback' => 2,
            'funnel' => 1, 'calls' => 0, 'spend' => 1, 'reports' => 1, 'teamspace' => 2, 'dashboard' => 1, 'settings' => 0,
        ]],
        'accounts' => ['name' => 'Accounts', 'rights' => [
            'marketing' => 0, 'leads' => 0, 'inbox' => 0, 'pipeline' => 0, 'calendar' => 1, 'itineraries' => 0,
            'bookings' => 1, 'documents' => 1, 'payments' => 3, 'customers' => 1, 'aftersales' => 0, 'feedback' => 0,
            'funnel' => 0, 'calls' => 0, 'spend' => 1, 'reports' => 1, 'teamspace' => 2, 'dashboard' => 1, 'settings' => 0,
        ]],
    ],

    /*
    |--------------------------------------------------------------------------
    | Follow-up ladder
    |--------------------------------------------------------------------------
    | Runs from the last message we sent while the traveller stays quiet. The
    | last rung is never automatic: AI may book the slot, a person dials.
    */
    'ladder' => [
        ['key' => 'first', 'after_hours' => 7, 'mode' => 'auto', 'label' => 'Automatic reminder', 'message' => 'Hi {name}, just checking in on your {dest} trip. Did you get a chance to look at my last message? Happy to change anything.'],
        ['key' => 'second', 'after_hours' => 24, 'mode' => 'auto', 'label' => 'Second reminder', 'message' => '{name}, I am keeping your {dest} dates in mind. Tell me what would make the plan right for you and I will rework it today.'],
        ['key' => 'third', 'after_hours' => 72, 'mode' => 'auto', 'label' => 'Third nudge', 'message' => 'Hi {name}, rates for {dest} move with the season. Shall I hold the current plan for you for two more days?'],
        ['key' => 'final', 'after_hours' => 168, 'mode' => 'auto', 'label' => 'Final automatic message', 'message' => '{name}, I will not keep messaging. Whenever you are ready to plan {dest}, reply here and I will pick it up from where we left it.'],
        ['key' => 'call', 'after_hours' => 192, 'mode' => 'manual', 'label' => 'Agent call', 'message' => null],
    ],

    'lead_score' => [
        'budget' => 20, 'travel_date' => 20, 'group_size' => 15, 'hotel_category' => 10,
        'phone' => 15, 'fast_reply' => 10, 'complete' => 10,
        'fast_reply_minutes' => 120, 'hot' => 75, 'warm' => 45,
    ],

    'documents' => [
        // Passport must stay valid this many days after departure.
        'passport_validity_days' => 183,
        // A visa that is not issued blocks the pack this close to departure.
        'visa_stop_days' => 30,
        'domestic' => ['required' => ['aadhaar', 'photo'], 'optional' => ['pan', 'voter_id']],
        'permit' => ['required' => ['voter_id', 'photo'], 'optional' => ['passport', 'aadhaar']],
        'international' => ['required' => ['passport', 'photo', 'visa'], 'optional' => ['aadhaar', 'pan']],
    ],

    /*
    |--------------------------------------------------------------------------
    | Defaults an agency can change in Settings
    |--------------------------------------------------------------------------
    */
    'defaults' => [
        'booking' => [
            'working_days' => [1, 2, 3, 4, 5, 6],
            'opens_at' => '10:00', 'closes_at' => '19:00',
            'lunch_from' => '13:30', 'lunch_to' => '14:15',
            'slot_minutes' => 30, 'gap_minutes' => 10,
            'earliest_hours' => 2, 'latest_days' => 30,
            'meeting_types' => ['whatsapp_call', 'video_call', 'office_visit'],
            'reminder_hours' => [24, 1],
            'closed_dates' => [],
        ],
        'leads' => [
            // round_robin, last_replied or person (then routing_user_id says who).
            'routing' => 'round_robin',
            'routing_user_id' => null,
            // First message to someone who filled in a form. null waits for a person.
            'reply_within_seconds' => 30,
            'opening_message' => 'Hi {name}, thank you for asking about {package}. May I know your travel dates, how many people are going and your budget per person?',
            'high_value_amount' => 200000,
            // Meta and Google show this link in every lead form.
            'privacy_url' => '',
        ],
        'itinerary' => [
            'mode' => 'personalised',
            'who_can_save_master' => 'admins',
            'default_design' => 'journal',
            'quote_valid_days' => 7,
            'categories' => ['Walk-in', 'Retail', 'B2B'],
            'footer' => 'Prices are per person and depend on availability at the time of booking.',
        ],
        'payments' => [
            'advance_percent' => 30,
            'balance_due_days' => 30,
            'reminder_days' => [7, 3],
            'invoice_prefix' => 'TS',
            'voucher_prefix' => 'V',
            'proforma_prefix' => 'PI',
            'invoice_terms' => '30% advance to confirm. Balance 30 days before departure.',
        ],
        'tax' => [
            'enabled' => true,
            'gst_percent' => 5,
            'sac' => '9985',
            'prices_include_tax' => true,
        ],
        // Income tax an Indian agency collects on trips abroad, see app/Services/Payments/Tcs.php.
        // The rates are those of April 2026. Each agency switches it on itself.
        'tcs' => [
            'enabled' => false,
            'percent' => 2,
            'percent_without_pan' => 5,
            'on_price_with_gst' => true,
        ],
        'paper' => ['look' => 'classic', 'accent' => '#0F5140', 'show_logo' => true, 'signature' => '', 'footer' => 'Thank you for travelling with us.'],
        'ai' => [
            'tone' => 'Warm, short and clear. Answer in the language the traveller uses.',
            'monthly_budget' => null,
        ],
        // Added below every email to a traveller.
        'email' => ['signature' => ''],
        // Recordings and transcripts are deleted after this many days. The summary stays.
        'calls' => ['keep_days' => 90, 'consent_line' => 'This call is recorded for quality and training. Is that okay?'],
        // friend_gift finishes the sentence "When they book, you both get …". Empty: nothing is promised.
        'aftersales' => ['max_per_month' => 1, 'friend_gift' => ''],
        'review_link' => '',
    ],

    'terms' => [
        'The advance confirms your booking. It is not refundable once hotels and permits are booked.',
        'The balance must be paid before the due date shown on your invoice. If it is late, bookings may be released.',
        'Cancellation charges depend on the hotel, airline and permit rules that apply on the day you cancel.',
        'Names on tickets must match the passport or ID exactly. Correction charges are paid by the traveller.',
        'We are not responsible for delays or changes caused by weather, strikes, road closures or government orders.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Automations every agency gets
    |--------------------------------------------------------------------------
    | "key" is what the code asks for, and "feature" the paid feature it needs.
    */
    'automations' => [
        ['area' => 'crm', 'group' => 'Enquiry', 'key' => 'first_reply', 'enabled' => true, 'when' => 'A message arrives on any channel', 'then' => 'AI replies within 30 seconds and starts collecting trip details'],
        ['area' => 'crm', 'group' => 'Enquiry', 'key' => 'offer_call', 'enabled' => true, 'when' => 'The trip is complex or over {amount|money}', 'then' => 'AI offers three free call slots from your calendar', 'config' => ['amount' => 200000]],
        ['area' => 'crm', 'group' => 'Enquiry', 'key' => 'follow_up_ladder', 'enabled' => true, 'when' => 'A traveller goes quiet after your message', 'then' => 'Reminders go out at 7 hours, 1 day, 3 days and 7 days, then a person calls'],
        ['area' => 'crm', 'group' => 'Appointment', 'key' => 'appointment_reminder', 'enabled' => true, 'when' => '{reminder_hours} before an appointment', 'then' => 'Reminder goes to the traveller with a reschedule link'],
        ['area' => 'crm', 'group' => 'Quote', 'key' => 'quote_unopened', 'enabled' => true, 'when' => 'A quote sits unopened for {hours} hours', 'then' => 'AI sends one gentle nudge, then tells you', 'config' => ['hours' => 48]],
        ['area' => 'crm', 'group' => 'Payment', 'key' => 'advance_link', 'enabled' => true, 'when' => 'A traveller confirms the booking', 'then' => 'The advance payment link goes out on their own channel'],
        ['area' => 'crm', 'group' => 'Payment', 'key' => 'advance_receipt', 'enabled' => true, 'when' => 'Advance payment clears', 'then' => 'Voucher and receipt send automatically'],
        ['area' => 'crm', 'group' => 'Payment', 'key' => 'balance_reminder', 'enabled' => true, 'when' => '{reminder_days} before a payment is due', 'then' => 'Payment reminder goes out with the link'],
        ['area' => 'crm', 'group' => 'Trip', 'key' => 'supplier_alert', 'feature' => 'suppliers', 'enabled' => true, 'when' => '{days} days before departure with a supplier unconfirmed', 'then' => 'You get an alert naming the missing supplier', 'config' => ['days' => 21]],
        ['area' => 'crm', 'group' => 'Trip', 'key' => 'document_request', 'feature' => 'documents', 'enabled' => true, 'when' => '{days} days before departure with documents missing', 'then' => 'The traveller gets one message listing what is missing', 'config' => ['days' => 15]],
        ['area' => 'crm', 'group' => 'Trip', 'key' => 'pack_approval', 'feature' => 'documents', 'enabled' => true, 'when' => '{days} days before departure', 'then' => 'You are asked to approve the final document pack', 'config' => ['days' => 3]],
        ['area' => 'crm', 'group' => 'Trip', 'key' => 'departure_wish', 'enabled' => false, 'when' => 'The morning of departure', 'then' => 'Good luck message with emergency contacts'],
        ['area' => 'crm', 'group' => 'Feedback', 'key' => 'review_request', 'enabled' => true, 'when' => '{days} days after the traveller returns', 'then' => 'Review request with your review link', 'config' => ['days' => 2]],
        ['area' => 'crm', 'group' => 'Feedback', 'key' => 'low_rating_private', 'enabled' => true, 'when' => 'A review comes in under 3 stars', 'then' => 'Nothing is published. It comes straight to you'],

        ['area' => 'marketing', 'group' => 'Ads', 'key' => 'pause_costly', 'feature' => 'ads.automation', 'enabled' => true, 'when' => 'Cost per lead goes above {cost_per_lead|money} over {days} days', 'then' => 'Pause that campaign and tell the owner why', 'config' => ['cost_per_lead' => 800, 'days' => 7, 'min_leads' => 3]],
        ['area' => 'marketing', 'group' => 'Ads', 'key' => 'ad_lead_reply', 'feature' => 'ads.automation', 'enabled' => true, 'when' => 'A lead arrives from any ad', 'then' => 'Create the enquiry, reply within 30 seconds and assign an agent'],
        ['area' => 'marketing', 'group' => 'Ads', 'key' => 'retarget_quiet', 'feature' => 'ads.automation', 'enabled' => true, 'when' => 'A lead goes quiet for {days} days', 'then' => 'Add them to the retargeting list, so your offer ad reaches them', 'config' => ['days' => 7]],
        ['area' => 'marketing', 'group' => 'Ads', 'key' => 'raise_winner', 'feature' => 'ads.budget_shift', 'enabled' => true, 'when' => 'A campaign books {bookings} times in {days} days', 'then' => 'Raise that campaign budget by {percent}%, never above {max_daily|money} a day', 'config' => ['bookings' => 5, 'days' => 14, 'percent' => 20, 'max_daily' => 3000]],
        ['area' => 'marketing', 'group' => 'Ads', 'key' => 'repeat_audience', 'feature' => 'ads.automation', 'enabled' => false, 'when' => 'A traveller comes home from a trip', 'then' => 'Move them to the repeat traveller list after {days} days', 'config' => ['days' => 30]],
        ['area' => 'marketing', 'group' => 'Ads', 'key' => 'pause_no_booking', 'feature' => 'ads.automation', 'enabled' => false, 'when' => 'A campaign spends {spend|money} with no bookings', 'then' => 'Pause it and suggest a new audience', 'config' => ['spend' => 10000]],
    ],

    /*
    |--------------------------------------------------------------------------
    | After-sales rules every agency gets
    |--------------------------------------------------------------------------
    */
    'aftersales_rules' => [
        ['key' => 'welcome_home', 'name' => 'Welcome home', 'segment' => 'just_back', 'channel' => 'whatsapp', 'enabled' => true, 'trigger' => ['kind' => 'after_trip', 'days' => 1], 'message' => 'Welcome home, {name}! It was lovely planning {dest} for you. How was it?'],
        ['key' => 'review_request', 'name' => 'Second review request', 'segment' => 'review_pending', 'channel' => 'email', 'enabled' => true, 'trigger' => ['kind' => 'after_trip', 'days' => 7], 'message' => '{name}, if {dest} made you smile, would you leave us a short review? It helps a small agency like ours a lot.'],
        ['key' => 'birthday', 'name' => 'Birthday wish', 'segment' => 'occasions', 'channel' => 'whatsapp', 'enabled' => true, 'trigger' => ['kind' => 'on_day', 'occasion' => 'birthday'], 'message' => 'Happy birthday {name}! May this year bring you the trip you keep dreaming about.'],
        ['key' => 'anniversary', 'name' => 'Anniversary wish', 'segment' => 'occasions', 'channel' => 'whatsapp', 'enabled' => false, 'trigger' => ['kind' => 'on_day', 'occasion' => 'anniversary'], 'message' => 'Happy anniversary {name}! Ready for another holiday together? We have a quiet place in mind.'],
        ['key' => 'quiet_12', 'name' => 'First win-back message', 'segment' => 'quiet_12', 'channel' => 'whatsapp', 'enabled' => true, 'trigger' => ['kind' => 'quiet', 'months' => 12], 'message' => 'Hello {name}, it has been a year since {dest}. Where are we going next? I have kept a few dates open.'],
        ['key' => 'quiet_18', 'name' => 'Second win-back message', 'segment' => 'quiet_18', 'channel' => 'email', 'enabled' => false, 'trigger' => ['kind' => 'quiet', 'months' => 18], 'message' => '{name}, we miss planning your trips. Tell me where you would like to go next and I will send you a plan.'],
    ],

    'ai_services' => [
        ['key' => 'chat', 'label' => 'AI replies and drafts', 'use' => 'Drafts every reply in the inbox from your approved prices', 'vendor' => 'anthropic', 'model' => 'claude-opus-5-6', 'rate' => 0.80, 'unit' => 'reply'],
        ['key' => 'summary', 'label' => 'Call and chat summaries', 'use' => 'Turns each call or chat into mood, intent and objection', 'vendor' => 'anthropic', 'model' => 'claude-opus-5-6', 'rate' => 1.20, 'unit' => 'summary'],
        ['key' => 'voice', 'label' => 'AI voice calls', 'use' => 'Speaks to the traveller and records the whole call', 'vendor' => 'sandbox', 'model' => 'sandbox-voice', 'rate' => 3.50, 'unit' => 'minute'],
        ['key' => 'whatsapp', 'label' => 'WhatsApp templates', 'use' => 'Every template message sent outside the 24-hour window', 'vendor' => 'meta', 'model' => 'business-api', 'rate' => 0.88, 'unit' => 'message'],
    ],

    'team_channels' => [
        ['key' => 'sales', 'name' => 'Sales', 'icon' => 'users'],
        ['key' => 'operations', 'name' => 'Operations', 'icon' => 'briefcase'],
        ['key' => 'marketing', 'name' => 'Marketing', 'icon' => 'speakerphone'],
        ['key' => 'accounts', 'name' => 'Accounts', 'icon' => 'currency-rupee'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Connections shown in Settings
    |--------------------------------------------------------------------------
    | "secret" fields are encrypted and are never sent back to the browser.
    | "optional" fields may stay empty.
    */
    'integrations' => [
        'whatsapp' => ['name' => 'WhatsApp', 'category' => 'channel', 'icon' => 'whatsapp', 'live' => true, 'fields' => ['phone_number_id' => ['label' => 'Phone number ID'], 'business_account_id' => ['label' => 'Business account ID'], 'access_token' => ['label' => 'Access token', 'secret' => true], 'app_secret' => ['label' => 'App secret', 'secret' => true]]],
        'facebook' => ['name' => 'Facebook Messenger', 'category' => 'channel', 'icon' => 'facebook', 'live' => true, 'fields' => ['page_id' => ['label' => 'Page ID'], 'access_token' => ['label' => 'Page token', 'secret' => true], 'app_secret' => ['label' => 'App secret', 'secret' => true]]],
        'instagram' => ['name' => 'Instagram', 'category' => 'channel', 'icon' => 'instagram', 'live' => true, 'fields' => ['account_id' => ['label' => 'Business account ID'], 'access_token' => ['label' => 'Page token', 'secret' => true], 'app_secret' => ['label' => 'App secret', 'secret' => true]]],
        'email' => ['name' => 'Email', 'category' => 'channel', 'icon' => 'mail', 'live' => true, 'fields' => [
            'from_address' => ['label' => 'From address'], 'smtp_host' => ['label' => 'SMTP host'], 'smtp_port' => ['label' => 'SMTP port'], 'smtp_username' => ['label' => 'SMTP username'], 'smtp_password' => ['label' => 'SMTP password', 'secret' => true],
            'imap_host' => ['label' => 'IMAP host', 'optional' => true, 'hint' => 'Fill this in to see answers in the inbox too.'], 'imap_port' => ['label' => 'IMAP port', 'optional' => true, 'hint' => 'Leave empty for 993, the usual one.'],
            'imap_username' => ['label' => 'IMAP username', 'optional' => true, 'hint' => 'Only when it is not the SMTP username.'], 'imap_password' => ['label' => 'IMAP password', 'secret' => true, 'optional' => true, 'hint' => 'Only when it is not the SMTP password.'],
        ]],
        'razorpay' => ['name' => 'Razorpay', 'category' => 'payment', 'icon' => 'card', 'live' => true, 'feature' => 'payments.gateway', 'fields' => ['key_id' => ['label' => 'Key ID'], 'key_secret' => ['label' => 'Key secret', 'secret' => true], 'webhook_secret' => ['label' => 'Webhook secret', 'secret' => true]]],
        'meta_ads' => ['name' => 'Meta Ads (Facebook and Instagram)', 'category' => 'ads', 'icon' => 'meta', 'live' => true, 'feature' => 'ads.automation', 'fields' => [
            'ad_account_id' => ['label' => 'Ad account ID', 'hint' => 'Numbers only, without act_ in front.'], 'page_id' => ['label' => 'Page ID'],
            'access_token' => ['label' => 'System user token', 'secret' => true], 'app_secret' => ['label' => 'App secret', 'secret' => true],
            'instagram_id' => ['label' => 'Instagram account ID', 'optional' => true, 'hint' => 'Without it, ads on Instagram carry the name of your page.'],
            'dataset_id' => ['label' => 'Dataset ID', 'optional' => true, 'hint' => 'Fill this in to tell Meta which leads booked. It then looks for more people like them.'],
        ]],
        'google_ads' => ['name' => 'Google Ads', 'category' => 'ads', 'icon' => 'google', 'live' => true, 'feature' => 'ads.automation', 'fields' => [
            'customer_id' => ['label' => 'Customer ID', 'hint' => 'The 10 digits at the top right in Google Ads.'],
            'service_account' => ['label' => 'Service account key', 'secret' => true, 'file' => true],
            'manager_id' => ['label' => 'Manager account ID', 'optional' => true, 'hint' => 'Only when the service account was added to a manager account.'],
            'conversion_action' => ['label' => 'Conversion action ID', 'optional' => true, 'hint' => 'Fill this in to tell Google which clicks booked.'],
        ]],
        'google_business' => ['name' => 'Google Business Profile', 'category' => 'ads', 'icon' => 'pin', 'live' => false, 'fields' => ['location_id' => ['label' => 'Location ID']]],
        'website_form' => ['name' => 'Website enquiry form', 'category' => 'ads', 'icon' => 'world', 'live' => true, 'fields' => ['site' => ['label' => 'Website address']]],
        'tiktok' => ['name' => 'TikTok', 'category' => 'marketing', 'icon' => 'tiktok', 'live' => false, 'fields' => ['advertiser_id' => ['label' => 'Advertiser ID'], 'access_token' => ['label' => 'Access token', 'secret' => true]]],
        'youtube' => ['name' => 'YouTube', 'category' => 'marketing', 'icon' => 'youtube', 'live' => false, 'fields' => ['channel_id' => ['label' => 'Channel ID'], 'api_key' => ['label' => 'API key', 'secret' => true]]],
        'linkedin' => ['name' => 'LinkedIn', 'category' => 'marketing', 'icon' => 'linkedin', 'live' => false, 'fields' => ['ad_account_id' => ['label' => 'Ad account ID'], 'access_token' => ['label' => 'Access token', 'secret' => true]]],
        'x' => ['name' => 'X (Twitter)', 'category' => 'marketing', 'icon' => 'x-brand', 'live' => false, 'fields' => ['ads_account_id' => ['label' => 'Ads account ID'], 'api_key' => ['label' => 'API key', 'secret' => true]]],
        'snapchat' => ['name' => 'Snapchat', 'category' => 'marketing', 'icon' => 'ghost', 'live' => false, 'fields' => ['organisation_id' => ['label' => 'Organisation ID'], 'access_token' => ['label' => 'Access token', 'secret' => true]]],
        'pinterest' => ['name' => 'Pinterest', 'category' => 'marketing', 'icon' => 'pinterest', 'live' => false, 'fields' => ['ad_account_id' => ['label' => 'Ad account ID'], 'access_token' => ['label' => 'Access token', 'secret' => true]]],
    ],
];
