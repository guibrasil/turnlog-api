<?php

declare(strict_types=1);

use App\Enums\ErrorCode;
use App\Exceptions\PictureRefusedException;
use App\Support\SquarePicture;
use Tests\Support\TestPicture;

function refusalOf(string $image): ?ErrorCode
{
    try {
        SquarePicture::from($image);
    } catch (PictureRefusedException $e) {
        return $e->errorCode();
    }

    return null;
}

/** @return array{int, int, int} width, height and type */
function shapeOf(string $image): array
{
    return array_slice(getimagesizefromstring($image), 0, 3);
}

it('saves a JPEG or PNG as a JPEG', function (string $image): void {
    $copy = SquarePicture::from($image);

    expect(shapeOf($copy))->toBe([40, 40, IMAGETYPE_JPEG])
        ->and(TestPicture::colorAt($copy, 0.5, 0.5))->toBe('blue');
})->with([
    'JPEG' => fn (): string => TestPicture::jpeg(color: 'blue'),
    'PNG' => fn (): string => TestPicture::png(color: 'blue'),
]);

it('keeps the middle of a picture that is not square', function (int $width, int $height): void {
    $copy = SquarePicture::from(TestPicture::withMiddle($width, $height, sides: 'red', middle: 'green'));

    expect(shapeOf($copy))->toBe([60, 60, IMAGETYPE_JPEG]);
    foreach ([[0.1, 0.1], [0.9, 0.1], [0.5, 0.5], [0.1, 0.9], [0.9, 0.9]] as [$across, $down]) {
        expect(TestPicture::colorAt($copy, $across, $down))->toBe('green');
    }
})->with(['wide' => [180, 60], 'tall' => [60, 180]]);

it('makes a large picture smaller, and never a small one larger', function (int $side, int $expected): void {
    expect(shapeOf(SquarePicture::from(TestPicture::jpeg($side, $side))))->toBe([$expected, $expected, IMAGETYPE_JPEG]);
})->with([
    'larger' => [1500, 1024],
    'the same' => [1024, 1024],
    'one pixel less' => [1023, 1023],
    'one pixel' => [1, 1],
]);

it('puts the transparent parts on white', function (): void {
    expect(TestPicture::colorAt(SquarePicture::from(TestPicture::transparentPng()), 0.5, 0.5))->toBe('white');
});

it('turns the picture the right way up', function (int $orientation, array $saved): void {
    $copy = SquarePicture::from(TestPicture::withCameraDetails(TestPicture::withCorners($saved), $orientation));

    expect([
        TestPicture::colorAt($copy, 0.2, 0.2),
        TestPicture::colorAt($copy, 0.8, 0.2),
        TestPicture::colorAt($copy, 0.2, 0.8),
        TestPicture::colorAt($copy, 0.8, 0.8),
    ])->toBe(['red', 'green', 'blue', 'yellow']);
})->with([
    'upright' => [1, ['red', 'green', 'blue', 'yellow']],
    'mirrored' => [2, ['green', 'red', 'yellow', 'blue']],
    'upside down' => [3, ['yellow', 'blue', 'green', 'red']],
    'upside down and mirrored' => [4, ['blue', 'yellow', 'red', 'green']],
    'on its side and mirrored' => [5, ['red', 'blue', 'green', 'yellow']],
    'on its left side' => [6, ['green', 'yellow', 'red', 'blue']],
    'on its other side and mirrored' => [7, ['yellow', 'green', 'blue', 'red']],
    'on its right side' => [8, ['blue', 'red', 'yellow', 'green']],
    'an unknown value' => [9, ['red', 'green', 'blue', 'yellow']],
]);

it('leaves out the place and the camera', function (): void {
    $photo = TestPicture::withCameraDetails(TestPicture::jpeg());
    expect($photo)->toContain('Exif', 'TurnlogCam')
        ->and(exif_read_data('data://image/jpeg;base64,'.base64_encode($photo)))
        ->toHaveKeys(['Make', 'Orientation', 'GPSLatitude']);

    expect(SquarePicture::from($photo))->not->toContain('Exif')->not->toContain('TurnlogCam');
});

it('refuses what is not a JPEG or PNG it can open', function (string $image): void {
    expect(refusalOf($image))->toBe(ErrorCode::ImageNotSupported);
})->with([
    'nothing' => '',
    'text' => 'This is not a picture.',
    'SVG' => '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"></svg>',
    'GIF' => fn (): string => TestPicture::gif(),
    'HEIC' => fn (): string => TestPicture::heic(),
    'only the start of a PNG' => fn (): string => TestPicture::pngClaiming(40, 40),
    'no width' => fn (): string => TestPicture::pngClaiming(0, 40),
]);

it('refuses too many pixels before opening the picture', function (int $width, int $height): void {
    expect(refusalOf(TestPicture::pngClaiming($width, $height)))->toBe(ErrorCode::FileTooLarge);
})->with([
    'huge' => [20_000, 20_000],
    'one row too many' => [4096, 4097],
    'very wide' => [16_777_217, 1],
]);

it('lets the most pixels through to be opened', function (): void {
    // Only its first bytes, so opening it fails, but not because of its size.
    expect(refusalOf(TestPicture::pngClaiming(4096, 4096)))->toBe(ErrorCode::ImageNotSupported);
});
