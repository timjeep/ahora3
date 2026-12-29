<?php

namespace App\Models;

use App\Models\Concerns\HasEquipmentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Radio extends Model
{
    use HasEquipmentStatus, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $appends = ['status_label'];

    protected $fillable = [
        'antenna_id',
        'status',
        'generation',
        'technology',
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
