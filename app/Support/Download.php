<?php

namespace App\Support;

use App\Exports\SheetExport;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Files that people download, made on the spot. */
final class Download
{
    /** @param array<int, array<int, mixed>> $rows The first row is the header. */
    public static function sheet(array $rows, string $title, string $name): Response
    {
        return self::made(Excel::raw(new SheetExport($rows, $title), ExcelFormat::XLSX), $name, 'xlsx');
    }

    /** @param array<int, array<int, mixed>> $rows The first row is the header. */
    public static function csv(array $rows, string $name): Response
    {
        $file = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($file, $row, escape: '');
        }
        rewind($file);

        return self::made((string) stream_get_contents($file), $name, 'csv');
    }

    /** A file that a service already made. The date goes in the name. */
    public static function made(string $bytes, string $name, string $format): Response
    {
        return self::file($bytes, $name.'-'.agency()->today()->toDateString().'.'.$format, $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public static function pdf(string $bytes, string $name): Response
    {
        return self::file($bytes, $name, 'application/pdf', 'inline');
    }

    public static function png(string $bytes, string $name): Response
    {
        return self::file($bytes, $name, 'image/png');
    }

    /**
     * A file that someone gave us. Only pictures, PDFs, sound and film open in
     * the browser. Anything else could carry a script, so it is downloaded.
     */
    public static function stored(string $path, string $name, bool $isDownload = false): SymfonyResponse
    {
        $disk = Storage::disk(config('travelsetu.private_disk'));
        abort_unless($disk->exists($path), 404);
        $type = (string) $disk->mimeType($path);
        $isMedia = preg_match('#^(application/ogg|(audio|video)/[\w.+-]+)$#', $type) === 1;
        $opens = ! $isDownload && ($isMedia || in_array($type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'], true));
        $headers = ['Cache-Control' => 'private, no-store', 'Content-Type' => $opens ? $type : 'application/octet-stream'];

        return $opens && $isMedia ? self::media($disk, $path, $name, $headers) : $disk->response($path, $name, $headers, $opens ? 'inline' : 'attachment');
    }

    /** Browsers fetch sound and film in pieces, and Safari plays nothing when it can't. */
    private static function media(FilesystemAdapter $disk, string $path, string $name, array $headers): BinaryFileResponse
    {
        $isOurs = $disk->getAdapter() instanceof LocalFilesystemAdapter;
        $file = $isOurs ? $disk->path($path) : tempnam(sys_get_temp_dir(), 'media');
        $isOurs || file_put_contents($file, $disk->readStream($path));

        return (new BinaryFileResponse($file, 200, $headers))->setContentDisposition('inline', $name, str_replace(['%', '/', '\\'], '', Str::ascii($name)))->deleteFileAfterSend(! $isOurs);
    }

    private static function file(string $bytes, string $name, string $type, string $how = 'attachment'): Response
    {
        return response($bytes, 200, ['Content-Type' => $type, 'Content-Disposition' => $how.'; filename="'.str_replace('"', '', $name).'"', 'Cache-Control' => 'private, no-store']);
    }
}
