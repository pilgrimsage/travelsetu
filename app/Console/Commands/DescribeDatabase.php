<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** Run this after a migration, so docs/database.md always shows the tables as they are. */
#[Signature('docs:database')]
#[Description('Write docs/database.md from the tables and the comments in the migrations')]
class DescribeDatabase extends Command
{
    /** Laravel's own tables. */
    private const SKIP = ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations'];

    /** Nearly every table has these, so they are explained once at the top. */
    private const USUAL = ['id', 'agency_id', 'created_at', 'updated_at'];

    public function handle(): int
    {
        $tables = collect(Schema::getTables(Schema::getCurrentSchemaName()))->reject(fn ($table) => in_array($table['name'], self::SKIP, true))->sortBy('name');
        $list = $tables->map(fn ($table) => "| [{$table['name']}](#{$table['name']}) | {$table['comment']} |")->implode("\n");
        $count = $tables->count();

        File::put(base_path('docs/database.md'), <<<MD
            # Database tables

            Written by `php artisan docs:database`. Don't edit this file: change the comment in the migration and run the command again.

            {$count} tables. Unless a table says otherwise it also has `id`, `agency_id` (the agency it belongs to), `created_at` and `updated_at`. Times are in UTC. Laravel's own tables for the queue and the cache are left out.

            | Table | What it holds |
            | --- | --- |
            {$list}

            {$tables->map(fn ($table) => $this->section($table['name'], (string) $table['comment']))->implode("\n\n")}

            MD);
        $this->info("docs/database.md describes {$count} tables.");

        return self::SUCCESS;
    }

    private function section(string $name, string $about): string
    {
        $columns = collect(Schema::getColumns($name))->keyBy('name');
        $points = collect(Schema::getForeignKeys($name))->mapWithKeys(fn ($key) => [$key['columns'][0] => $key['foreign_table']]);
        $missing = collect(self::USUAL)->reject(fn ($column) => $columns->has($column))->map(fn ($column) => "`{$column}`")->implode(', ');

        $rows = $columns->except(self::USUAL)->map(fn ($column) => '| '.implode(' | ', [
            $column['name'],
            strtr($column['type'], ['character varying' => 'varchar', 'numeric' => 'decimal', '(0) without time zone' => '', ' without time zone' => '']),
            $column['nullable'] ? 'yes' : '',
            $this->default($column['default']),
            trim(($points->has($column['name']) ? "points to {$points[$column['name']]}. " : '').$column['comment']),
        ]).' |')->implode("\n");

        $unique = collect(Schema::getIndexes($name))->filter(fn ($index) => $index['unique'] && ! $index['primary'])->map(fn ($index) => '`'.implode(' + ', $index['columns']).'`')->implode(', ');

        return collect(["## {$name}", $about, $missing ? "Has no {$missing}." : null, "| Column | Type | May be empty | Default | Notes |\n| --- | --- | --- | --- | --- |\n{$rows}", $unique ? "Unique: {$unique}" : null])->filter()->implode("\n\n");
    }

    private function default(?string $default): string
    {
        return $default === null || str_starts_with($default, 'nextval') ? '' : str_replace(["'", '|'], ['', '\|'], preg_replace('/::[a-z ]+(\(\d+\))?$/', '', $default));
    }
}
