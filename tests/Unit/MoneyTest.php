<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_paise_and_back(): void
    {
        $this->assertSame(1999900, Money::toMinor(19999.0));
        $this->assertSame(1010, Money::toMinor(10.1));
        $this->assertSame(115, Money::toMinor(1.15));
        $this->assertSame(19999.5, Money::fromMinor(1999950));
    }

    public function test_adding_small_amounts_does_not_drift(): void
    {
        $this->assertSame(0.3, Money::sum([0.1, 0.2]));
        $this->assertSame(0.1, Money::subtract(0.3, 0.2));
        $this->assertSame(100.0, Money::sum(array_fill(0, 1000, 0.1)));
    }

    public function test_a_percent_of_an_amount(): void
    {
        $this->assertSame(25200.0, Money::percent(84000, 30));
        $this->assertSame(33.33, Money::percent(99.99, 33.333));
    }

    /** @return array<int, array{float|int, string, string}> */
    public static function amounts(): array
    {
        return [[118000, 'INR', '₹1,18,000'], [1234567.5, 'INR', '₹12,34,567.50'], [950, 'INR', '₹950'], [118000, 'USD', '$118,000']];
    }

    #[DataProvider('amounts')]
    public function test_amounts_are_written_the_way_people_read_them(float|int $amount, string $currency, string $expected): void
    {
        $this->assertSame($expected, Money::format($amount, $currency));
    }
}
