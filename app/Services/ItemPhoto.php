<?php

namespace App\Services;

use App\Models\Item;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The one optional photo of an Item: re-encoded as a small JPEG and kept on the private disk. */
class ItemPhoto
{
    public const DISK = 'local';

    public const DIRECTORY = 'item-photos';

    private const MAX_SIDE = 800;

    private const MAX_PIXELS = 25_000_000;

    /** Stores the picture and returns its path, or null when the bytes are not a usable JPG/PNG. */
    public static function store(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            return null;
        }

        [$width, $height] = $info;
        $scale = min(1.0, self::MAX_SIDE / max($width, $height));
        $canvas = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), $width, $height);
        unset($source);

        if ($info[2] === IMAGETYPE_JPEG) {
            $canvas = AttachmentCompressor::applyOrientation($canvas, AttachmentCompressor::jpegOrientation($bytes));
        }

        ob_start();
        imagejpeg($canvas, null, 82);
        $jpeg = (string) ob_get_clean();

        $path = self::DIRECTORY.'/'.Str::random(40).'.jpg';

        return $jpeg !== '' && Storage::disk(self::DISK)->put($path, $jpeg) ? $path : null;
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public static function url(Item $item): ?string
    {
        // The file name is part of the address, so a replaced photo is never served from the browser's cache.
        return $item->photo_path ? route('sms.item-photo', ['item' => $item->getKey(), 'v' => substr(md5($item->photo_path), 0, 8)]) : null;
    }
}
