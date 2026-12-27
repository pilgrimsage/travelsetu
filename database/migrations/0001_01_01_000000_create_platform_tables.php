<?php

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->comment('What TravelSetu sells: prices, features and limits. Edited in the platform admin.');
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->decimal('price_monthly', 12, 2);
            $table->decimal('price_yearly', 12, 2)->nullable();
            $table->char('currency', 3)->default('INR');
            $table->jsonb('highlights')->default(new Expression("('[]')"))->comment('Lines on the price page');
            $table->jsonb('features')->default(new Expression("('[]')"))->comment('Keys of travelsetu.features');
            $table->jsonb('limits')->default(new Expression("('{}')"))->comment('Keys of travelsetu.limits, null means no limit');
            $table->boolean('is_public')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('agencies', function (Blueprint $table) {
            $table->comment('One travel agency. Holds its settings, digital card, trial and state.');
            $table->id();
            $table->string('name');
            $table->string('slug')->unique()->comment('In the address of the digital card');
            $table->string('prefix', 8)->comment('Start of the lead and trip numbers');
            $table->foreignId('plan_id')->constrained();
            $table->string('status', 20)->default('trial')->index()->comment('trial, active, past_due, suspended, cancelled');
            $table->timestamp('trial_ends_at')->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->char('currency', 3)->default('INR');
            $table->char('country', 2)->default('IN');

            // Business details used on papers and the digital card.
            $table->string('tagline')->nullable();
            $table->string('website')->nullable();
            $table->string('support_email')->nullable();
            $table->string('support_phone', 32)->nullable();
            $table->string('address_line')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->string('business_type')->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('udyam', 40)->nullable();
            $table->string('iata', 40)->nullable();
            $table->string('iato', 40)->nullable();
            $table->string('taai', 40)->nullable();
            $table->string('logo_path')->nullable();

            $table->jsonb('settings')->default(new Expression("('{}')"))->comment('Only what differs from travelsetu.defaults, read with Agency::setting()');
            $table->jsonb('card')->default(new Expression("('{}')"))->comment('What the digital card shows');
            $table->string('form_key', 40)->unique()->comment('Key of the enquiry form and the booking page');
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_by', 20)->nullable()->comment('billing, platform');
            $table->string('suspended_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->comment('A job in the agency and its rights on each page, 0 to 3.');
            $table->id();
            $table->agency();
            $table->string('key', 40);
            $table->string('name');
            $table->jsonb('rights')->default(new Expression("('{}')"))->comment('Page and level: 0 none, 1 viewer, 2 maker, 3 checker');
            $table->boolean('is_system')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['agency_id', 'key']);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->comment('People who sign in. Team members belong to one agency, platform admins to none.');
            $table->id();
            $table->foreignId('agency_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 32)->nullable();
            $table->string('language', 40)->nullable();
            $table->string('speciality')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->boolean('is_platform_admin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('takes_leads')->default(true)->comment('New leads may be given to this person');
            $table->timestamp('last_lead_at')->nullable()->comment('Keeps the turns fair when leads are shared out');
            $table->jsonb('rights')->nullable()->comment('own rights, empty when the person follows the role');
            $table->jsonb('preferences')->default(new Expression("('{}')"))->comment('Own choices, such as the look of a list');
            $table->timestamp('last_seen_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::table('agencies', function (Blueprint $table) {
            $table->foreign('owner_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->comment('Laravel: open requests for a new password.');
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->comment('Laravel: who is signed in, and where.');
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->comment('Invitations to join the team. The link works once, for 7 days.');
            $table->id();
            $table->agency();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('email');
            $table->jsonb('rights')->nullable()->comment('Own rights, empty when the person follows the role');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->comment('The plan an agency is on, with its price and current period.');
            $table->id();
            $table->agency();
            $table->foreignId('plan_id')->constrained();
            $table->string('status', 20)->default('trialing')->comment('trialing, active, past_due, cancelled');
            $table->string('cycle', 10)->default('monthly');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_id')->nullable()->index();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamps();
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->comment('Bills from TravelSetu to an agency.');
            $table->id();
            $table->agency();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('number', 40)->unique();
            $table->string('cycle', 10)->default('monthly');
            $table->decimal('amount', 12, 2)->comment('before tax, with the credit taken off');
            $table->decimal('credit', 12, 2)->default(0)->comment('unused days of the plan before');
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->string('status', 20)->default('due')->comment('due, paid, void');
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_on');
            $table->timestamp('paid_at')->nullable();
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_link_id')->nullable()->index();
            $table->string('gateway_payment_id')->nullable();
            $table->string('checkout_url', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('integrations', function (Blueprint $table) {
            $table->comment('One outside service of an agency, with its encrypted keys and its own webhook address.');
            $table->id();
            $table->agency();
            $table->string('provider', 40);
            $table->string('category', 20);
            $table->string('status', 20)->default('disconnected')->comment('disconnected, sandbox, connected, error');
            $table->text('credentials')->nullable()->comment('encrypted');
            $table->jsonb('config')->default(new Expression("('{}')"))->comment('Switches and positions that are not secret, such as auto_reply');
            $table->string('webhook_key', 48)->unique()->comment('Part of the webhook address');
            $table->timestamp('checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'provider']);
        });

        Schema::create('ai_services', function (Blueprint $table) {
            $table->comment('Which AI vendor and model an agency uses for each kind of work, and what it costs.');
            $table->id();
            $table->agency();
            $table->string('key', 20);
            $table->string('label');
            $table->string('use')->nullable();
            $table->string('vendor', 30);
            $table->string('model', 80);
            $table->text('api_key')->nullable()->comment('encrypted');
            $table->decimal('rate', 10, 4)->default(0)->comment('Price for one unit, for the spend page');
            $table->string('unit', 20);
            $table->boolean('enabled')->default(true);
            $table->timestamp('checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'key']);
        });

        Schema::create('ai_usages', function (Blueprint $table) {
            $table->comment('One row for each AI answer, with its tokens and cost.');
            $table->id();
            $table->agency();
            $table->string('service', 20);
            $table->string('purpose', 40);
            $table->string('vendor', 30);
            $table->string('model', 80);
            $table->unsignedBigInteger('lead_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('units', 10, 2)->default(1);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 12, 4)->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['agency_id', 'created_at']);
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->comment('The switches for automatic work, with their settings.');
            $table->id();
            $table->agency();
            $table->string('area', 20)->comment('crm, marketing');
            $table->string('group', 40);
            $table->string('key', 40)->comment('The name the code asks for');
            $table->string('when_text');
            $table->string('then_text');
            $table->boolean('enabled')->default(true);
            $table->jsonb('config')->default(new Expression("('{}')"))->comment('Numbers of the rule, such as days or an amount');
            $table->unsignedInteger('runs')->default(0);
            $table->timestamp('last_run_at')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['agency_id', 'key']);
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->comment('What an automation did. The unique key makes it run once for each subject.');
            $table->id();
            $table->agency();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->nullableMorphs('subject');
            // Stops the same automation firing twice for the same thing.
            $table->string('dedupe_key', 120);
            $table->string('outcome', 20)->default('done');
            $table->string('detail', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['agency_id', 'automation_id', 'dedupe_key']);
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->comment('Counters for lead, invoice, voucher and other numbers.');
            $table->id();
            $table->agency();
            $table->string('key', 40);
            $table->string('period', 10)->default('');
            $table->unsignedBigInteger('value')->default(0);
            $table->unique(['agency_id', 'key', 'period']);
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->comment('Who did what in the agency.');
            $table->id();
            $table->agency();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->nullableMorphs('subject');
            $table->string('description', 500);
            $table->jsonb('properties')->default(new Expression("('{}')"))->comment('What changed');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['agency_id', 'created_at']);
        });

        Schema::create('notification_reads', function (Blueprint $table) {
            $table->comment('Which notifications a person has read. The notifications themselves are worked out from the data.');
            $table->id();
            $table->agency();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 120);
            $table->timestamp('read_at')->useCurrent();
            $table->unique(['user_id', 'key']);
        });

        Schema::create('business_documents', function (Blueprint $table) {
            $table->comment('Papers of the agency itself, such as its licence, with a link to share them.');
            $table->id();
            $table->agency();
            $table->string('name');
            $table->string('type', 40)->default('other');
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->boolean('is_shared')->default(false);
            $table->string('share_token', 48)->unique();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->comment('Bank details printed on invoices and shown on the payment page.');
            $table->id();
            $table->agency();
            $table->string('label')->nullable();
            $table->string('bank_name');
            $table->string('account_name');
            $table->text('account_number')->comment('encrypted');
            $table->string('account_last4', 4);
            $table->string('ifsc', 20)->nullable();
            $table->string('branch')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('share_events', function (Blueprint $table) {
            $table->comment('Each time the digital card, a shared paper or a plan was sent, opened or saved.');
            $table->id();
            $table->agency();
            $table->string('subject', 20)->comment('card, document, itinerary');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('kind', 20)->comment('sent, view, save, link');
            $table->string('detail', 60)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['agency_id', 'subject', 'kind']);
        });

        Schema::create('saved_reports', function (Blueprint $table) {
            $table->comment('Reports somebody built and kept.');
            $table->id();
            $table->agency();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->jsonb('config')->comment('Columns, filters and period');
            $table->timestamps();
        });

        // Not tied to an agency until it has been matched to one, so agency_id
        // can be empty and such rows are only visible to platform code.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->comment('Raw events from Meta and Razorpay, kept for 30 days.');
            $table->id();
            $table->foreignId('agency_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('event_id', 191);
            $table->string('event_type', 80)->nullable();
            $table->jsonb('payload')->comment('The event as it came in');
            $table->string('status', 20)->default('received')->comment('received, processed, ignored, failed');
            $table->string('error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'provider', 'event_id']);
        });

        Rls::protect(
            'roles', 'invitations', 'subscriptions', 'subscription_invoices', 'integrations', 'ai_services',
            'ai_usages', 'automations', 'automation_runs', 'number_sequences', 'activity_logs', 'notification_reads',
            'business_documents', 'bank_accounts', 'share_events', 'saved_reports', 'webhook_events',
        );
    }

    public function down(): void
    {
        foreach ([
            'webhook_events', 'saved_reports', 'share_events', 'bank_accounts', 'business_documents', 'notification_reads',
            'activity_logs', 'number_sequences', 'automation_runs', 'automations', 'ai_usages', 'ai_services', 'integrations',
            'subscription_invoices', 'subscriptions', 'invitations', 'sessions', 'password_reset_tokens',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('agencies', fn (Blueprint $table) => $table->dropForeign(['owner_id']));
        Schema::dropIfExists('users');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('agencies');
        Schema::dropIfExists('plans');
    }
};
