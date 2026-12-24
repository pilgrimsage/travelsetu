<?php

namespace Tests\Unit;

use App\Exports\SheetExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A traveller's name must not run as a formula in the agency's Excel. */
class SheetExportTest extends TestCase
{
    /** @return array<int, array{mixed, mixed}> */
    public static function cells(): array
    {
        return [['=HYPERLINK("http://bad.example")', "'=HYPERLINK(\"http://bad.example\")"], ['@SUM(A1)', "'@SUM(A1)"], ['+91 55500 10001', '+91 55500 10001'], ['Priya', 'Priya'], [-500, -500], [null, null]];
    }

    #[DataProvider('cells')]
    public function test_formulas_become_text(mixed $cell, mixed $expected): void
    {
        $this->assertSame($expected, SheetExport::safe($cell));
    }
}
