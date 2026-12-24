<?php

namespace App\Support;

use App\Exceptions\UserFacing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores marketing pictures (logos, cover and day photos). They are resized and
 * saved again as JPEG or PNG, which also removes location data from phone photos.
 */
final class Images
{
    private const MAX_SIDE = 1600;

    /** @return string path on the public disk */
    public static function store(UploadedFile $file, string $folder, bool $keepTransparency = false): string
    {
        $source = @imagecreatefromstring((string) $file->get());
        if ($source === false) {
            throw new UserFacing('This picture could not be read. Use a JPG, PNG or WebP file.');
        }

        $source = self::upright($source, $file);
        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        [$w, $h] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];

        $image = imagecreatetruecolor($w, $h);
        if ($keepTransparency) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        } else {
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        }
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        $keepTransparency ? imagepng($image, null, 7) : imagejpeg($image, null, 82);
        $bytes = (string) ob_get_clean();

        $path = 'agencies/'.agency()->id."/{$folder}/".Str::uuid().($keepTransparency ? '.png' : '.jpg');
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    public static function url(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** The picture itself, for PDF and Word files that can't load a link. */
    public static function inline(?string $path): ?string
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $type = str_ends_with($path, '.png') ? 'png' : 'jpeg';

        return "data:image/{$type};base64,".base64_encode((string) Storage::disk('public')->get($path));
    }

    /** Only paths that belong to the current agency may be put in a document. */
    public static function isOwn(?string $path): bool
    {
        return $path === null || (str_starts_with($path, 'agencies/'.agency()->id.'/') && ! str_contains($path, '..'));
    }

    private static function upright(\GdImage $image, UploadedFile $file): \GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }
        $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file->getRealPath())['Orientation'] ?? 0] ?? 0;

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
