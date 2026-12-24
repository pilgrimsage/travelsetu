<?php

namespace Tests\Feature\Trips;

use App\Services\Trips\Destinations;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Where a trip goes decides the papers of each traveller and whether TCS is collected. */
class DestinationTest extends TestCase
{
    /** @return array<string, array{string, array<int, string>}> */
    public static function places(): array
    {
        return [
            'India' => ['domestic', ['Goa offsite', 'Char Dham: Kedarnath, Badrinath', 'Kodaikanal', 'LEH - Pangong', 'Golden Triangle', 'South India temples', 'Khajjiar, the mini Switzerland', 'Shillong, Scotland of the East', 'Adi Kailash']],
            'a permit' => ['permit', ['Bhutan', 'Paro and Punakha', 'Nepal: Kathmandu, Pokhara', 'Sikkim and Bhutan', 'Darjeeling + Nepal']],
            'abroad' => ['international', ['Dubai + Maldives', 'Dubai from Mumbai', 'Bhutan and Thailand', 'Türkiye', 'Kailash Mansarovar', 'Little India, Singapore', 'Thailand golden triangle', 'Santorini + Athens', 'UK']],
            'nobody knows' => ['international', ['Atlantis', 'Goalpost', 'Manalive']],
            'nothing yet' => ['domestic', ['']],
        ];
    }

    #[DataProvider('places')]
    public function test_the_kind_of_place(string $type, array $places): void
    {
        $this->assertSame(array_fill_keys($places, $type), array_combine($places, array_map(app(Destinations::class)->typeOf(...), $places)));
    }

    public function test_no_name_is_in_two_lists(): void
    {
        $names = array_merge(...array_values(config('places')));
        $this->assertSame([], array_values(array_diff_assoc($names, array_unique($names))));
        $this->assertSame([], array_values(array_filter($names, fn (string $name) => $name !== mb_strtolower(trim($name)))));
    }
}
