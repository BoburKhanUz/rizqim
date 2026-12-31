<?php

namespace App\Domain\MenuPhoto;

use App\Domain\MenuPhoto\Reader\MenuPicture;
use GdImage;

/**
 * An uploaded photo of a menu, drawn again as our own JPEG: whatever the file carried besides the picture (where and with
 * what it was taken, a preview, anything hidden in it) stays behind. Its size is read before a pixel is unpacked, so a small
 * file that unpacks to gigabytes is refused unopened.
 */
final class PhotoFile
{
    /** The long side of what may be sent, and of what is kept */
    public const SIDE_MAX = 2600;

    private const SIDE_KEPT = 2576;

    private const QUALITY = 88;

    private const DECODERS = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];

    /**
     * @throws PhotoRefused
     */
    public static function clean(string $bytes): MenuPicture
    {
        $size = @getimagesizefromstring($bytes);
        $decoder = is_array($size) ? (self::DECODERS[$size[2]] ?? null) : null;
        if (!is_array($size) || $decoder === null) {
            throw new PhotoRefused('Rasm JPG, PNG yoki WebP bo\'lishi kerak.');
        }
        if ($size[0] < 1 || $size[1] < 1 || max($size[0], $size[1]) > self::SIDE_MAX) {
            throw new PhotoRefused('Rasm juda katta: uzun tomoni ko\'pi bilan ' . self::SIDE_MAX . ' nuqta bo\'lishi mumkin.');
        }
        if (!function_exists($decoder)) {
            throw new PhotoRefused('Bu turdagi rasm qabul qilinmaydi. JPG yoki PNG rasm yuklang.');
        }

        $image = @imagecreatefromstring($bytes);
        if (!$image instanceof GdImage) {
            throw new PhotoRefused("Rasm ochilmadi. Uni qaytadan oling yoki boshqasini yuklang.");
        }
        $image = self::upright($image, $size[2] === IMAGETYPE_JPEG ? self::orientation($bytes) : 1);

        $scale = min(1, self::SIDE_KEPT / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        // On white: a JPEG has no see-through parts
        $page = imagecreatetruecolor($width, $height);
        imagefill($page, 0, 0, (int) imagecolorallocate($page, 255, 255, 255));
        imagecopyresampled($page, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($page, null, self::QUALITY);

        return new MenuPicture((string) ob_get_clean(), $width, $height);
    }

    /** The picture as the phone's screen showed it: a camera often stores it lying and says so in the file's notes. */
    private static function upright(GdImage $image, int $orientation): GdImage
    {
        // How each value is put right: mirrored first, then turned (degrees counterclockwise)
        [$mirror, $turn] = [2 => [true, 0], 3 => [false, 180], 4 => [true, 180], 5 => [true, 90], 6 => [false, 270], 7 => [true, 270], 8 => [false, 90]][$orientation] ?? [false, 0];
        if ($mirror) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $turned = $turn !== 0 ? imagerotate($image, $turn, 0) : $image;

        return $turned instanceof GdImage ? $turned : $image;
    }

    /**
     * The orientation (1..8) out of a JPEG's EXIF notes; 1 when there are none. Read here: the server image has no `exif`
     * extension.
     */
    private static function orientation(string $jpeg): int
    {
        $at = 2;
        while (strlen($jpeg) >= $at + 4 && $jpeg[$at] === "\xFF") {
            $marker = ord($jpeg[$at + 1]);
            $length = self::number($jpeg, $at + 2, 2, false);
            if ($marker === 0xDA || $length < 2) {
                break;
            }
            if ($marker === 0xE1 && substr($jpeg, $at + 4, 6) === "Exif\0\0") {
                return self::orientationTag(substr($jpeg, $at + 10, $length - 8));
            }
            $at += 2 + $length;
        }

        return 1;
    }

    /** Tag 0x0112 of the first directory of a TIFF block */
    private static function orientationTag(string $tiff): int
    {
        $little = str_starts_with($tiff, 'II');
        $directory = self::number($tiff, 4, 4, $little);
        for ($i = 0, $entries = min(200, self::number($tiff, $directory, 2, $little)); $i < $entries; $i++) {
            $entry = $directory + 2 + 12 * $i;
            if (self::number($tiff, $entry, 2, $little) === 0x0112) {
                $value = self::number($tiff, $entry + 8, 2, $little);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    /** An unsigned number of 2 or 4 bytes; 0 past the end */
    private static function number(string $bytes, int $at, int $length, bool $little): int
    {
        $part = substr($bytes, $at, $length);
        if (strlen($part) !== $length) {
            return 0;
        }

        return (int) hexdec(bin2hex($little ? strrev($part) : $part));
    }
}
