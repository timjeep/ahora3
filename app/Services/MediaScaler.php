<?php

namespace App\Services;

use App\Models\Media;
use App\Models\MediaVersion;
use Illuminate\Support\Facades\Storage;

class MediaScaler
{
    public function scalePending(int $limit = 50): int
    {
        $scaled = 0;

        MediaVersion::query()
            ->with('media')
            ->whereHas('media')
            ->where(function ($query): void {
                $query->where('status', MediaVersion::STATUS_PENDING)
                    ->orWhereNull('thumb_path')
                    ->orWhereNull('report_path')
                    ->orWhereNull('full_path');
            })
            ->orderBy('created_at')
            ->limit($limit)
            ->get()
            ->each(function (MediaVersion $version) use (&$scaled): void {
                if ($this->scale($version)) {
                    $scaled++;
                }
            });

        return $scaled;
    }

    public function scale(MediaVersion $version): bool
    {
        $media = $version->media;
        if (! $media instanceof Media) {
            return false;
        }

        $disk = Storage::disk($media->disk);
        if (! $disk->exists($version->path)) {
            return false;
        }

        $contents = $disk->get($version->path);
        if (! is_string($contents) || $contents === '') {
            $version->forceFill(['status' => MediaVersion::STATUS_ERROR])->save();

            return false;
        }

        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            $version->forceFill(['status' => MediaVersion::STATUS_ERROR])->save();

            return false;
        }

        $thumbPath = $version->expectedThumbPath();
        $reportPath = $version->expectedReportPath();
        $fullPath = $version->expectedFullPath();
        $thumb = $this->jpeg($source, max(1, (int) config('media.thumb_pixels')), max(1, (int) config('media.thumb_quality')));
        $report = $this->jpeg($source, max(1, (int) config('media.report_pixels')), max(1, (int) config('media.report_quality')));
        $full = $this->jpeg($source, max(1, (int) config('media.full_pixels')), max(1, (int) config('media.full_quality')));
        imagedestroy($source);

        if ($thumb === null || $report === null || $full === null) {
            $version->forceFill(['status' => MediaVersion::STATUS_ERROR])->save();

            return false;
        }

        $disk->put($thumbPath, $thumb);
        $disk->put($reportPath, $report);
        $disk->put($fullPath, $full);
        $version->forceFill([
            'thumb_path' => $thumbPath,
            'report_path' => $reportPath,
            'full_path' => $fullPath,
            'status' => MediaVersion::STATUS_READY,
        ])->save();

        return true;
    }

    private function jpeg(\GdImage $source, int $maxPixels, int $quality): ?string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxPixels / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($target === false) {
            return null;
        }

        $white = imagecolorallocate($target, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $white);
        }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagejpeg($target, null, $quality);
        $data = ob_get_clean();
        imagedestroy($target);

        return is_string($data) && $data !== '' ? $data : null;
    }
}
