<?php

namespace App\Services\Kyc;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Reads the text off an uploaded document with Tesseract, a program inside
 * our own container: the photo is never sent to any outside service, and the
 * working copies are deleted as soon as it has been read.
 *
 * A photo may be sideways, so it is read again turned until $enough is happy
 * with the text, inside one time budget.
 */
class DocumentReader
{
    /** The job is given 80 seconds; one reading may still be running when this runs out. */
    private const BUDGET_SECONDS = 55;

    private const PASS_SECONDS = 20;

    /** Beyond this a photo would take too much memory to open. */
    private const MAX_PIXELS = 50_000_000;

    private const LONG_SIDE = 1800;

    public static function available(): bool
    {
        $finder = new ExecutableFinder;

        return $finder->find('tesseract') !== null && $finder->find('pdftoppm') !== null;
    }

    /**
     * @param  callable(string): bool  $enough  whether this text settles it
     * @return string the text of the last reading, or of the one that settled it
     *
     * @throws LockedDocumentException a PDF that needs a password
     * @throws RuntimeException when it could not be read at all, or not in time
     */
    public function read(string $disk, string $path, callable $enough, string $languages = 'eng'): string
    {
        $folder = storage_path('app/kyc-reading/'.Str::random(24));
        mkdir($folder, 0700, true);

        try {
            $contents = Storage::disk($disk)->get($path) ?? throw new RuntimeException('The document file is missing.');
            $file = $folder.'/document';
            file_put_contents($file, $contents);
            $deadline = microtime(true) + self::BUDGET_SECONDS;

            if (str_starts_with($contents, '%PDF')) {
                unset($contents);
                $text = $this->pdfText($file);

                // A certificate downloaded from a portal carries its text.
                if ($enough($text)) {
                    return $text;
                }

                $file = $this->pdfPage($file, $folder);
            }

            return $this->photoText($file, $folder, $enough, $languages, $deadline);
        } finally {
            foreach (glob($folder.'/*') ?: [] as $left) {
                @unlink($left);
            }
            @rmdir($folder);
        }
    }

    private function pdfText(string $file): string
    {
        $result = Process::timeout(self::PASS_SECONDS)->run(['pdftotext', '-l', '3', $file, '-']);

        if (str_contains(strtolower($result->errorOutput()), 'password')) {
            throw new LockedDocumentException('The PDF is locked with a password.');
        }

        return $result->output();
    }

    private function pdfPage(string $file, string $folder): string
    {
        Process::timeout(self::PASS_SECONDS)
            ->run(['pdftoppm', '-r', '170', '-f', '1', '-l', '1', '-singlefile', '-jpeg', $file, $folder.'/page'])
            ->throw();

        return $folder.'/page.jpg';
    }

    /** @param  callable(string): bool  $enough */
    private function photoText(string $file, string $folder, callable $enough, string $languages, float $deadline): string
    {
        $size = @getimagesize($file);

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new RuntimeException('The photo could not be opened.');
        }

        $photo = @imagecreatefromstring((string) file_get_contents($file)) ?: throw new RuntimeException('The photo could not be opened.');
        $scale = self::LONG_SIDE / max($size[0], $size[1]);
        $photo = imagescale($photo, max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale)), IMG_BICUBIC) ?: $photo;
        imagefilter($photo, IMG_FILTER_GRAYSCALE);

        // A phone notes which way it was held; those that do not are turned below.
        $turned = match ((int) (@exif_read_data($file)['Orientation'] ?? 1)) {
            3 => 180, 6 => 270, 8 => 90, default => 0,
        };
        $text = '';

        // 3 = a page laid out in blocks, 11 = scattered words, as on a card.
        foreach ([[0, 3], [0, 11], [90, 11], [270, 11], [180, 11]] as [$angle, $layout]) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Reading the document took too long.');
            }

            $rotation = ($angle + $turned) % 360;
            $copy = $rotation === 0 ? $photo : imagerotate($photo, $rotation, imagecolorallocate($photo, 255, 255, 255) ?: 0);
            imagepng($copy, $folder.'/turned.png', 1);

            $text = Process::timeout(self::PASS_SECONDS)
                ->env(['OMP_THREAD_LIMIT' => '1'])
                ->run(['tesseract', $folder.'/turned.png', 'stdout', '-l', $languages, '--psm', (string) $layout])
                ->throw()
                ->output();

            if ($enough($text)) {
                break;
            }
        }

        return $text;
    }
}
