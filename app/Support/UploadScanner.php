<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Malware check for every file a user uploads: photos (avatar, logo, KYC
 * documents) and PDFs (resumes, KYC documents). Security pass, 7 Dec 2026.
 *
 * - The bytes must really be the type they claim: a JPEG/PNG/WebP that
 *   decodes as an image, or a file that starts with %PDF-.
 * - Photos may not carry script or markup (a PHP or HTML "polyglot" hidden
 *   inside an image).
 * - PDFs may not carry the features malware uses: JavaScript, launch
 *   actions, Flash/rich media or XFA forms. Compressed
 *   streams are unpacked and checked too, since that is where it hides.
 * - When CLAMAV_HOST is set, the file also goes to a ClamAV daemon. If the
 *   daemon cannot be reached the upload is allowed (logged), so an antivirus
 *   outage does not stop sign-ups.
 */
class UploadScanner
{
    /** Bytes of inflated PDF streams checked before giving up (keeps it fast). */
    private const MAX_INFLATED = 20 * 1024 * 1024;

    private const PDF_DANGER = [
        // Not /EmbeddedFiles: ordinary resumes carry "Content Credentials"
        // (C2PA) as an attached file, and an attachment never runs by itself.
        '/JavaScript', '/JS', '/Launch', '/RichMedia', '/XFA', '/SubmitForm', '/ImportData', '/GoToR', '/GoToE',
    ];

    // Long enough that random photo bytes never match by chance (a 3-byte
    // needle like "<?=" turns up in about one 5 MB photo in three).
    private const IMAGE_DANGER = ['<?php', '<script', '<html', '<iframe', 'javascript:'];

    /**
     * Null when the file is clean, else the reason it was refused (for logs).
     */
    public static function problem(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();

        if ($path === false || ! is_readable($path)) {
            return 'unreadable';
        }

        $bytes = (string) file_get_contents($path);
        $isPdf = str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-');
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension === 'pdf' || $isPdf) {
            if (! $isPdf) {
                return 'not a real PDF';
            }

            $problem = self::pdfProblem($bytes);
        } else {
            $problem = self::imageProblem($path, $bytes);
        }

        return $problem ?? self::clamav($path);
    }

    private static function imageProblem(string $path, string $bytes): ?string
    {
        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_AVIF], true)) {
            return 'not a real image';
        }

        $lower = strtolower($bytes);

        foreach (self::IMAGE_DANGER as $needle) {
            if (str_contains($lower, $needle)) {
                return 'script inside image: '.$needle;
            }
        }

        return null;
    }

    private static function pdfProblem(string $bytes): ?string
    {
        $texts = [$bytes];
        $inflated = 0;

        if (preg_match_all('/stream\r?\n(.*?)\r?\n?endstream/s', $bytes, $streams)) {
            foreach ($streams[1] as $stream) {
                $plain = @gzuncompress($stream);

                if ($plain === false) {
                    continue;
                }

                $inflated += strlen($plain);

                if ($inflated > self::MAX_INFLATED) {
                    break;
                }

                $texts[] = $plain;
            }
        }

        foreach ($texts as $text) {
            // PDF names can hide letters as #xx hex escapes (/J#61vaScript).
            $text = preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn ($m) => chr(hexdec($m[1])), $text) ?? $text;

            foreach (self::PDF_DANGER as $name) {
                // The name must end there: /JS must not match /JSomething.
                if (preg_match('#'.preg_quote($name, '#').'(?![A-Za-z0-9])#', $text)) {
                    return 'PDF feature '.$name;
                }
            }
        }

        return null;
    }

    /**
     * ClamAV INSTREAM over TCP; null when clean or when no daemon is set.
     */
    private static function clamav(string $path): ?string
    {
        $host = config('services.clamav.host');

        if (! $host) {
            return null;
        }

        try {
            $socket = @fsockopen($host, (int) config('services.clamav.port', 3310), $errno, $error, 5);

            if ($socket === false) {
                throw new \RuntimeException("connect: $error");
            }

            stream_set_timeout($socket, 30);
            fwrite($socket, "zINSTREAM\0");
            $handle = fopen($path, 'rb');

            while (! feof($handle)) {
                $chunk = fread($handle, 8192);
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }

            fclose($handle);
            fwrite($socket, pack('N', 0));
            $reply = trim((string) fgets($socket), "\0\r\n ");
            fclose($socket);

            if (str_ends_with($reply, 'FOUND')) {
                return 'antivirus: '.$reply;
            }

            if (! str_ends_with($reply, 'OK')) {
                throw new \RuntimeException("reply: $reply");
            }

            return null;
        } catch (Throwable $e) {
            Log::warning('ClamAV scan skipped: '.$e->getMessage());

            return null;
        }
    }
}
