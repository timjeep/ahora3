<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use League\Flysystem\UnableToCheckExistence;
use League\Flysystem\UnableToCheckFileExistence;

class Media extends Model
{
    use HasUuids, SoftDeletes;

    public const PURPOSE_PHOTO = 'photo';

    public const PURPOSE_REPORT = 'report';

    public const SIZE_THUMB = 'thumb';

    public const SIZE_REPORT = 'report';

    public const SIZE_FULL = 'full';

    public const SIZE_COVER = 'cover';

    /**
     * @var array<string, string>
     */
    public const SIZES = [
        self::SIZE_THUMB => 'Thumbnail',
        self::SIZE_REPORT => 'Report',
        self::SIZE_FULL => 'Full',
        self::SIZE_COVER => 'Cover',
    ];

    public $incrementing = false;

    protected $fillable = [
        'contractor_id',
        'answer_id',
        'disk',
        'path',
        'mime',
        'original_name',
        'purpose',
        'current_version',
    ];

    protected function casts(): array
    {
        return [
            'current_version' => 'integer',
        ];
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(Answer::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(MediaVersion::class)->orderBy('version');
    }

    public function currentVersion(): ?MediaVersion
    {
        $this->loadMissing('versions');

        return $this->versions->firstWhere('version', $this->current_version)
            ?? $this->versions->last();
    }

    public static function originalPath(string $mediaId, int $version = 1): string
    {
        return $mediaId.'/v'.$version.'/original.png';
    }

    public function originalPathForCurrent(): string
    {
        return $this->currentVersion()?->path ?? $this->path;
    }

    public function sizePath(string $size): ?string
    {
        if (! array_key_exists($size, self::SIZES)) {
            return null;
        }

        $version = $this->currentVersion();
        if ($version) {
            return $version->sizePath($size);
        }

        return $this->legacySizePath($size);
    }

    public function temporaryUrl(DateTimeInterface $expiration, ?string $size = null): string
    {
        $path = $this->originalPathForCurrent();
        $resolvedSize = null;
        if ($size !== null) {
            $sized = $this->sizePath($size);
            if (is_string($sized) && $this->fileExists($sized)) {
                $path = $sized;
                $resolvedSize = $size;
            }
        }

        return $this->temporaryUrlForPath($path, $expiration, $resolvedSize);
    }

    public function temporaryUrlForVersion(MediaVersion $version, DateTimeInterface $expiration, ?string $size = null): string
    {
        $path = $version->path;
        if ($size === self::SIZE_THUMB) {
            $thumb = $version->thumb_path ?: $version->expectedThumbPath();
            if ($this->fileExists($thumb)) {
                $path = $thumb;
            }
        }

        return $this->temporaryUrlForPath($path, $expiration, $size);
    }

    public function temporaryUrlForPath(string $path, DateTimeInterface $expiration, ?string $size = null): string
    {
        if ($this->disk === 's3') {
            return Storage::disk($this->disk)->temporaryUrl($path, $expiration);
        }

        if ($this->disk === 'public') {
            return Storage::disk($this->disk)->url($path);
        }

        $parameters = ['media' => $this->id];
        if ($size !== null) {
            $parameters['scale'] = $size;
        }

        return URL::temporarySignedRoute('media.file', $expiration, $parameters);
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $this->loadMissing(['contractor:id,name', 'versions']);
        $disk = Storage::disk($this->disk);
        $originalPath = $this->originalPathForCurrent();
        $originalExists = $this->fileExists($originalPath);
        $expiration = now()->addMinutes(max(1, (int) config('media.temporary_url_minutes')));
        $dimensions = $originalExists ? $this->dimensions($originalPath) : null;
        $scales = [[
            'label' => 'Original',
            'size' => null,
            'path' => $originalPath,
            'exists' => $originalExists,
            'bytes' => $originalExists ? $disk->size($originalPath) : null,
            'url' => $originalExists ? $this->temporaryUrl($expiration) : null,
        ]];

        foreach (self::SIZES as $size => $label) {
            $path = $this->sizePath($size);
            $exists = is_string($path) && $this->fileExists($path);
            $scales[] = [
                'label' => $label,
                'size' => $size,
                'path' => $path,
                'exists' => $exists,
                'bytes' => $exists ? $disk->size($path) : null,
                'url' => $exists ? $this->temporaryUrl($expiration, $size) : null,
            ];
        }

        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'mime' => $this->mime,
            'purpose' => $this->purpose,
            'disk' => $this->disk,
            'path' => $originalPath,
            'answer_id' => $this->answer_id,
            'current_version' => $this->current_version,
            'contractor' => $this->contractor === null ? null : [
                'id' => $this->contractor->id,
                'name' => $this->contractor->name,
            ],
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
            'width' => $dimensions['width'] ?? null,
            'height' => $dimensions['height'] ?? null,
            'preview_url' => $originalExists && str_starts_with((string) $this->mime, 'image/')
                ? $this->temporaryUrl($expiration, self::SIZE_THUMB)
                : null,
            'open_url' => $originalExists ? $this->temporaryUrl($expiration) : null,
            'scales' => $scales,
        ];
    }

    public function attachTo(Answer $answer): void
    {
        $this->answer_id = $answer->id;
        if ($this->trashed()) {
            $this->restore();
        }
        $this->save();
    }

    public function previewExists(): bool
    {
        $thumb = $this->sizePath(self::SIZE_THUMB);
        if (is_string($thumb) && $this->fileExists($thumb)) {
            return true;
        }

        return $this->fileExists($this->originalPathForCurrent());
    }

    public function fileExists(?string $path): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        try {
            return Storage::disk($this->disk)->exists($path);
        } catch (UnableToCheckFileExistence|UnableToCheckExistence) {
            return false;
        }
    }

    /**
     * @return array{id: string, name: string|null, url: string, current_version: int, versions: list<array{version: int, url: string}>}
     */
    public function fillPreview(DateTimeInterface $expiration): array
    {
        $this->loadMissing('versions');

        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'url' => $this->temporaryUrl($expiration, self::SIZE_THUMB),
            'current_version' => (int) $this->current_version,
            'versions' => $this->versions
                ->map(fn (MediaVersion $version): array => [
                    'version' => $version->version,
                    'url' => $this->temporaryUrlForVersion($version, $expiration, self::SIZE_THUMB),
                ])
                ->values()
                ->all(),
        ];
    }

    private function legacySizePath(string $size): string
    {
        $directory = pathinfo($this->path, PATHINFO_DIRNAME);
        $directory = ($directory === '.' || $directory === '') ? '' : $directory;
        $name = pathinfo($this->path, PATHINFO_FILENAME).'-'.$size.'.jpg';

        return $directory === '' ? $name : $directory.'/'.$name;
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function dimensions(string $path): ?array
    {
        if (! str_starts_with((string) $this->mime, 'image/')) {
            return null;
        }

        $disk = Storage::disk($this->disk);
        if (! $this->fileExists($path) || $disk->size($path) > 8 * 1024 * 1024) {
            return null;
        }

        $contents = $disk->get($path);
        if (! is_string($contents) || $contents === '') {
            return null;
        }

        $info = @getimagesizefromstring($contents);
        if ($info === false) {
            return null;
        }

        return [
            'width' => $info[0],
            'height' => $info[1],
        ];
    }
}
