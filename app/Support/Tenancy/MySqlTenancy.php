<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

final class MySqlTenancy
{
    // A restricted runtime login cannot enumerate the underlying tables.
    private const REQUIRED_VIEWS = [
        'activity_logs', 'ad_audiences', 'aftersales_rules', 'ai_services', 'ai_usages',
        'appointments', 'automation_runs', 'automations', 'bank_accounts', 'business_documents',
        'calendar_events', 'calls', 'campaign_stats', 'campaigns', 'conversations',
        'customers', 'deliveries', 'follow_ups', 'integrations', 'invitations',
        'invoices', 'itineraries', 'itinerary_templates', 'itinerary_versions', 'lead_events',
        'lead_plans', 'lead_transfers', 'leads', 'ledger_entries', 'message_templates',
        'messages', 'notes', 'notification_reads', 'number_sequences', 'outreach',
        'papers', 'payment_agreements', 'payment_links', 'payments', 'platform_campaigns',
        'price_items', 'profit_lines', 'referrals', 'reviews', 'roles',
        'saved_reports', 'share_events', 'subscription_invoices', 'subscriptions', 'tasks',
        'team_channel_members', 'team_channels', 'team_messages', 'terms_versions', 'traveller_documents',
        'travellers', 'trip_files', 'trip_items', 'trips', 'webhook_events',
    ];

    // Foreign keys have to be in place before tables become updatable views.
    public static function tables(): array
    {
        return array_column(DB::select("select c.table_name as name from information_schema.columns c
            join information_schema.tables t using (table_schema, table_name)
            where c.table_schema = database() and t.table_type = 'BASE TABLE'
              and c.column_name = 'agency_id' and c.table_name <> 'users' order by c.table_name"), 'name');
    }

    public static function install(): void
    {
        DB::unprepared('drop function if exists travelsetu_agency');
        DB::unprepared('create function travelsetu_agency() returns bigint no sql
            return if(@ts_system = 1, 0, @ts_agency)');

        foreach (self::tables() as $table) {
            $name = str_starts_with($table, 'ts_data_') ? substr($table, 8) : $table;
            if ($name === $table) {
                DB::statement("rename table `{$name}` to `ts_data_{$name}`");
            }
            DB::statement("create or replace algorithm=merge sql security definer view `{$name}` as
                select * from `ts_data_{$name}`
                where travelsetu_agency() = 0 or agency_id = travelsetu_agency()
                with cascaded check option");
        }
    }

    public static function remove(): void
    {
        foreach (self::tables() as $table) {
            if (str_starts_with($table, 'ts_data_')) {
                $name = substr($table, 8);
                DB::statement("drop view if exists `{$name}`");
                DB::statement("rename table `{$table}` to `{$name}`");
            }
        }
        DB::unprepared('drop function if exists travelsetu_agency');
    }

    public static function roleBypasses(): bool
    {
        // A runtime login must have no privileges on the underlying tenant tables.
        return self::tables() !== [];
    }

    public static function unprotected(): array
    {
        // MariaDB hides IS_UPDATABLE from logins without base-table privileges.
        // Require a mergeable view in that case and still reject an explicit NO.
        $updatable = DB::connection()->isMaria()
            ? "(is_updatable = 'YES' or (is_updatable = '' and algorithm = 'MERGE'))"
            : "is_updatable = 'YES'";
        $views = array_column(DB::select("select table_name as name from information_schema.views
            where table_schema = database() and check_option = 'CASCADED' and {$updatable}
            and security_type = 'DEFINER' and view_definition like '%travelsetu_agency%'
            and locate(concat('ts_data_', table_name), view_definition) > 0"), 'name');

        return array_unique([
            ...array_diff(self::REQUIRED_VIEWS, $views),
            ...array_diff(self::tables(), array_map(fn ($name) => 'ts_data_'.$name, $views)),
        ]);
    }
}
