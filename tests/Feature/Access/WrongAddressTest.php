<?php

namespace Tests\Feature\Access;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Tests\TestCase;

/** Someone types or cuts an address wrongly. They should read "not found", not see an error page. */
class WrongAddressTest extends TestCase
{
    public function test_letters_where_a_number_belongs_are_not_found(): void
    {
        $this->agency('scale');
        $this->assertGreaterThan(150, $this->openAll(fn (Route $route) => ! str_starts_with((string) $route->getName(), 'platform.'), $this->owner()));
    }

    public function test_the_same_for_the_platform_admin(): void
    {
        $this->assertGreaterThan(3, $this->openAll(fn (Route $route) => str_starts_with((string) $route->getName(), 'platform.'), $this->platformAdmin()));
    }

    private function openAll(callable $which, $person): int
    {
        $routes = collect(Routes::getRoutes()->getRoutes())->filter(fn (Route $route) => str_contains($route->uri(), '{') && in_array('web', $route->gatherMiddleware(), true))->filter($which);
        $broken = [];
        foreach ($routes as $route) {
            foreach (['abc', '99999999999999999999'] as $number) {
                $address = '/'.preg_replace('/\{[^}]+\}/', $number, $route->uri());
                $status = $this->actingAs($person)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->call($route->methods()[0], $address)->getStatusCode();
                $status >= 500 && $broken[] = "{$route->methods()[0]} {$address}";
            }
        }
        $this->assertSame([], $broken);

        return $routes->count();
    }
}
