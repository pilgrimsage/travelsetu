<?php

namespace App\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR codes, drawn on our own server.
 */
final class Qr
{
    public static function svg(string $text, int $size = 220): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($text);

        return trim(substr($svg, (int) strpos($svg, '<svg')));
    }

    /** The same code as a picture file, to print or to send. */
    public static function png(string $text, int $size = 800): string
    {
        return (new Writer(new GDLibRenderer($size, 2)))->writeString($text);
    }
}
