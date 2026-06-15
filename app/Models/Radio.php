<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Radio extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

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
}
