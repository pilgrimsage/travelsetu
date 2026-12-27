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
        Schema::create('platform_campaigns', function (Blueprint $table) {
            $table->comment('A campaign as it runs on Meta Ads or Google Ads. One campaign can run on both.');
            $table->id();
            $table->agency();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->comment('meta_ads, google_ads');
            $table->string('account_id', 40)->comment('The ad account it runs in');
            $table->string('external_id', 40)->nullable()->comment('Its id on the platform. Empty until it was made there');
            $table->string('status', 20)->default('waiting')->comment('waiting, review, active, paused, refused, stopped, ended, failed');
            $table->string('note', 500)->nullable()->comment('What the platform says about it, such as why an ad was refused');
            $table->decimal('budget_daily', 14, 2)->nullable();
            $table->decimal('budget_total', 14, 2)->nullable();
            $table->jsonb('parts')->default(new Expression("('{}')"))->comment('Ids of what belongs to it there: budget, ad set, ads, form');
            $table->boolean('is_practice')->default(false)->comment('Made in practice mode, so nothing runs anywhere');
            $table->timestamp('seen_at')->nullable()->comment('When the platform last told us about it');
            $table->timestamps();
            $table->unique(['campaign_id', 'provider', 'account_id']);
            $table->unique(['agency_id', 'provider', 'external_id']);
        });

        Schema::create('ad_audiences', function (Blueprint $table) {
            $table->comment('A group of people that is kept up to date on Meta Ads or Google Ads.');
            $table->id();
            $table->agency();
            $table->string('provider', 20)->comment('meta_ads, google_ads');
            $table->string('account_id', 40);
            $table->string('group', 30)->comment('Key of Audiences::GROUPS');
            $table->string('kind', 10)->default('people')->comment('people, or alike for others who look like them');
            $table->string('external_id', 40)->nullable();
            $table->string('status', 20)->default('waiting')->comment('waiting, ready, small, failed');
            $table->string('note', 500)->nullable()->comment('What went wrong, in words');
            $table->unsignedInteger('people')->default(0)->comment('How many were in the list sent last');
            $table->string('fingerprint', 64)->nullable()->comment('Of the list sent last. The same list is not sent twice');
            $table->jsonb('pending')->nullable()->comment('What is still to do once the platform has read the list');
            $table->boolean('is_practice')->default(false);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'provider', 'account_id', 'group', 'kind']);
        });

        Schema::table('campaigns', function (Blueprint $table) {
            // platform_campaigns holds the ids now, one for each platform.
            $table->dropColumn('external_id');
            $table->date('judged_from')->nullable()->comment('Ad rules count from this day on. It moves when a person switches the campaign on again');
        });

        Schema::table('campaign_stats', function (Blueprint $table) {
            $table->foreignId('platform_campaign_id')->nullable()->comment('Empty for a day that was typed in by hand')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('leads')->default(0)->comment('Leads as the platform counts them. Reports count our own leads');
            if (DB::getDriverName() === 'mysql') {
                $table->index('campaign_id');
            }
            $table->dropUnique(['campaign_id', 'date']);
            if (DB::getDriverName() !== 'mysql') {
                $table->unique(['campaign_id', 'date', 'platform_campaign_id'])->nullsNotDistinct();
            }
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('create unique index campaign_stats_day_unique on campaign_stats (campaign_id, date, (coalesce(platform_campaign_id, 0)))');
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->jsonb('ad_trace')->nullable()->comment('The ad behind it: platform, lead id, ad id, form id, click id, and when the booking was reported back');
        });

        Schema::table('automations', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->comment('Set on rules the agency made itself')->constrained('users')->nullOnDelete();
            $table->boolean('is_own')->default(false)->comment('Made by the agency. Its config holds "if" and "then"');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->string('kind', 12)->default('task')->comment('task, reminder, personal, or rule when an automation asked for it')->change();
            $table->foreignId('campaign_id')->nullable()->comment('Set when a rule asks a person to look at an ad')->constrained()->cascadeOnDelete();
        });

        Rls::protect('platform_campaigns', 'ad_audiences');
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('campaign_id'));
        Schema::table('automations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('is_own');
        });
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn('ad_trace'));
        Schema::table('campaign_stats', function (Blueprint $table) {
            if (DB::getDriverName() === 'mysql') {
                $table->dropUnique('campaign_stats_day_unique');
            } else {
                $table->dropUnique(['campaign_id', 'date', 'platform_campaign_id']);
            }
            $table->dropConstrainedForeignId('platform_campaign_id');
            $table->dropColumn('leads');
            $table->unique(['campaign_id', 'date']);
        });
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn('judged_from');
            $table->string('external_id')->nullable();
        });
        Schema::dropIfExists('ad_audiences');
        Schema::dropIfExists('platform_campaigns');
    }
};
