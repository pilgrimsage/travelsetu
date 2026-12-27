<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Install PostgreSQL policies when creating a table. MySQL views are
 * installed after the foreign keys in a separate migration.
 */
final class Rls
{
    public static function protect(string ...$tables): void
    {
        if (DB::getDriverName() === 'mysql') {
            return;
        }

        foreach ($tables as $table) {
            $rule = <<<'SQL'
                current_setting('app.bypass_rls', true) = 'on'
                or agency_id = nullif(current_setting('app.agency_id', true), '')::bigint
            SQL;

            DB::statement("alter table {$table} enable row level security");
            // The app role owns the tables, and owners skip RLS unless it is forced.
            DB::statement("alter table {$table} force row level security");
            DB::statement("drop policy if exists tenant_isolation on {$table}");
            DB::statement("create policy tenant_isolation on {$table} using ({$rule}) with check ({$rule})");
        }
    }

    /**
     * Tenant tables that are missing protection. Used by tenancy:check and by
     * the test suite, so a new table can't be forgotten.
     *
     * @return array<int, string>
     */
    public static function unprotected(): array
    {
        if (DB::getDriverName() === 'mysql') {
            return MySqlTenancy::unprotected();
        }

        // users is looked up by email before the agency is known, so it is
        // scoped in Eloquent only.
        $rows = DB::select(<<<'SQL'
            select c.relname as name
            from pg_class c
            join pg_namespace n on n.oid = c.relnamespace and n.nspname = current_schema()
            join pg_attribute a on a.attrelid = c.oid and a.attname = 'agency_id' and not a.attisdropped
            where c.relkind = 'r'
              and c.relname <> 'users'
              and (not c.relrowsecurity or not c.relforcerowsecurity
                   or not exists (select 1 from pg_policy p where p.polrelid = c.oid and p.polname = 'tenant_isolation'))
            order by 1
        SQL);

        return array_map(fn ($row) => $row->name, $rows);
    }

    /** True when the connected role would skip row-level security. */
    public static function roleBypasses(): bool
    {
        if (DB::getDriverName() === 'mysql') {
            // MySQL hides tables for which the current login has no privileges.
            return MySqlTenancy::tables() !== [];
        }

        $role = DB::selectOne('select rolsuper or rolbypassrls as skips from pg_roles where rolname = current_user');

        return (bool) $role->skips;
    }
}
