<?php

namespace App\Services;

class TowerCoverComposer
{
    public const PAGE_ASPECT = 8.5 / 11;

    public function __construct(
        private int $coverPixels = 2200,
        private int $coverQuality = 86,
    ) {}

    /**
     * @param  array{found?: bool, bbox?: array{x?: float, y?: float, w?: float, h?: float}|null, tilt_degrees?: float}  $analysis
     */
    public function compose(string $imageBytes, array $analysis): ?string
    {
        if (! ($analysis['found'] ?? false) || ! is_array($analysis['bbox'] ?? null)) {
            return null;
        }

        $source = $this->load($imageBytes);
        if ($source === false) {
            return null;
        }

        $box = $this->pixelBox($source, $analysis['bbox']);
        $tilt = $this->refineTilt($source, $box, (float) ($analysis['tilt_degrees'] ?? 0));
        $oldWidth = imagesx($source);
        $oldHeight = imagesy($source);
        $rotated = $this->rotate($source, $tilt);
        imagedestroy($source);
        if ($rotated === false) {
            return null;
        }

        $mapped = $this->mapBox($box, imagesx($rotated), imagesy($rotated), $tilt, [$oldWidth, $oldHeight]);
        $inner = $this->inscribedRect($oldWidth, $oldHeight, imagesx($rotated), imagesy($rotated), $tilt);
        $upright = $this->extract($rotated, $inner);
        imagedestroy($rotated);
        if ($upright === false) {
            return null;
        }

        $mapped['x'] -= $inner['x'];
        $mapped['y'] -= $inner['y'];
        $mapped['x'] = max(0.0, min($mapped['x'], imagesx($upright) - 1));
        $mapped['y'] = max(0.0, min($mapped['y'], imagesy($upright) - 1));
        $mapped['w'] = max(1.0, min($mapped['w'], imagesx($upright) - $mapped['x']));
        $mapped['h'] = max(1.0, min($mapped['h'], imagesy($upright) - $mapped['y']));

        $canvas = $this->letterCover($upright, $mapped);
        imagedestroy($upright);
        if ($canvas === false) {
            return null;
        }

        ob_start();
        imagejpeg($canvas, null, max(1, $this->coverQuality));
        $jpeg = ob_get_clean();
        imagedestroy($canvas);

        return is_string($jpeg) && $jpeg !== '' ? $jpeg : null;
    }

    private function load(string $imageBytes): \GdImage|false
    {
        $source = @imagecreatefromstring($imageBytes);
        if ($source === false) {
            return false;
        }

        $oriented = $this->orient($source, $imageBytes);
        if ($oriented !== $source) {
            imagedestroy($source);
        }

        return $oriented;
    }

    private function orient(\GdImage $source, string $imageBytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $source;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'cover');
        if (! is_string($tmp)) {
            return $source;
        }

        file_put_contents($tmp, $imageBytes);
        $exif = @exif_read_data($tmp);
        unlink($tmp);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($source, 180, 0),
            6 => imagerotate($source, -90, 0),
            8 => imagerotate($source, 90, 0),
            default => $source,
        };

        return $rotated === false ? $source : $rotated;
    }

    /**
     * @param  array{x?: float, y?: float, w?: float, h?: float}  $bbox
     * @return array{x: float, y: float, w: float, h: float}
     */
    private function pixelBox(\GdImage $image, array $bbox): array
    {
        $width = imagesx($image);
        $height = imagesy($image);

        return [
            'x' => max(0.0, (float) ($bbox['x'] ?? 0) * $width),
            'y' => max(0.0, (float) ($bbox['y'] ?? 0) * $height),
            'w' => max(1.0, (float) ($bbox['w'] ?? 1) * $width),
            'h' => max(1.0, (float) ($bbox['h'] ?? 1) * $height),
        ];
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $box
     */
    private function refineTilt(\GdImage $image, array $box, float $fallback): float
    {
        $samples = [];
        $top = (int) max(0, floor($box['y']));
        $bottom = (int) min(imagesy($image) - 1, ceil($box['y'] + $box['h']));
        $left = (int) max(1, floor($box['x']));
        $right = (int) min(imagesx($image) - 2, ceil($box['x'] + $box['w']));
        $step = max(1, (int) floor(($bottom - $top) / 40));

        for ($y = $top; $y <= $bottom; $y += $step) {
            $weight = 0.0;
            $sumX = 0.0;
            for ($x = $left; $x <= $right; $x++) {
                $score = abs($this->gray($image, $x + 1, $y) - $this->gray($image, $x - 1, $y));
                if ($score < 18) {
                    continue;
                }
                $weight += $score;
                $sumX += $x * $score;
            }
            if ($weight > 0) {
                $samples[] = ['x' => $sumX / $weight, 'y' => (float) $y];
            }
        }

        if (count($samples) < 8) {
            return max(-35.0, min(35.0, $fallback));
        }

        $n = count($samples);
        $sumY = 0.0;
        $sumX = 0.0;
        $sumYY = 0.0;
        $sumXY = 0.0;
        foreach ($samples as $sample) {
            $sumY += $sample['y'];
            $sumX += $sample['x'];
            $sumYY += $sample['y'] * $sample['y'];
            $sumXY += $sample['x'] * $sample['y'];
        }
        $denom = ($n * $sumYY) - ($sumY * $sumY);
        if (abs($denom) < 0.0001) {
            return max(-35.0, min(35.0, $fallback));
        }

        $slope = (($n * $sumXY) - ($sumX * $sumY)) / $denom;
        $tilt = -rad2deg(atan($slope));

        return max(-35.0, min(35.0, $tilt));
    }

    private function gray(\GdImage $image, int $x, int $y): int
    {
        $rgb = imagecolorat($image, $x, $y);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;

        return (int) round(($r * 0.299) + ($g * 0.587) + ($b * 0.114));
    }

    private function rotate(\GdImage $source, float $tiltDegrees): \GdImage|false
    {
        if (abs($tiltDegrees) < 0.4) {
            $copy = imagecreatetruecolor(imagesx($source), imagesy($source));
            if ($copy === false) {
                return false;
            }
            imagecopy($copy, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

            return $copy;
        }

        $background = imagecolorallocate($source, 0, 0, 0);

        return imagerotate($source, $tiltDegrees, $background === false ? 0 : $background);
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $box
     * @param  array{0: int, 1: int}  $original
     * @return array{x: float, y: float, w: float, h: float}
     */
    private function mapBox(array $box, int $newWidth, int $newHeight, float $tiltDegrees, array $original): array
    {
        if (abs($tiltDegrees) < 0.4) {
            return $box;
        }

        $oldWidth = $original[0];
        $oldHeight = $original[1];
        $corners = [
            [$box['x'], $box['y']],
            [$box['x'] + $box['w'], $box['y']],
            [$box['x'], $box['y'] + $box['h']],
            [$box['x'] + $box['w'], $box['y'] + $box['h']],
        ];
        $xs = [];
        $ys = [];
        foreach ($corners as [$x, $y]) {
            [$nx, $ny] = $this->rotatePoint($x, $y, $oldWidth, $oldHeight, $newWidth, $newHeight, $tiltDegrees);
            $xs[] = $nx;
            $ys[] = $ny;
        }

        $left = max(0.0, min($xs));
        $top = max(0.0, min($ys));
        $right = min((float) $newWidth, max($xs));
        $bottom = min((float) $newHeight, max($ys));

        return [
            'x' => $left,
            'y' => $top,
            'w' => max(1.0, $right - $left),
            'h' => max(1.0, $bottom - $top),
        ];
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function rotatePoint(float $x, float $y, int $oldWidth, int $oldHeight, int $newWidth, int $newHeight, float $tiltDegrees): array
    {
        $radians = deg2rad($tiltDegrees);
        $cos = cos($radians);
        $sin = sin($radians);
        $cx = ($oldWidth - 1) / 2;
        $cy = ($oldHeight - 1) / 2;
        $dx = $x - $cx;
        $dy = $y - $cy;

        return [
            (($newWidth - 1) / 2) + ($dx * $cos) - ($dy * $sin),
            (($newHeight - 1) / 2) + ($dx * $sin) + ($dy * $cos),
        ];
    }

    /**
     * @return array{x: float, y: float, w: float, h: float}
     */
    private function inscribedRect(int $origWidth, int $origHeight, int $rotWidth, int $rotHeight, float $tiltDegrees): array
    {
        $angle = abs(deg2rad($tiltDegrees));
        if ($angle < 0.007) {
            return ['x' => 0.0, 'y' => 0.0, 'w' => (float) $rotWidth, 'h' => (float) $rotHeight];
        }

        $sin = abs(sin($angle));
        $cos = abs(cos($angle));
        $long = max($origWidth, $origHeight);
        $short = min($origWidth, $origHeight);

        if ($short <= 2.0 * $sin * $cos * $long) {
            $half = 0.5 * $short;
            if ($origWidth >= $origHeight) {
                $width = $half / $sin;
                $height = $half / $cos;
            } else {
                $width = $half / $cos;
                $height = $half / $sin;
            }
        } else {
            $cos2 = ($cos * $cos) - ($sin * $sin);
            $width = (($origWidth * $cos) - ($origHeight * $sin)) / $cos2;
            $height = (($origHeight * $cos) - ($origWidth * $sin)) / $cos2;
        }

        $width = max(1.0, min($width, (float) $rotWidth) - 2);
        $height = max(1.0, min($height, (float) $rotHeight) - 2);

        return [
            'x' => ($rotWidth - $width) / 2,
            'y' => ($rotHeight - $height) / 2,
            'w' => $width,
            'h' => $height,
        ];
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $rect
     */
    private function extract(\GdImage $image, array $rect): \GdImage|false
    {
        $width = max(1, (int) round($rect['w']));
        $height = max(1, (int) round($rect['h']));
        $target = imagecreatetruecolor($width, $height);
        if ($target === false) {
            return false;
        }

        imagecopy(
            $target,
            $image,
            0,
            0,
            (int) round($rect['x']),
            (int) round($rect['y']),
            $width,
            $height,
        );

        return $target;
    }

    /**
     * @param  array{x: float, y: float, w: float, h: float}  $box
     */
    private function letterCover(\GdImage $image, array $box): \GdImage|false
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $padX = $box['w'] * 0.14;
        $padY = $box['h'] * 0.12;
        $cropW = $box['w'] + (2 * $padX);
        $cropH = $box['h'] + (2 * $padY);

        if (($cropW / max(1.0, $cropH)) > self::PAGE_ASPECT) {
            $cropH = $cropW / self::PAGE_ASPECT;
        } else {
            $cropW = $cropH * self::PAGE_ASPECT;
        }

        $maxW = (float) $width;
        $maxH = (float) $height;
        if (($maxW / max(1.0, $maxH)) > self::PAGE_ASPECT) {
            $maxW = $maxH * self::PAGE_ASPECT;
        } else {
            $maxH = $maxW / self::PAGE_ASPECT;
        }

        $towerFits = $box['w'] <= $maxW && $box['h'] <= $maxH;
        if ($cropW > $maxW || $cropH > $maxH) {
            $cropW = $maxW;
            $cropH = $maxH;
        }

        $centerX = $box['x'] + ($box['w'] / 2);
        $centerY = $box['y'] + ($box['h'] / 2);
        $left = max(0.0, min($centerX - ($cropW / 2), $width - $cropW));
        $top = max(0.0, min($centerY - ($cropH / 2), $height - $cropH));

        if ($towerFits) {
            if ($box['x'] < $left) {
                $left = $box['x'];
            }
            if (($box['x'] + $box['w']) > ($left + $cropW)) {
                $left = $box['x'] + $box['w'] - $cropW;
            }
            if ($box['y'] < $top) {
                $top = $box['y'];
            }
            if (($box['y'] + $box['h']) > ($top + $cropH)) {
                $top = $box['y'] + $box['h'] - $cropH;
            }
            $left = max(0.0, min($left, $width - $cropW));
            $top = max(0.0, min($top, $height - $cropH));

            return $this->scaleCrop($image, $left, $top, $cropW, $cropH);
        }

        $fitW = min((float) $width, max($box['w'], $cropW));
        $fitH = min((float) $height, max($box['h'], $cropH));
        $left = max(0.0, min($centerX - ($fitW / 2), $width - $fitW));
        $top = max(0.0, min($centerY - ($fitH / 2), $height - $fitH));
        $fitted = $this->scaleCrop($image, $left, $top, $fitW, $fitH, false);
        if ($fitted === false) {
            return false;
        }

        $canvas = $this->blankCanvas();
        if ($canvas === false) {
            imagedestroy($fitted);

            return false;
        }

        $this->paintCover($canvas, $fitted);
        $this->paintContain($canvas, $fitted);
        imagedestroy($fitted);

        return $canvas;
    }

    private function scaleCrop(\GdImage $image, float $left, float $top, float $cropW, float $cropH, bool $toCanvas = true): \GdImage|false
    {
        $target = $toCanvas ? $this->blankCanvas() : imagecreatetruecolor(max(1, (int) round($cropW)), max(1, (int) round($cropH)));
        if ($target === false) {
            return false;
        }

        imagecopyresampled(
            $target,
            $image,
            0,
            0,
            (int) round($left),
            (int) round($top),
            imagesx($target),
            imagesy($target),
            max(1, (int) round($cropW)),
            max(1, (int) round($cropH)),
        );

        return $target;
    }

    private function blankCanvas(): \GdImage|false
    {
        $height = max(1, $this->coverPixels);
        $width = max(1, (int) round($height * self::PAGE_ASPECT));
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            return false;
        }

        $black = imagecolorallocate($canvas, 0, 0, 0);
        if ($black !== false) {
            imagefilledrectangle($canvas, 0, 0, $width, $height, $black);
        }

        return $canvas;
    }

    private function paintCover(\GdImage $canvas, \GdImage $source): void
    {
        $scale = max(imagesx($canvas) / imagesx($source), imagesy($canvas) / imagesy($source));
        $drawW = (int) round(imagesx($source) * $scale);
        $drawH = (int) round(imagesy($source) * $scale);
        imagecopyresampled(
            $canvas,
            $source,
            (int) round((imagesx($canvas) - $drawW) / 2),
            (int) round((imagesy($canvas) - $drawH) / 2),
            0,
            0,
            $drawW,
            $drawH,
            imagesx($source),
            imagesy($source),
        );
    }

    private function paintContain(\GdImage $canvas, \GdImage $source): void
    {
        $scale = min(imagesx($canvas) / imagesx($source), imagesy($canvas) / imagesy($source));
        $drawW = (int) round(imagesx($source) * $scale);
        $drawH = (int) round(imagesy($source) * $scale);
        imagecopyresampled(
            $canvas,
            $source,
            (int) round((imagesx($canvas) - $drawW) / 2),
            (int) round((imagesy($canvas) - $drawH) / 2),
            0,
            0,
            $drawW,
            $drawH,
            imagesx($source),
            imagesy($source),
        );
    }
}
