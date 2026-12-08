<?php

namespace App\Services;

use GdImage;
use Throwable;

/**
 * Shrinks a JPG/PNG photo and wraps it in a one-page PDF, so voucher evidence takes a few hundred KB instead of
 * several MB. Pure PHP + GD (no extra packages).
 *
 * The photo is flattened onto white (PNG transparency), turned upright using its EXIF orientation (phones store
 * portrait shots sideways), scaled so the longest side is at most MAX_SIDE pixels, and re-encoded as a JPEG. The JPEG
 * stream is then embedded unchanged in a minimal PDF whose page has the picture's own shape.
 *
 * imageToPdf() never throws: it returns null whenever it cannot do the job (GD missing, unreadable image, too many
 * pixels for the available memory) and the caller then keeps the original file.
 */
class AttachmentCompressor
{
    /** Longest side of the stored picture, in pixels (readable for a photographed document). */
    public const MAX_SIDE = 1600;

    public const JPEG_QUALITY = 80;

    /** Refuse pictures with more pixels than this (decoding them could exhaust PHP memory). Tests may lower it. */
    public static int $maxPixels = 50_000_000;

    public static function imageToPdf(string $bytes): ?string
    {
        try {
            if (! extension_loaded('gd') || ! function_exists('imagecreatefromstring')) {
                return null;
            }

            $info = @getimagesizefromstring($bytes);
            if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                return null;
            }

            [$width, $height] = $info;
            if ($width < 1 || $height < 1 || $width * $height > self::$maxPixels || ! self::fitsInMemory($width, $height)) {
                return null;
            }

            $source = @imagecreatefromstring($bytes);
            if (! $source instanceof GdImage) {
                return null;
            }

            $orientation = $info[2] === IMAGETYPE_JPEG ? self::jpegOrientation($bytes) : 1;

            $scale = min(1.0, self::MAX_SIDE / max($width, $height));
            $targetW = max(1, (int) round($width * $scale));
            $targetH = max(1, (int) round($height * $scale));

            // Resample onto a white canvas in one step: this scales and flattens any transparency.
            $canvas = imagecreatetruecolor($targetW, $targetH);
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
            unset($source);

            $canvas = self::applyOrientation($canvas, $orientation);

            ob_start();
            imageinterlace($canvas, false);
            $ok = imagejpeg($canvas, null, self::JPEG_QUALITY);
            $jpeg = (string) ob_get_clean();
            $finalW = imagesx($canvas);
            $finalH = imagesy($canvas);
            unset($canvas);

            return $ok && $jpeg !== '' ? self::pdf($jpeg, $finalW, $finalH) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Rotate/flip an image so it is upright for an EXIF orientation value (1-8). */
    public static function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        $result = match ($orientation) {
            2 => self::flip($image, IMG_FLIP_HORIZONTAL),
            3 => imagerotate($image, 180, 0),
            4 => self::flip($image, IMG_FLIP_VERTICAL),
            5 => imagerotate(self::flip($image, IMG_FLIP_HORIZONTAL), 90, 0),
            6 => imagerotate($image, -90, 0),
            7 => imagerotate(self::flip($image, IMG_FLIP_HORIZONTAL), -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $result instanceof GdImage ? $result : $image;
    }

    /** The EXIF orientation (1-8) of a JPEG, read without the exif extension. 1 when absent or unreadable. */
    public static function jpegOrientation(string $bytes): int
    {
        try {
            $length = strlen($bytes);
            if ($length < 4 || ! str_starts_with($bytes, "\xFF\xD8")) {
                return 1;
            }

            $pos = 2;
            while ($pos + 4 <= $length && $bytes[$pos] === "\xFF") {
                $marker = ord($bytes[$pos + 1]);

                if ($marker === 0xD8 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                    $pos += 2;

                    continue;
                }
                if ($marker === 0xDA || $marker === 0xD9) {
                    return 1; // image data starts: no EXIF block found
                }

                $size = self::read($bytes, $pos + 2, 2, false);
                if ($marker === 0xE1 && substr($bytes, $pos + 4, 6) === "Exif\0\0") {
                    return self::exifOrientation($bytes, $pos + 10);
                }
                $pos += 2 + $size;
            }
        } catch (Throwable) {
            // fall through
        }

        return 1;
    }

    private static function exifOrientation(string $bytes, int $tiff): int
    {
        $byteOrder = substr($bytes, $tiff, 2);
        if ($byteOrder !== 'II' && $byteOrder !== 'MM') {
            return 1;
        }
        $little = $byteOrder === 'II';

        $ifd = $tiff + self::read($bytes, $tiff + 4, 4, $little);
        $entries = self::read($bytes, $ifd, 2, $little);

        for ($i = 0; $i < min($entries, 64); $i++) {
            $entry = $ifd + 2 + 12 * $i;
            if (self::read($bytes, $entry, 2, $little) === 0x0112) {
                $value = self::read($bytes, $entry + 8, 2, $little);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    /** Read an unsigned 16/32-bit integer; throws when the data is too short (callers treat that as "no EXIF"). */
    private static function read(string $bytes, int $offset, int $size, bool $little): int
    {
        $chunk = substr($bytes, $offset, $size);
        if (strlen($chunk) !== $size) {
            throw new \RuntimeException('Truncated data');
        }

        $format = $size === 2 ? ($little ? 'v' : 'n') : ($little ? 'V' : 'N');

        return unpack($format, $chunk)[1];
    }

    private static function flip(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    /** True when decoding a picture of this size should fit in the remaining PHP memory (about 3 pixel buffers). */
    private static function fitsInMemory(int $width, int $height): bool
    {
        $limit = self::memoryLimitBytes();
        if ($limit < 0) {
            return true;
        }

        return $width * $height * 4 * 3 < ($limit - memory_get_usage(true)) * 0.8;
    }

    private static function memoryLimitBytes(): int
    {
        $value = trim((string) ini_get('memory_limit'));
        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /** A one-page PDF whose page is the shape of the picture (longest side = A4's 842 pt) with the JPEG embedded as-is. */
    private static function pdf(string $jpeg, int $width, int $height): string
    {
        $scale = 842 / max($width, $height);
        $pageW = sprintf('%.2f', $width * $scale);
        $pageH = sprintf('%.2f', $height * $scale);
        $draw = "q {$pageW} 0 0 {$pageH} 0 0 cm /Im0 Do Q";

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageW} {$pageH}] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>",
            4 => "<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg).' >>'."\nstream\n".$jpeg."\nendstream",
            5 => '<< /Length '.strlen($draw).' >>'."\nstream\n".$draw."\nendstream",
        ];

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($out);
            $out .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($out);
        $out .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";
        foreach ($offsets as $offset) {
            $out .= sprintf('%010d 00000 n ', $offset)."\n";
        }

        return $out.'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n".'startxref'."\n".$xref."\n".'%%EOF'."\n";
    }
}
