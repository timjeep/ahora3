<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class BrandAsset
{
    public function store(UploadedFile $file, Model $owner, string $slot): string
    {
        $this->attribute($slot);
        $extension = $this->extension($file);
        $directory = $this->directory($owner);
        $disk = Storage::disk($this->disk());

        foreach (['png', 'jpg', 'jpeg', 'webp'] as $existing) {
            $disk->delete($directory.'/'.$slot.'.'.$existing);
        }

        $disk->putFileAs($directory, $file, $slot.'.'.$extension);

        return $directory.'/'.$slot.'.'.$extension;
    }

    public function forget(Model $owner, string $slot): void
    {
        $attribute = $this->attribute($slot);
        $disk = Storage::disk($this->disk());
        $directory = $this->directory($owner);

        foreach (['png', 'jpg', 'jpeg', 'webp', 'gif'] as $extension) {
            $disk->delete($directory.'/'.$slot.'.'.$extension);
        }

        $stored = $owner->getAttribute($attribute);
        if (! is_string($stored) || $stored === '') {
            return;
        }

        if (! str_contains($stored, '://') && ! str_starts_with($stored, '/')) {
            if (str_starts_with($stored, 'branding/')) {
                $disk->delete($stored);
            }

            return;
        }

        $path = parse_url($stored, PHP_URL_PATH);
        if (! is_string($path) || ! str_contains($path, '/storage/branding/')) {
            return;
        }

        $relative = ltrim(substr($path, (int) strpos($path, '/storage/') + strlen('/storage/')), '/');
        if ($relative !== '') {
            Storage::disk('public')->delete($relative);
        }
    }

    public function url(mixed $stored): ?string
    {
        if (! is_string($stored) || $stored === '') {
            return null;
        }

        if (preg_match('#\Ahttps?://#i', $stored) === 1 || str_starts_with($stored, '/')) {
            return $stored;
        }

        $disk = $this->disk();
        $base = config('filesystems.disks.'.$disk.'.url');
        $driver = config('filesystems.disks.'.$disk.'.driver');
        if ((is_string($base) && $base !== '') || $driver === 's3') {
            return Storage::disk($disk)->url($stored);
        }

        $parts = explode('/', $stored);
        if (count($parts) !== 4 || $parts[0] !== 'branding') {
            return null;
        }

        return route('branding.show', [
            'owner' => $parts[1],
            'id' => $parts[2],
            'file' => $parts[3],
        ]);
    }

    public function isManagedPath(string $path): bool
    {
        return preg_match('#\Abranding/(contractors|clients)/[0-9a-fA-F-]{36}/(logo|icon)\.(png|jpe?g|webp)\z#', $path) === 1;
    }

    public function disk(): string
    {
        return (string) config('media.brand_disk', 's3');
    }

    public function pathFromUrl(string $url): ?string
    {
        if ($this->isManagedPath($url)) {
            return $url;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return null;
        }

        $relative = ltrim($path, '/');
        if ($this->isManagedPath($relative)) {
            return $relative;
        }

        if (preg_match('#(?:^|/)(branding/(?:contractors|clients)/[0-9a-fA-F-]{36}/(?:logo|icon)\.(?:png|jpe?g|webp))\z#', $relative, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    public function dataUri(string $url): string
    {
        if ($url === '' || str_starts_with($url, 'data:image/')) {
            return $url;
        }

        $stored = $this->pathFromUrl($url);
        if ($stored === null) {
            return $url;
        }

        $disk = Storage::disk($this->disk());
        if (! $disk->exists($stored)) {
            return $url;
        }

        $contents = $disk->get($stored);
        if (! is_string($contents) || $contents === '') {
            return $url;
        }

        $mime = match (true) {
            str_ends_with($stored, '.png') => 'image/png',
            str_ends_with($stored, '.webp') => 'image/webp',
            default => 'image/jpeg',
        };

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    public function copyLocalFiles(): int
    {
        $targetName = $this->disk();
        if ($targetName === 'local') {
            return 0;
        }

        $source = Storage::disk('local');
        $target = Storage::disk($targetName);
        $copied = 0;

        foreach ($source->allFiles('branding') as $path) {
            if (! $this->isManagedPath($path) || $target->exists($path)) {
                continue;
            }

            $contents = $source->get($path);
            if (! is_string($contents) || $contents === '') {
                continue;
            }

            if ($target->put($path, $contents) !== true) {
                continue;
            }

            $copied++;
        }

        return $copied;
    }

    private function directory(Model $owner): string
    {
        return 'branding/'.Str::plural(strtolower(class_basename($owner))).'/'.$owner->getKey();
    }

    private function attribute(string $slot): string
    {
        return match ($slot) {
            'logo' => 'logo',
            'icon' => 'favicon',
            default => throw new InvalidArgumentException('Unknown brand slot.'),
        };
    }

    private function extension(UploadedFile $file): string
    {
        return match (strtolower($file->guessExtension() ?: '')) {
            'jpg', 'jpeg' => 'jpg',
            'webp' => 'webp',
            default => 'png',
        };
    }
}
