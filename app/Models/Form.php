<?php

namespace App\Models;

use App\Support\FormDefinition;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Form extends Model
{
    use HasUuids, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public $incrementing = false;

    protected $fillable = [
        'contractor_id',
        'name',
        'status',
        'definition',
        'published_version_id',
    ];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
        ];
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class);
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'published_version_id');
    }

    public function taskTemplates(): HasMany
    {
        return $this->hasMany(TaskTemplate::class);
    }

    public function publish(): FormVersion
    {
        $definition = FormDefinition::normalize($this->definition ?? FormDefinition::blank());
        $version = $this->versions()->create([
            'definition' => $definition,
            'published_at' => now(),
        ]);

        $this->definition = $definition;
        $this->published_version_id = $version->id;
        $this->status = self::STATUS_PUBLISHED;
        $this->save();

        return $version;
    }

    public function unpublish(): void
    {
        $this->status = self::STATUS_DRAFT;
        $this->save();
    }

    /**
     * @return list<array{id: string, published_at: ?string, definition: array<string, mixed>}>
     */
    public function editorVersions(): array
    {
        return $this->versions()
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (FormVersion $version): array => [
                'id' => $version->id,
                'published_at' => $version->published_at?->toJSON(),
                'definition' => $version->definition ?? ['sections' => []],
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    public function publishedBlockIds(): array
    {
        $ids = [];

        foreach ($this->versions()->get(['definition']) as $version) {
            foreach (array_keys(FormDefinition::blocksById($version->definition ?? [])) as $id) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * @return list<string>
     */
    public function answeredBlockIds(): array
    {
        $ids = $this->publishedBlockIds();
        if ($ids === []) {
            return [];
        }

        return Answer::query()
            ->whereIn('block_id', $ids)
            ->distinct()
            ->pluck('block_id')
            ->all();
    }
}
