<?php

namespace App\Services;

use App\Models\Media;
use App\Models\MediaVersion;
use Illuminate\Support\Facades\Storage;

class CoverPhotoPreparer
{
    public function __construct(
        private TowerCoverAnalyzer $analyzer,
        private TowerCoverComposer $composer,
    ) {}

    public function bytes(Media $media): string
    {
        $prepared = $this->preparedBytes($media);
        if ($prepared !== '') {
            return $prepared;
        }

        return $this->originalBytes($media);
    }

    public function preparedBytes(Media $media): string
    {
        $media->loadMissing('versions');
        $version = $media->currentVersion();
        if (! $version instanceof MediaVersion) {
            return '';
        }

        $disk = Storage::disk($media->disk);
        $coverPath = $version->sizePath(Media::SIZE_COVER);
        if ($media->fileExists($coverPath)) {
            $contents = $disk->get($coverPath);

            return is_string($contents) ? $contents : '';
        }

        $source = $this->sourceBytes($media);
        if ($source === '') {
            return '';
        }

        $composed = $this->composer->compose($source, $this->analyzer->analyze($source));
        if (! is_string($composed) || $composed === '') {
            return '';
        }

        if ($disk->put($coverPath, $composed)) {
            $version->forceFill(['cover_path' => $coverPath])->save();
        }

        return $composed;
    }

    public function originalBytes(Media $media): string
    {
        $disk = Storage::disk($media->disk);
        $path = $media->sizePath(Media::SIZE_FULL) ?: $media->sizePath(Media::SIZE_REPORT);
        if (! is_string($path) || ! $media->fileExists($path)) {
            $path = $media->originalPathForCurrent();
        }
        if (! $media->fileExists($path)) {
            return '';
        }

        $contents = $disk->get($path);

        return is_string($contents) ? $contents : '';
    }

    private function sourceBytes(Media $media): string
    {
        $disk = Storage::disk($media->disk);
        $full = $media->sizePath(Media::SIZE_FULL);
        if (is_string($full) && $media->fileExists($full)) {
            $contents = $disk->get($full);
            if (is_string($contents) && $contents !== '') {
                return $contents;
            }
        }

        $original = $media->originalPathForCurrent();
        if (! $media->fileExists($original)) {
            return '';
        }

        $contents = $disk->get($original);

        return is_string($contents) ? $contents : '';
    }
}
