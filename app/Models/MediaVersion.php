<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaVersion extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_ERROR = 'error';

    public $incrementing = false;

    protected $fillable = [
        'media_id',
        'version',
        'path',
        'edit',
        'created_by',
        'status',
        'thumb_path',
        'report_path',
        'full_path',
        'cover_path',
    ];

    protected function casts(): array
    {
        return [
            'edit' => 'array',
            'version' => 'integer',
        ];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function directory(): string
    {
        $directory = pathinfo($this->path, PATHINFO_DIRNAME);

        return ($directory === '.' || $directory === '') ? '' : $directory;
    }

    public function expectedThumbPath(): string
    {
        $directory = $this->directory();

        return $directory === '' ? 'thumb.jpg' : $directory.'/thumb.jpg';
    }

    public function expectedReportPath(): string
    {
        $directory = $this->directory();

        return $directory === '' ? 'report.jpg' : $directory.'/report.jpg';
    }

    public function expectedFullPath(): string
    {
        $directory = $this->directory();

        return $directory === '' ? 'full.jpg' : $directory.'/full.jpg';
    }

    public function expectedCoverPath(): string
    {
        $directory = $this->directory();

        return $directory === '' ? 'cover.jpg' : $directory.'/cover.jpg';
    }

    public function sizePath(string $size): string
    {
        $stored = match ($size) {
            Media::SIZE_THUMB => $this->thumb_path,
            Media::SIZE_FULL => $this->full_path,
            Media::SIZE_COVER => $this->cover_path,
            default => $this->report_path,
        };

        if (is_string($stored) && $stored !== '') {
            return $stored;
        }

        return match ($size) {
            Media::SIZE_THUMB => $this->expectedThumbPath(),
            Media::SIZE_FULL => $this->expectedFullPath(),
            Media::SIZE_COVER => $this->expectedCoverPath(),
            default => $this->expectedReportPath(),
        };
    }
}
