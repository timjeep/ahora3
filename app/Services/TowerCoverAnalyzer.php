<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

class TowerCoverAnalyzer
{
    public function __construct(private BedrockRuntime $bedrock) {}

    /**
     * @return array{found: bool, bbox: array{x: float, y: float, w: float, h: float}|null, tilt_degrees: float}
     */
    public function analyze(string $imageBytes): array
    {
        $empty = ['found' => false, 'bbox' => null, 'tilt_degrees' => 0.0];

        if (! $this->bedrock->enabled()) {
            return $empty;
        }

        $jpeg = $this->jpegForModel($imageBytes);
        if ($jpeg === null) {
            return $empty;
        }

        try {
            $text = $this->bedrock->converseImage($jpeg, 'jpeg', $this->prompt());
        } catch (Throwable $exception) {
            Log::warning('Tower cover analysis failed.', [
                'message' => $exception->getMessage(),
            ]);

            return $empty;
        }

        return $this->parse($text) ?? $empty;
    }

    /**
     * @return array{found: bool, bbox: array{x: float, y: float, w: float, h: float}|null, tilt_degrees: float}|null
     */
    public function parse(string $text): ?array
    {
        $json = $this->jsonObject($text);
        if ($json === null) {
            return null;
        }

        $found = filter_var($json['found'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $bbox = $this->bbox($json['bbox'] ?? $json['box'] ?? null);
        $tilt = is_numeric($json['tilt_degrees'] ?? null) ? (float) $json['tilt_degrees'] : 0.0;

        if (! $found || $bbox === null) {
            return ['found' => false, 'bbox' => null, 'tilt_degrees' => 0.0];
        }

        return [
            'found' => true,
            'bbox' => $bbox,
            'tilt_degrees' => max(-35.0, min(35.0, $tilt)),
        ];
    }

    private function prompt(): string
    {
        return <<<'PROMPT'
This photo is the front page of a cell tower inspection report. Find the communications tower or cell phone tower.
Return ONLY JSON with this shape:
{"found":true,"bbox":[x1,y1,x2,y2],"tilt_degrees":0.0}
bbox uses Amazon Nova coordinates on a 0-1000 scale, where x1,y1 is the top-left of the whole tower including antennas and y2 is the base.
tilt_degrees is how far the tower leans from vertical. Positive means the top leans right. Use 0 if it is already upright.
If no tower is visible, return {"found":false}.
PROMPT;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function jsonObject(string $text): ?array
    {
        $trimmed = trim($text);
        if (preg_match('/\{.*\}/s', $trimmed, $match) !== 1) {
            return null;
        }

        $decoded = json_decode($match[0], true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    private function bbox(mixed $value): ?array
    {
        if (! is_array($value) || count($value) < 4) {
            return null;
        }

        $numbers = array_values($value);
        if (! is_numeric($numbers[0]) || ! is_numeric($numbers[1]) || ! is_numeric($numbers[2]) || ! is_numeric($numbers[3])) {
            return null;
        }

        $x1 = (float) $numbers[0];
        $y1 = (float) $numbers[1];
        $x2 = (float) $numbers[2];
        $y2 = (float) $numbers[3];
        $scale = max($x1, $y1, $x2, $y2) > 1.5 ? 1000.0 : 1.0;
        $left = max(0.0, min($x1, $x2) / $scale);
        $top = max(0.0, min($y1, $y2) / $scale);
        $right = min(1.0, max($x1, $x2) / $scale);
        $bottom = min(1.0, max($y1, $y2) / $scale);
        $width = $right - $left;
        $height = $bottom - $top;

        if ($width < 0.02 || $height < 0.05) {
            return null;
        }

        return [
            'x' => $left,
            'y' => $top,
            'w' => $width,
            'h' => $height,
        ];
    }

    private function jpegForModel(string $imageBytes): ?string
    {
        $source = @imagecreatefromstring($imageBytes);
        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $max = 1280;
        $scale = min(1, $max / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($target === false) {
            imagedestroy($source);

            return null;
        }

        $white = imagecolorallocate($target, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $white);
        }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($source);

        ob_start();
        imagejpeg($target, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($target);

        return is_string($jpeg) && $jpeg !== '' ? $jpeg : null;
    }
}
