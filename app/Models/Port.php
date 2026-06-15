<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Port extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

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
}
