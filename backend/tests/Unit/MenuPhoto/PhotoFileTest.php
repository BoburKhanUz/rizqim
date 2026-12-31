<?php

namespace Tests\Unit\MenuPhoto;

use App\Domain\MenuPhoto\PhotoFile;
use App\Domain\MenuPhoto\PhotoRefused;
use App\Domain\MenuPhoto\Reader\MenuPicture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An uploaded photo is drawn again: upright, within the size, without anything the file carried besides the picture. */
class PhotoFileTest extends TestCase
{
    /** A picture whose upper left quarter is red, as a file of the given kind */
    private function file(int $width, int $height, string $as = 'imagejpeg'): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), intdiv($height, 2), (int) imagecolorallocate($image, 255, 0, 0));
        ob_start();
        $as($image);

        return (string) ob_get_clean();
    }

    /** The notes a phone writes into a JPEG: the orientation, and a text that must not survive */
    private function withNotes(string $jpeg, int $orientation, bool $little): string
    {
        $two = $little ? 'v' : 'n';
        $four = $little ? 'V' : 'N';
        $tiff = ($little ? 'II' : 'MM') . pack($two, 42) . pack($four, 8) . pack($two, 2)
            . pack($two, 0x010F) . pack($two, 2) . pack($four, 4) . "SECR"
            . pack($two, 0x0112) . pack($two, 3) . pack($four, 1) . pack($two, $orientation) . pack($two, 0)
            . pack($four, 0) . 'SECRET-PLACE 41.31,69.24';
        $exif = "Exif\0\0" . $tiff;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }

    /**
     * The corner the red quarter is in: "top left"...
     */
    private function redCorner(MenuPicture $picture): string
    {
        $image = imagecreatefromstring($picture->jpeg);
        $this->assertNotFalse($image);
        foreach (['top' => 0.2, 'bottom' => 0.8] as $row => $y) {
            foreach (['left' => 0.2, 'right' => 0.8] as $column => $x) {
                $color = imagecolorsforindex($image, (int) imagecolorat($image, (int) ($picture->width * $x), (int) ($picture->height * $y)));
                if ($color['red'] > 200 && $color['green'] < 80) {
                    return "{$row} {$column}";
                }
            }
        }

        return 'nowhere';
    }

    /**
     * @return array<string, array{int, string, bool}>  EXIF orientation, where the upper left corner of the stored picture belongs, whether the sides change places
     */
    public static function orientations(): array
    {
        return [
            'as it is' => [1, 'top left', false],
            'mirrored' => [2, 'top right', false],
            'upside down' => [3, 'bottom right', false],
            'upside down, mirrored' => [4, 'bottom left', false],
            'lying, mirrored' => [5, 'top left', true],
            'lying on its left side' => [6, 'top right', true],
            'lying on the other side, mirrored' => [7, 'bottom right', true],
            'lying on its right side' => [8, 'bottom left', true],
        ];
    }

    #[DataProvider('orientations')]
    public function test_a_photo_stands_upright_and_loses_its_notes(int $orientation, string $corner, bool $turned): void
    {
        foreach ([true, false] as $little) {
            $file = $this->withNotes($this->file(200, 100), $orientation, $little);
            $picture = PhotoFile::clean($file);

            $this->assertSame($corner, $this->redCorner($picture));
            $this->assertSame($turned ? [100, 200] : [200, 100], [$picture->width, $picture->height]);
            $this->assertStringNotContainsString('SECRET', $picture->jpeg);
            $this->assertStringNotContainsString('Exif', $picture->jpeg);
        }
    }

    public function test_other_kinds_and_sizes(): void
    {
        foreach (['imagepng', 'imagewebp'] as $kind) {
            if (function_exists($kind)) {
                $picture = PhotoFile::clean($this->file(120, 80, $kind));
                $this->assertSame([120, 80, 'top left', "\xFF\xD8"], [$picture->width, $picture->height, $this->redCorner($picture), substr($picture->jpeg, 0, 2)]);
            }
        }
        $picture = PhotoFile::clean($this->file(2600, 1300));
        $this->assertSame([2576, 1288], [$picture->width, $picture->height]);
    }

    /**
     * @return array<string, array{\Closure(): string}>
     */
    public static function refused(): array
    {
        // A PNG header alone: it says 60000×60000, and would take 14 GB to open
        $bomb = "\x89PNG\r\n\x1A\n" . pack('N', 13) . 'IHDR' . pack('NN', 60000, 60000) . "\x08\x02\0\0\0" . pack('N', 0);

        return [
            'nothing' => [fn () => ''],
            'a text' => [fn () => '<?php echo 1;'],
            'a gif' => [fn () => (function () {
                ob_start();
                imagegif(imagecreatetruecolor(10, 10));

                return (string) ob_get_clean();
            })()],
            'a bomb' => [fn () => $bomb],
            'a header without a picture' => [fn () => substr($bomb, 0, 16) . pack('NN', 100, 100) . substr($bomb, 24)],
        ];
    }

    /**
     * @param  \Closure(): string  $file
     */
    #[DataProvider('refused')]
    public function test_what_is_no_photo_is_refused(\Closure $file): void
    {
        $this->expectException(PhotoRefused::class);
        PhotoFile::clean($file());
    }

    public function test_a_photo_with_a_side_too_long_is_refused(): void
    {
        $this->expectExceptionMessage('2600');
        PhotoFile::clean($this->file(2601, 20));
    }

    /** The Claude API's own rule for a picture too large for it (its guide "vision coordinates"). */
    public function test_the_size_the_reader_sees(): void
    {
        $this->assertSame([900, 1200], MenuPicture::fit(900, 1200), 'small enough as it is');
        foreach ([[1950, 2576], [2576, 1950], [2576, 1288], [2576, 2576], [2576, 300]] as [$width, $height]) {
            [$w, $h] = MenuPicture::fit($width, $height);
            $this->assertLessThanOrEqual(2576, max((int) ceil($w / 28), (int) ceil($h / 28)) * 28);
            $this->assertLessThanOrEqual(4784, ceil($w / 28) * ceil($h / 28));
            $this->assertEqualsWithDelta($width / $height, $w / $h, 0.01);
        }
        [$w, $h] = MenuPicture::fit(1950, 2576);
        $this->assertGreaterThan(4500, ceil($w / 28) * ceil($h / 28), 'no smaller than it must be');

        $fitted = PhotoFile::clean($this->file(1950, 2576))->fitted();
        $this->assertSame([$w, $h], [$fitted->width, $fitted->height]);
        $this->assertSame([$w, $h], array_slice((array) getimagesizefromstring($fitted->jpeg), 0, 2));
        $this->assertSame('top left', $this->redCorner($fitted));
    }
}
