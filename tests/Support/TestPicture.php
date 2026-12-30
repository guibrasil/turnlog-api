<?php

declare(strict_types=1);

namespace Tests\Support;

use GdImage;

/**
 * Draws small pictures, so that no real photo is needed. Compare colors with
 * colorAt(), never bytes, because each server's GD saves them a little differently.
 */
final class TestPicture
{
    private const array COLORS = [
        'red' => [220, 20, 20],
        'green' => [20, 200, 20],
        'blue' => [20, 20, 220],
        'yellow' => [230, 220, 20],
        'white' => [255, 255, 255],
    ];

    public static function jpeg(int $width = 40, int $height = 40, string $color = 'red'): string
    {
        return self::encode(self::canvas($width, $height, $color), imagejpeg(...));
    }

    public static function png(int $width = 40, int $height = 40, string $color = 'red'): string
    {
        return self::encode(self::canvas($width, $height, $color), imagepng(...));
    }

    public static function gif(): string
    {
        return self::encode(self::canvas(40, 40, 'red'), imagegif(...));
    }

    public static function transparentPng(): string
    {
        $canvas = imagecreatetruecolor(40, 40);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));

        return self::encode($canvas, imagepng(...));
    }

    /** A wide picture, or a tall one, with a square of another color in the middle. */
    public static function withMiddle(int $width, int $height, string $sides, string $middle): string
    {
        $canvas = self::canvas($width, $height, $sides);
        $side = min($width, $height);
        $left = intdiv($width - $side, 2);
        $top = intdiv($height - $side, 2);
        imagefilledrectangle($canvas, $left, $top, $left + $side - 1, $top + $side - 1, self::color($canvas, $middle));

        return self::encode($canvas, imagejpeg(...));
    }

    /** @param array{string, string, string, string} $colors top left, top right, bottom left, bottom right */
    public static function withCorners(array $colors, int $side = 80): string
    {
        $canvas = self::canvas($side, $side, 'white');
        $half = intdiv($side, 2);

        foreach ($colors as $index => $color) {
            $left = ($index % 2) * $half;
            $top = intdiv($index, 2) * $half;
            imagefilledrectangle($canvas, $left, $top, $left + $half - 1, $top + $half - 1, self::color($canvas, $color));
        }

        return self::encode($canvas, imagejpeg(...));
    }

    /** Adds what a phone's camera does: its maker, a place and how the phone was held. */
    public static function withCameraDetails(string $jpeg, int $orientation = 1): string
    {
        $maker = "TurnlogCam\0";
        $makerAt = 8 + 2 + 3 * 12 + 4;
        $placeAt = $makerAt + strlen($maker) + 1;
        $latitudeAt = $placeAt + 2 + 2 * 12 + 4;

        $details = "II*\0".pack('V', 8)
            .pack('v', 3)
            .pack('vvVV', 0x010F, 2, strlen($maker), $makerAt)
            .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            .pack('vvVV', 0x8825, 4, 1, $placeAt)
            .pack('V', 0)
            .$maker."\0"
            .pack('v', 2)
            .pack('vvV', 0x0001, 2, 2)."N\0\0\0"
            .pack('vvVV', 0x0002, 5, 3, $latitudeAt)
            .pack('V', 0)
            .pack('V6', 51, 1, 30, 1, 0, 1);
        $segment = "Exif\0\0".$details;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2);
    }

    /** Only the first bytes of a PNG, which say how large it would be. */
    public static function pngClaiming(int $width, int $height): string
    {
        $header = 'IHDR'.pack('NNC5', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1A\n".pack('N', 13).$header.pack('N', crc32($header));
    }

    /** Only the first bytes of an iPhone photo. */
    public static function heic(): string
    {
        return pack('N', 24).'ftypheic'.pack('N', 0).'mif1heic'.str_repeat("\0", 200);
    }

    /** The name of the closest color, from 0 to 1 across and down. */
    public static function colorAt(string $image, float $across, float $down): string
    {
        $picture = imagecreatefromstring($image);
        $pixel = imagecolorsforindex($picture, imagecolorat(
            $picture,
            (int) (imagesx($picture) * $across),
            (int) (imagesy($picture) * $down),
        ));
        $distances = array_map(
            fn (array $color): int => abs($color[0] - $pixel['red']) + abs($color[1] - $pixel['green']) + abs($color[2] - $pixel['blue']),
            self::COLORS,
        );

        return (string) array_search(min($distances), $distances, true);
    }

    private static function canvas(int $width, int $height, string $color): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, self::color($canvas, $color));

        return $canvas;
    }

    private static function color(GdImage $canvas, string $name): int
    {
        return imagecolorallocate($canvas, ...self::COLORS[$name]);
    }

    /** @param callable(GdImage): bool $save */
    private static function encode(GdImage $canvas, callable $save): string
    {
        ob_start();
        $save($canvas);

        return (string) ob_get_clean();
    }
}
