<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ErrorCode;
use App\Exceptions\PictureRefusedException;
use GdImage;
use SensitiveParameter;

/**
 * Makes the picture we keep: the middle of the original as a square JPEG, the
 * right way up. It is drawn again from the pixels, so the place, the date and
 * the camera that photos carry are left behind.
 */
final class SquarePicture
{
    /** An open picture takes 4 bytes of memory for each pixel, however small its file is. */
    public const int MAX_PIXELS = 4096 * 4096;

    private const int MAX_SIDE = 1024;

    private const int QUALITY = 85;

    /** @throws PictureRefusedException */
    public static function from(#[SensitiveParameter] string $image): string
    {
        $type = self::checkedType($image);
        $original = @imagecreatefromstring($image);

        if ($original === false) {
            throw new PictureRefusedException(ErrorCode::ImageNotSupported);
        }

        // Turned after it is made smaller, which needs much less memory.
        $square = self::turnUpright(
            self::middleOf($original),
            $type === IMAGETYPE_JPEG ? self::orientationOf($image) : 1,
        );

        return self::encode($square);
    }

    /** Reads only the first bytes, so a small file that opens into a huge picture is never opened. */
    private static function checkedType(#[SensitiveParameter] string $image): int
    {
        [$width, $height, $type] = @getimagesizefromstring($image) ?: [0, 0, IMAGETYPE_UNKNOWN];

        if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $width < 1 || $height < 1) {
            throw new PictureRefusedException(ErrorCode::ImageNotSupported);
        }

        if ($width * $height > self::MAX_PIXELS) {
            throw new PictureRefusedException(ErrorCode::FileTooLarge);
        }

        return $type;
    }

    private static function middleOf(GdImage $original): GdImage
    {
        $width = imagesx($original);
        $height = imagesy($original);
        $cropped = min($width, $height);
        $side = min($cropped, self::MAX_SIDE);

        // JPEG has no transparency, so what is transparent becomes white.
        $square = imagecreatetruecolor($side, $side);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled(
            $square,
            $original,
            dst_x: 0,
            dst_y: 0,
            src_x: intdiv($width - $cropped, 2),
            src_y: intdiv($height - $cropped, 2),
            dst_width: $side,
            dst_height: $side,
            src_width: $cropped,
            src_height: $cropped,
        );

        return $square;
    }

    /** Cameras save the picture as the sensor sees it, with a number from 1 to 8 for how to turn it. */
    private static function orientationOf(#[SensitiveParameter] string $jpeg): int
    {
        $file = fopen('php://memory', 'r+b');
        fwrite($file, $jpeg);
        rewind($file);
        $details = @exif_read_data($file);
        fclose($file);

        $orientation = $details['Orientation'] ?? 1;

        return is_int($orientation) ? $orientation : 1;
    }

    private static function turnUpright(GdImage $square, int $orientation): GdImage
    {
        match ($orientation) {
            2, 5, 7 => imageflip($square, IMG_FLIP_HORIZONTAL),
            4 => imageflip($square, IMG_FLIP_VERTICAL),
            default => null,
        };

        // GD turns to the left.
        $degrees = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        return $degrees === 0 ? $square : imagerotate($square, $degrees, 0);
    }

    private static function encode(GdImage $picture): string
    {
        $file = fopen('php://memory', 'r+b');
        imagejpeg($picture, $file, self::QUALITY);
        rewind($file);

        return stream_get_contents($file);
    }
}
