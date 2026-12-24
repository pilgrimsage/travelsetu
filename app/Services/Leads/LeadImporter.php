<?php

namespace App\Services\Leads;

use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Imports\SheetImport;
use App\Models\User;
use App\Services\Activity;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Brings in leads from pasted rows, a CSV or an Excel file. People see every
 * row, with its problems and duplicates, before anything is saved.
 */
class LeadImporter
{
    public const MAX_ROWS = 2000;

    /** Used when the first row is not a heading row. */
    private const DEFAULT_ORDER = ['name', 'channel', 'destination', 'travel_date', 'adults', 'phone', 'email', 'budget_per_person', 'notes'];

    public function __construct(private readonly LeadIntake $intake, private readonly LeadFields $fields) {}

    /** @return array<int, array<int, string>> */
    public function rowsFromFile(UploadedFile $file): array
    {
        try {
            $rows = Excel::toArray(new SheetImport, $file)[0] ?? [];
        } catch (\Throwable) {
            throw new UserFacing('This file could not be read. Please save it as CSV or Excel and try again.');
        }

        return array_values(array_filter(array_map(fn (array $row) => array_map(fn ($cell) => trim((string) $cell), $row), $rows), fn (array $row) => implode('', $row) !== ''));
    }

    /** @return array<int, array<int, string>> */
    public function rowsFromText(string $text): array
    {
        $lines = array_filter(preg_split('/\r\n|\r|\n/', trim($text)) ?: [], fn (string $line) => trim($line) !== '');
        $first = (string) reset($lines);
        $separator = str_contains($first, "\t") ? "\t" : (substr_count($first, ';') > substr_count($first, ',') ? ';' : ',');

        return array_values(array_map(fn (string $line) => array_map(trim(...), str_getcsv($line, $separator, '"', '')), $lines));
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return array{columns: array<int, ?string>, rows: array<int, array{line: int, data: array<string, mixed>, problems: array<int, string>, duplicate: ?array}>}
     */
    public function preview(array $rows): array
    {
        if ($rows === []) {
            throw new UserFacing('There are no rows to import.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new UserFacing('Please import at most '.self::MAX_ROWS.' rows at a time.');
        }

        $columns = array_map($this->fields->named(...), $rows[0]);
        $hasHeading = in_array('name', $columns, true) || count(array_filter($columns)) >= 2;
        if ($hasHeading) {
            array_shift($rows);
        } else {
            $columns = array_slice(self::DEFAULT_ORDER, 0, max(array_map(count(...), $rows)));
        }

        $seen = [];
        $result = [];
        foreach ($rows as $i => $cells) {
            [$data, $problems] = $this->read($columns, $cells);
            $key = Phone::normalise($data['phone'] ?? null) ?? ($data['email'] ?? null);
            $duplicate = null;
            if ($key !== null && isset($seen[$key])) {
                $duplicate = ['ref' => "line {$seen[$key]}", 'name' => 'this file'];
            } elseif ($existing = $this->intake->duplicatesOf($data['phone'] ?? null, $data['email'] ?? null)) {
                $duplicate = ['ref' => $existing->ref, 'name' => $existing->name];
            }
            $line = $i + ($hasHeading ? 2 : 1);
            $key !== null && $seen[$key] ??= $line;
            $result[] = ['line' => $line, 'data' => $data, 'problems' => $problems, 'duplicate' => $duplicate];
        }

        return ['columns' => $columns, 'rows' => $result];
    }

    /** @param array<int, array<string, mixed>> $rows cleaned rows from preview() */
    public function import(array $rows, ?User $assignTo, bool $skipDuplicates): array
    {
        $made = 0;
        $skipped = 0;
        DB::transaction(function () use ($rows, $assignTo, $skipDuplicates, &$made, &$skipped) {
            foreach ($rows as $row) {
                if ($skipDuplicates && $this->intake->duplicatesOf($row['phone'] ?? null, $row['email'] ?? null)) {
                    $skipped++;

                    continue;
                }
                $lead = $this->intake->capture($row + ['source' => 'Import', 'assigned_to' => $assignTo?->id], openConversation: false, followsRules: false);
                $lead->update(['status' => $lead->missingDetails() === [] ? LeadStatus::ReadyForItinerary : LeadStatus::New]);
                $made++;
            }
        });
        Activity::log('leads.imported', "{$made} leads were imported.");

        return ['made' => $made, 'skipped' => $skipped];
    }

    /** @return array{0: array<string, mixed>, 1: array<int, string>} */
    private function read(array $columns, array $cells): array
    {
        $raw = [];
        foreach ($columns as $i => $field) {
            if ($field !== null && ($cells[$i] ?? '') !== '') {
                $raw[$field] = $cells[$i];
            }
        }
        [$data, $problems] = $this->fields->clean($raw);

        return [['name' => '', ...$data, 'channel' => $this->fields->channel($raw['channel'] ?? null)->value], [...(isset($data['name']) ? [] : ['No name']), ...array_values($problems)]];
    }
}
