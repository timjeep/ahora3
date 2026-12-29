<?php

use App\Services\TowerCoverComposer;

function towerCoverPng(int $width, int $height, callable $draw): string
{
    $image = imagecreatetruecolor($width, $height);
    $sky = imagecolorallocate($image, 120, 170, 220);
    imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $sky);
    $draw($image);
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    imagedestroy($image);

    return is_string($png) ? $png : '';
}

test('a cover crop fills a letter page and keeps the whole tower', function () {
    $png = towerCoverPng(400, 220, function ($image): void {
        $steel = imagecolorallocate($image, 40, 40, 40);
        imagefilledrectangle($image, 48, 12, 78, 208, $steel);
    });

    $jpeg = (new TowerCoverComposer)->compose($png, [
        'found' => true,
        'bbox' => ['x' => 48 / 400, 'y' => 12 / 220, 'w' => 30 / 400, 'h' => 196 / 220],
        'tilt_degrees' => 0,
    ]);

    expect($jpeg)->toBeString()->not->toBeEmpty();

    $cover = imagecreatefromstring($jpeg);
    expect($cover)->not->toBeFalse();

    $width = imagesx($cover);
    $height = imagesy($cover);
    expect($width / $height)->toEqualWithDelta(8.5 / 11, 0.01)
        ->and($height)->toBe(2200);

    $darkInBand = function (int $fromY, int $toY) use ($cover, $width): int {
        $dark = 0;
        for ($y = $fromY; $y < $toY; $y += 8) {
            for ($x = 0; $x < $width; $x += 4) {
                if (((imagecolorat($cover, $x, $y) >> 16) & 0xFF) < 80) {
                    $dark++;
                }
            }
        }

        return $dark;
    };

    expect($darkInBand(80, 500))->toBeGreaterThan(8)
        ->and($darkInBand($height - 500, $height - 80))->toBeGreaterThan(8);

    imagedestroy($cover);
});

test('a leaning tower is straightened toward vertical', function () {
    $png = towerCoverPng(240, 320, function ($image): void {
        $steel = imagecolorallocate($image, 20, 20, 20);
        for ($y = 20; $y < 300; $y++) {
            $x = (int) round(150 - (($y - 20) * 0.18));
            imagefilledrectangle($image, $x - 6, $y, $x + 6, $y, $steel);
        }
    });

    $jpeg = (new TowerCoverComposer)->compose($png, [
        'found' => true,
        'bbox' => ['x' => 0.35, 'y' => 0.04, 'w' => 0.4, 'h' => 0.92],
        'tilt_degrees' => 10,
    ]);

    $cover = imagecreatefromstring((string) $jpeg);
    expect($cover)->not->toBeFalse();

    $centroid = function (int $y) use ($cover): float {
        $weight = 0;
        $sum = 0;
        for ($x = 0; $x < imagesx($cover); $x++) {
            $rgb = imagecolorat($cover, $x, $y);
            if ((($rgb >> 16) & 0xFF) < 70) {
                $weight++;
                $sum += $x;
            }
        }

        return $weight > 0 ? $sum / $weight : 0;
    };

    $top = $centroid(400);
    $bottom = $centroid(imagesy($cover) - 400);

    expect($top)->toBeGreaterThan(0)
        ->and($bottom)->toBeGreaterThan(0)
        ->and(abs($top - $bottom))->toBeLessThan(40);

    imagedestroy($cover);
});

test('composer returns nothing when no tower was found', function () {
    $png = towerCoverPng(40, 40, function (): void {});

    expect((new TowerCoverComposer)->compose($png, ['found' => false, 'bbox' => null, 'tilt_degrees' => 0]))->toBeNull();
});
