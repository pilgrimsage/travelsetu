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
        Schema::create('reviews', function (Blueprint $table) {
            $table->comment('What travellers say about a trip, and the answer of the agency.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token', 48)->unique()->comment('Key of the page where the traveller writes it');
            $table->string('source', 20)->default('link')->comment('link, google, manual');
            $table->unsignedSmallInteger('rating')->nullable();
            $table->text('body')->nullable();
            $table->boolean('would_recommend')->nullable();
            $table->boolean('is_private')->default(false)->comment('Not published, for the team only');
            $table->text('reply')->nullable();
            $table->string('reply_status', 10)->default('none')->comment('none, draft, approved');
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'submitted_at']);
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->comment('Friends a traveller was asked for or sent.');
            $table->id();
            $table->agency();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('phone', 32)->nullable();
            $table->string('status', 12)->default('asked')->comment('asked, received, booked');
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->comment('WhatsApp wordings and whether Meta approved them.');
            $table->id();
            $table->agency();
            $table->string('name');
            $table->string('channel', 20)->default('whatsapp');
            $table->string('category', 20)->default('marketing')->comment('marketing, utility');
            $table->string('language', 10)->default('en');
            $table->text('body');
            $table->string('approval', 10)->default('none')->comment('none, waiting, approved, rejected');
            $table->string('approval_note')->nullable();
            $table->string('external_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('aftersales_rules', function (Blueprint $table) {
            $table->comment('After-sales messages: who gets them, when, and the text.');
            $table->id();
            $table->agency();
            $table->string('key', 40)->nullable();
            $table->string('type', 5)->default('auto')->comment('auto, once');
            $table->string('name');
            $table->string('segment', 30)->nullable()->comment('empty means everyone who is back home');
            $table->jsonb('trigger')->comment('after_trip with days, on_day with an occasion, quiet with months');
            $table->string('channel', 20);
            $table->text('message');
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->boolean('enabled')->default(false);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('outreach', function (Blueprint $table) {
            $table->comment('Each after-sales message that went out, and whether it was opened, answered or led to a booking.');
            $table->id();
            $table->agency();
            $table->foreignId('aftersales_rule_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20);
            $table->text('body');
            $table->string('dedupe_key', 120)->comment('Stops the same message from going out twice');
            $table->string('status', 10)->default('sent')->comment('sent, failed');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'dedupe_key']);
            $table->index(['customer_id', 'sent_at']);
        });

        Schema::create('team_channels', function (Blueprint $table) {
            $table->comment('Rooms of the team chat, and direct chats between two people.');
            $table->id();
            $table->agency();
            $table->string('key', 80);
            $table->string('name');
            $table->string('kind', 8)->default('team')->comment('team, direct');
            $table->string('icon', 30)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'key']);
        });

        Schema::create('team_channel_members', function (Blueprint $table) {
            $table->comment('Who is in which room, and how far they have read.');
            $table->id();
            $table->agency();
            $table->foreignId('team_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();
            $table->unique(['team_channel_id', 'user_id']);
        });

        Schema::create('team_messages', function (Blueprint $table) {
            $table->comment('Messages of the team chat, with approvals and links to leads and tasks.');
            $table->id();
            $table->agency();
            $table->foreignId('team_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->string('tag', 10)->nullable()->comment('urgent, fyi, approval');
            $table->jsonb('mentions')->default(new Expression("('[]')"))->comment('Ids of the people named in it');
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('approval', 10)->nullable()->comment('pending, approved, declined');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['team_channel_id', 'created_at']);
        });

        Rls::protect('reviews', 'referrals', 'message_templates', 'aftersales_rules', 'outreach', 'team_channels', 'team_channel_members', 'team_messages');
    }

    public function down(): void
    {
        foreach (['team_messages', 'team_channel_members', 'team_channels', 'outreach', 'aftersales_rules', 'message_templates', 'referrals', 'reviews'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
