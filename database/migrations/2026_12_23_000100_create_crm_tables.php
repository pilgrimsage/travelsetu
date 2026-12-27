<?php

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->comment('A person the agency knows, kept across enquiries and trips.');
            $table->id();
            $table->agency();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('phone_norm', 20)->nullable()->comment('Digits with the country code, finds the same person again');
            $table->string('language', 40)->nullable();
            $table->string('company')->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->char('country', 2)->nullable();
            $table->date('born_on')->nullable();
            $table->date('married_on')->nullable();
            $table->string('source')->nullable();
            $table->jsonb('labels')->default(new Expression("('[]')"))->comment('Such as repeat_audience, used for ad audiences');
            $table->jsonb('preferences')->default(new Expression("('{}')"))->comment('What the traveller likes, such as seat and meals');
            $table->text('notes')->nullable();
            $table->foreignId('referred_by_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestamp('marketing_paused_at')->nullable();
            $table->string('marketing_pause_reason')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['agency_id', 'phone_norm']);
            $table->index(['agency_id', 'email']);
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->comment('An ad or offer with its budget, audience and texts.');
            $table->id();
            $table->agency();
            $table->string('platform', 30);
            $table->string('name');
            $table->string('type', 60)->nullable();
            $table->string('status', 20)->default('draft')->comment('draft, active, paused, completed');
            $table->jsonb('audience')->default(new Expression("('{}')"))->comment('Age, places, languages and interests');
            $table->jsonb('channels')->default(new Expression("('[]')"))->comment('Where the ad runs');
            $table->jsonb('creative')->default(new Expression("('{}')"))->comment('Headline, text, button and first message');
            $table->decimal('budget_daily', 14, 2)->nullable();
            $table->decimal('budget_total', 14, 2)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('external_id')->nullable();
            $table->string('paused_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['agency_id', 'status']);
        });

        Schema::create('campaign_stats', function (Blueprint $table) {
            $table->comment('What a campaign cost and brought, day by day.');
            $table->id();
            $table->agency();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('spend', 14, 2)->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->string('source', 20)->default('manual')->comment('manual, sync, sandbox');
            $table->timestamps();
            $table->unique(['campaign_id', 'date']);
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->comment('One person asking for one trip. Stage, score and temperature are worked out on save.');
            $table->id();
            $table->agency();
            $table->string('ref', 40);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            // Who
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('phone_norm', 20)->nullable()->comment('Digits with the country code, finds the same person again');
            $table->string('handle')->nullable()->comment('Name or id on Instagram or Messenger');
            $table->string('language', 40)->nullable();
            $table->string('channel', 20);
            $table->string('source')->nullable();

            // What they want
            $table->string('destination')->nullable();
            $table->date('travel_date')->nullable();
            $table->string('date_flexibility', 40)->nullable();
            $table->unsignedSmallInteger('nights')->nullable();
            $table->unsignedSmallInteger('adults')->nullable();
            $table->unsignedSmallInteger('children')->default(0);
            $table->string('trip_type', 30)->nullable();
            $table->string('hotel_category', 40)->nullable();
            $table->string('pickup')->nullable();
            $table->string('drop_off')->nullable();
            $table->decimal('budget_per_person', 14, 2)->nullable();
            $table->text('requests')->nullable();
            $table->string('package_name')->nullable()->comment('The package or ad they asked about');

            // Where it stands
            $table->string('status', 30)->default('new')->comment('See LeadStatus');
            $table->string('stage', 20)->default('new')->comment('derived, see Lead::deriveStage()');
            $table->unsignedSmallInteger('score')->default(0)->comment('0 to 100, worked out on save');
            $table->string('temperature', 10)->default('cold')->comment('cold, warm or hot, from the score');
            $table->decimal('quoted_amount', 14, 2)->nullable();
            $table->decimal('booked_amount', 14, 2)->nullable();
            $table->date('quote_valid_until')->nullable();
            $table->string('lost_reason')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('won_at')->nullable();
            $table->timestamp('first_replied_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('last_outbound_at')->nullable();
            $table->timestamp('next_follow_up_at')->nullable();
            $table->string('next_action')->nullable();
            $table->text('ai_suggestion')->nullable()->comment('The next step AI advises');
            $table->boolean('needs_human')->default(false);
            $table->string('needs_human_reason')->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('labels')->default(new Expression("('[]')"))->comment('Keys of LeadDesk::LABELS');
            $table->jsonb('automation')->default(new Expression("('{}')"))->comment('What is switched off for this lead');
            $table->jsonb('gates')->default(new Expression("('{}')"))->comment('Steps done once, such as offering a call');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['agency_id', 'ref']);
            $table->index(['agency_id', 'stage']);
            $table->index(['agency_id', 'status']);
            $table->index(['agency_id', 'created_at']);
            $table->index(['agency_id', 'travel_date']);
            $table->index(['agency_id', 'next_follow_up_at']);
            $table->index(['agency_id', 'phone_norm']);
        });

        Schema::create('lead_transfers', function (Blueprint $table) {
            $table->comment('Who handed a lead to whom, and why.');
            $table->id();
            $table->agency();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage', 40)->nullable();
            $table->string('reason', 500);
            $table->jsonb('handover')->default(new Expression("('{}')"))->comment('Summary and next step for the person who takes over');
            $table->timestamps();
        });

        Schema::create('lead_plans', function (Blueprint $table) {
            $table->comment('How one lead is followed up when it differs from the standard steps.');
            $table->id();
            $table->agency();
            $table->foreignId('lead_id')->unique()->constrained()->cascadeOnDelete();
            $table->jsonb('lanes')->comment('The steps in the four lanes of the sales funnel, with what is done');
            $table->jsonb('rules')->default(new Expression("('[]')"))->comment('Things to do or avoid with this person');
            $table->time('busy_from')->nullable()->comment('No calls between these times');
            $table->time('busy_to')->nullable();
            $table->timestamps();
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->comment('Notes of the team on a lead, trip or customer.');
            $table->id();
            $table->agency();
            $table->morphs('subject');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
        });

        Schema::create('lead_events', function (Blueprint $table) {
            $table->comment('The history of a lead. A locked entry is proof, and the database refuses to change it.');
            $table->id();
            $table->agency();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->comment('enquiry, sent, money, agreed, call, chat, trip, review, status, transfer, step');
            $table->string('title');
            $table->text('body')->nullable();
            $table->nullableMorphs('source');
            $table->boolean('is_agreed')->default(false);
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('meta')->default(new Expression("('{}')"))->comment('Extra data, such as an amount');
            $table->timestamp('happened_at');
            $table->timestamps();
            $table->index(['lead_id', 'happened_at']);
        });

        // A locked event is evidence. The database itself refuses to change it.
        if (DB::getDriverName() === 'mysql') {
            foreach (['update', 'delete'] as $action) {
                DB::unprepared("create trigger lead_events_locked_{$action} before {$action} on lead_events
                    for each row begin
                    if old.locked_at is not null and coalesce(@ts_system, 0) <> 1 then
                        signal sqlstate '45000' set message_text = 'This timeline entry is locked as proof and cannot be changed.';
                    end if;
                    end");
            }
        } else {
            DB::unprepared(<<<'SQL'
            create or replace function protect_locked_event() returns trigger language plpgsql as $$
            begin
                if old.locked_at is not null and coalesce(current_setting('app.bypass_rls', true), 'off') <> 'on' then
                    raise exception 'This timeline entry is locked as proof and cannot be changed.';
                end if;
                return case when tg_op = 'DELETE' then old else new end;
            end $$;
            create trigger lead_events_locked before update or delete on lead_events
                for each row execute function protect_locked_event();
        SQL);
        }

        Schema::create('conversations', function (Blueprint $table) {
            $table->comment('One chat with a traveller or a supplier on one channel.');
            $table->id();
            $table->agency();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('trip_id')->nullable()->index()->comment('only for suppliers');
            $table->string('kind', 10)->default('traveller')->comment('traveller, supplier');
            $table->string('channel', 20);
            $table->string('external_id', 191)->comment('Phone number, email address or id of the other side');
            $table->string('contact_name');
            $table->string('ai_mode', 10)->default('draft')->comment('auto, draft, off');
            $table->boolean('is_starred')->default(false);
            $table->unsignedInteger('unread_count')->default(0);
            $table->boolean('needs_human')->default(false);
            $table->string('needs_human_reason')->nullable();
            $table->string('last_message_preview', 255)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->jsonb('summary')->nullable()->comment('AI summary: mood, intent, objection and next step');
            $table->timestamp('summarised_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'channel', 'external_id']);
            $table->index(['agency_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->comment('Every message in and out, with its files and how far it got.');
            $table->id();
            $table->agency();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 3)->comment('in, out');
            $table->string('author', 12)->comment('traveller, user, ai, system');
            $table->string('type', 20)->default('text')->comment('text, email, voice, file, template');
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->jsonb('attachments')->default(new Expression("('[]')"))->comment('Name, type, size and path of each file');
            $table->string('status', 12)->default('sent')->comment('draft, queued, sent, delivered, read, failed, received');
            $table->string('error', 500)->nullable();
            $table->string('provider', 20)->nullable();
            $table->string('provider_message_id', 191)->nullable()->comment('Id of the message at the other service');
            $table->jsonb('meta')->default(new Expression("('{}')"))->comment('Template, whole email text and the like');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'created_at']);
            $table->unique(['agency_id', 'provider', 'provider_message_id']);
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->comment('The reminders planned for a lead that went quiet.');
            $table->id();
            $table->agency();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rung', 20);
            $table->string('mode', 10)->comment('auto, manual');
            $table->string('status', 12)->default('pending')->comment('pending, sent, done, cancelled, skipped, failed');
            $table->string('reason')->nullable();
            $table->timestamp('due_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status', 'due_at']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->comment('Things to do, for a lead, a trip or just a person.');
            $table->id();
            $table->agency();
            $table->string('title', 500);
            $table->text('note')->nullable();
            $table->string('kind', 12)->default('task')->comment('task, reminder, personal');
            $table->timestamp('due_at')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('trip_id')->nullable()->index();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['agency_id', 'done_at', 'due_at']);
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->comment('Calls and visits, booked by travellers or by the team.');
            $table->id();
            $table->agency();
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('whatsapp_call');
            $table->string('title');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 12)->default('pending')->comment('proposed, pending, confirmed, done, no_show, cancelled');
            $table->boolean('by_ai')->default(false);
            $table->string('meeting_link', 500)->nullable();
            $table->text('note')->nullable();
            $table->jsonb('reminders')->default(new Expression("('[]')"))->comment('Hours before the start for which a reminder went out');
            $table->string('token', 48)->unique()->comment('Key of the page where the traveller moves or cancels it');
            $table->timestamps();
            $table->index(['agency_id', 'starts_at']);
        });

        Schema::create('calls', function (Blueprint $table) {
            $table->comment('Phone calls by a person or AI, with recording, transcript and summary.');
            $table->id();
            $table->agency();
            $table->string('ref', 40);
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('by', 10)->comment('ai, human');
            $table->string('stage', 20)->comment('nudge, follow_up, ai_call, human, after_booking, remarketing, requested');
            $table->string('status', 12)->default('done')->comment('scheduled, done, cancelled');
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('outcome', 30)->nullable()->comment('connected, no_answer, callback, not_interested, wrong_number');
            $table->string('interest', 10)->nullable()->comment('hot, warm, cold');
            $table->string('mood')->nullable();
            $table->string('intent', 500)->nullable();
            $table->string('budget_note')->nullable();
            $table->string('objection', 500)->nullable();
            $table->string('next_step', 500)->nullable();
            $table->timestamp('next_step_at')->nullable();
            $table->unsignedSmallInteger('accuracy')->nullable();
            $table->jsonb('collected')->default(new Expression("('[]')"))->comment('Facts the caller got');
            $table->jsonb('missing')->default(new Expression("('[]')"))->comment('Facts still to ask for');
            $table->text('brief')->nullable();
            $table->string('promise', 500)->nullable();
            $table->timestamp('promise_kept_at')->nullable();
            $table->jsonb('highlights')->default(new Expression("('[]')"))->comment('Moments worth hearing, with the second they start');
            $table->jsonb('transcript')->default(new Expression("('[]')"))->comment('Who said what');
            $table->boolean('consent_given')->nullable();
            $table->string('recording_path')->nullable();
            $table->string('provider', 20)->default('manual')->comment('manual, sandbox, or a voice provider');
            $table->timestamps();
            $table->unique(['agency_id', 'ref']);
            $table->index(['agency_id', 'started_at']);
        });

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->comment('Entries the team adds to the calendar by hand.');
            $table->id();
            $table->agency();
            $table->string('type', 20)->comment('trip, customers, enquiries, employees, payments, hotels, transport, tasks');
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('trip_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['agency_id', 'starts_at']);
        });

        Rls::protect(
            'customers', 'campaigns', 'campaign_stats', 'leads', 'lead_transfers', 'lead_plans', 'notes', 'lead_events',
            'conversations', 'messages', 'follow_ups', 'tasks', 'appointments', 'calls', 'calendar_events',
        );
    }

    public function down(): void
    {
        foreach ([
            'calendar_events', 'calls', 'appointments', 'tasks', 'follow_ups', 'messages', 'conversations', 'lead_events',
            'notes', 'lead_plans', 'lead_transfers', 'leads', 'campaign_stats', 'campaigns', 'customers',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('drop function if exists protect_locked_event()');
        }
    }
};
