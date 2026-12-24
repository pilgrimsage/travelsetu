<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Drawn pictures for the sample agency: papers that are clearly marked as
 * samples, and hills for its ads.
 */
class SampleFile
{
    /** @return array{path: string, mime: string, size: int} */
    public static function save(string $folder, string $title, string $name): array
    {
        $path = 'agencies/'.agency()->id."/{$folder}/".Str::uuid().'.png';
        $bytes = self::draw($title, $name);
        Storage::disk(config('travelsetu.private_disk'))->put($path, $bytes);

        return ['path' => $path, 'mime' => 'image/png', 'size' => strlen($bytes)];
    }

    /**
     * A square picture for an ad, on the public disk.
     *
     * @param  array<int, string>  $colours  Sky above, sky below, sun, and the hills from far to near
     */
    public static function scene(array $colours, float $shift): string
    {
        $size = 2160;
        $image = imagecreatetruecolor($size, $size);
        [$high, $low, $sun, $far, $middle, $near] = array_map(fn (string $hex) => sscanf($hex, '#%02x%02x%02x'), $colours);
        for ($y = 0; $y < $size; $y++) {
            $mix = array_map(fn (int $a, int $b) => (int) ($a + ($b - $a) * $y / $size), $high, $low);
            imageline($image, 0, $y, $size, $y, imagecolorallocate($image, ...$mix));
        }
        imagefilledellipse($image, (int) ($size * 0.7), (int) ($size * 0.32), 300, 300, imagecolorallocate($image, ...$sun));
        foreach ([[$far, 0.5, 0.13, 5.1], [$middle, 0.64, 0.09, 3.7], [$near, 0.8, 0.06, 2.3]] as $i => [$colour, $height, $peak, $waves]) {
            $points = [0, $size];
            for ($x = 0; $x <= $size; $x += 12) {
                $at = $x / $size * $waves + $shift + $i;
                array_push($points, $x, (int) ($size * ($height - $peak * (0.6 * abs(sin($at * 1.9)) + 0.4 * sin($at * 4.3 + $i)))));
            }
            imagefilledpolygon($image, [...$points, $size, $size], imagecolorallocate($image, ...$colour));
        }
        // Drawn twice as large and made smaller, so the edges are smooth.
        $small = imagescale($image, $size / 2, $size / 2, IMG_BICUBIC);
        ob_start();
        imagejpeg($small, null, 84);
        $path = 'agencies/'.agency()->id.'/ads/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return $path;
    }

    private static function draw(string $title, string $name): string
    {
        $font = collect(glob(resource_path('fonts/*.ttf')))->first();
        $image = imagecreatetruecolor(720, 460);
        $colour = fn (string $hex) => imagecolorallocate($image, ...sscanf($hex, '#%02x%02x%02x'));
        imagefilledrectangle($image, 0, 0, 720, 460, $colour('#EDF8F3'));
        imagefilledrectangle($image, 0, 0, 720, 78, $colour('#0B3B2F'));
        imagefilledrectangle($image, 40, 120, 210, 330, $colour('#B6E7D5'));
        imagettftext($image, 22, 0, 40, 50, $colour('#FFFFFF'), $font, mb_strtoupper($title));
        imagettftext($image, 13, 0, 250, 145, $colour('#79847E'), $font, 'Name');
        imagettftext($image, 22, 0, 250, 180, $colour('#0E1A15'), $font, $name);
        imagettftext($image, 13, 0, 250, 235, $colour('#79847E'), $font, 'Issued for the demo agency');
        imagettftext($image, 44, 14, 250, 400, $colour('#FF6B4A'), $font, 'SAMPLE');
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
