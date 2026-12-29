<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Answer extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $fillable = [
        'field_job_id',
        'block_id',
        'section_kind',
        'equipment_type',
        'equipment_id',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public function fieldJob(): BelongsTo
    {
        return $this->belongsTo(FieldJob::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }
}
