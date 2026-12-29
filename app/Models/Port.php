<?php

namespace App\Models;

use App\Models\Concerns\HasEquipmentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Port extends Model
{
    use HasEquipmentStatus, HasUuids, SoftDeletes;

    public const GENERATIONS = ['2g', '3g', '4g', '5g'];

    public $incrementing = false;

    protected $appends = ['status_label'];

    protected $fillable = [
        'antenna_id',
        'identifier',
        'generation',
        'technology',
        'edt',
        'status',
        'legacy_id',
    ];

    public function antenna()
    {
        return $this->belongsTo(Antenna::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->statusLabel();
    }
}
