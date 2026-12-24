<?php

namespace Tests\Unit;

use App\Services\Ai\PriceGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** AI may only write prices that are in the price list. */
class PriceGuardTest extends TestCase
{
    /** @return array<string, array{string, array<int, float>}> */
    public static function texts(): array
    {
        return [
            'rupee sign' => ['It is ₹42,000 per person.', [42000.0]],
            'Rs.' => ['Rs. 42000 each', [42000.0]],
            'amount first' => ['Only 42,000 rupees or 41999/-', [42000.0, 41999.0]],
            'short forms' => ['About ₹42k, in total ₹1.2 lakh', [42000.0, 120000.0]],
            'no money at all' => ['5 nights, 2 adults, 20 April 2027', []],
        ];
    }

    /** @param array<int, float> $expected */
    #[DataProvider('texts')]
    public function test_it_finds_amounts_however_they_are_written(string $text, array $expected): void
    {
        $this->assertEqualsCanonicalizing($expected, (new PriceGuard)->amounts($text));
    }

    public function test_only_unknown_amounts_are_reported(): void
    {
        $this->assertSame([39000.0], (new PriceGuard)->unknownAmounts('It is ₹42,000. For you ₹39,000.', [42000, 84000.0]));
    }
}
