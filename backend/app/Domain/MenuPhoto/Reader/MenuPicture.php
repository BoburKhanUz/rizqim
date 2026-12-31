<?php

namespace App\Domain\MenuPhoto\Reader;

use GdImage;
use RuntimeException;

/** A cleaned picture (PhotoFile::clean) as a reader gets it: JPEG bytes and their size in pixels. */
final readonly class MenuPicture
{
    /** The largest picture the reader sees as it is; a larger one it makes smaller itself, and its pixels are no longer ours */
    private const MAX_SIDE = 2576;

    private const MAX_PATCHES = 4784;

    private const PATCH = 28;

    public function __construct(
        public string $jpeg,
        public int $width,
        public int $height,
    ) {}

    /** The same picture, small enough that a place named in pixels means the same to the reader and to us. */
    public function fitted(): self
    {
        [$width, $height] = self::fit($this->width, $this->height);
        if ($width === $this->width && $height === $this->height) {
            return $this;
        }
        $image = imagecreatefromstring($this->jpeg);
        $small = $image instanceof GdImage ? imagescale($image, $width, $height, IMG_BICUBIC) : false;
        if (!$small instanceof GdImage) {
            throw new RuntimeException('The picture of the menu could not be made smaller.');
        }
        ob_start();
        imagejpeg($small, null, 90);

        return new self((string) ob_get_clean(), $width, $height);
    }

    /**
     * The size the Claude API itself would give a picture (its guide "vision coordinates", resized_size): the largest of the
     * same shape within both limits. PHP_ROUND_HALF_EVEN as there.
     *
     * @return array{int, int} width, height
     */
    public static function fit(int $width, int $height): array
    {
        if (self::fits($width, $height)) {
            return [$width, $height];
        }
        if ($height > $width) {
            [$h, $w] = self::fit($height, $width);

            return [$w, $h];
        }
        $aspect = $width / $height;
        $fits = 1;
        $tooLarge = $width;
        while ($fits + 1 < $tooLarge) {
            $middle = intdiv($fits + $tooLarge, 2);
            if (self::fits($middle, self::side($middle / $aspect))) {
                $fits = $middle;
            } else {
                $tooLarge = $middle;
            }
        }

        return [$fits, self::side($fits / $aspect)];
    }

    private static function fits(int $width, int $height): bool
    {
        $across = intdiv($width + self::PATCH - 1, self::PATCH);
        $down = intdiv($height + self::PATCH - 1, self::PATCH);

        return $across * self::PATCH <= self::MAX_SIDE && $down * self::PATCH <= self::MAX_SIDE && $across * $down <= self::MAX_PATCHES;
    }

    private static function side(float $length): int
    {
        return max(1, (int) round($length, 0, PHP_ROUND_HALF_EVEN));
    }
}
