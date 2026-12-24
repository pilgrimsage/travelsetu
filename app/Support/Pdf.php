<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf as DomPdf;

/**
 * Renders a Blade view to PDF bytes. Fonts are bundled in resources/fonts so
 * papers look the same on every server.
 */
final class Pdf
{
    public static function render(string $view, array $data, string $orientation = 'portrait'): string
    {
        return DomPdf::loadView($view, $data)
            ->setPaper('a4', $orientation)
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'dpi' => 110, 'chroot' => base_path(), 'fontDir' => self::fontCache(), 'fontCache' => self::fontCache()])
            ->output();
    }

    private static function fontCache(): string
    {
        $path = storage_path('framework/fonts');
        if (! is_dir($path)) {
            mkdir($path, 0775, true);
        }

        return $path;
    }
}
