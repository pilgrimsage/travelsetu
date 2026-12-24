<?php

namespace Tests\Feature\Frontend;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The Vue files name routes, icons and pages in plain text. A wrong name only
 * shows when someone opens that very box, so this looks at all of them.
 */
class NamesTest extends TestCase
{
    /** @return Collection<string, string> code by file name */
    private function code(string $folder): Collection
    {
        return collect(File::allFiles(base_path($folder)))->mapWithKeys(fn ($file) => [$file->getRelativePathname() => $file->getContents()]);
    }

    /** @return array<int, string> every "file: name" that $exists says no to */
    private function missing(string $folder, string $pattern, callable $exists): array
    {
        return $this->code($folder)->flatMap(function (string $code, string $file) use ($pattern, $exists) {
            preg_match_all($pattern, $code, $found);

            return collect($found[1])->unique()->reject($exists)->map(fn (string $name) => "{$file}: {$name}");
        })->values()->all();
    }

    public function test_every_route_a_page_uses_exists(): void
    {
        $this->assertSame([], $this->missing('resources/js', "/\broute\(\s*'([\w.-]+)'/", fn (string $name) => Route::has($name)));
    }

    public function test_every_icon_is_there(): void
    {
        preg_match_all("/^\s*'?([a-z0-9-]+)'?:/m", File::get(resource_path('js/lib/icons.js')), $icons);
        $this->assertGreaterThan(100, count($icons[1]));

        $this->assertSame([], $this->missing('resources/js', "/(?:<Icon\s+name=\"|\bicon: '|\sicon=\")([a-z0-9-]+)['\"]/", fn (string $name) => in_array($name, $icons[1], true)));
    }

    public function test_every_page_a_controller_opens_exists(): void
    {
        $this->assertSame([], $this->missing('app', "/Inertia::render\(\s*'([\w\/-]+)'/", fn (string $page) => File::exists(resource_path("js/pages/{$page}.vue"))));
    }
}
