<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A plain table for Excel or CSV. Cells that start like a formula are written
 * as text, so a traveller's name can never run code in someone's spreadsheet.
 */
class SheetExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int>  $boldRows  1-based row numbers
     */
    public function __construct(
        private readonly array $rows,
        private readonly string $title = 'Sheet 1',
        private readonly array $boldRows = [1],
    ) {}

    public function array(): array
    {
        return array_map(fn (array $row) => array_map(self::safe(...), $row), $this->rows);
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/?*:\[\]]/', ' ', $this->title), 0, 31);
    }

    public function styles(Worksheet $sheet): ?array
    {
        return array_fill_keys($this->boldRows, ['font' => ['bold' => true]]);
    }

    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }
        $isRisky = in_array($value[0], ['=', '@', "\t", "\r"], true)
            // A leading plus or minus is fine in a phone number.
            || (in_array($value[0], ['+', '-'], true) && preg_match('/^[+-][\d\s().-]*$/', $value) !== 1);

        return $isRisky ? "'".$value : $value;
    }
}
