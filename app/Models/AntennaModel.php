<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AntennaModel extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $fillable = [
        'name',
        'manufacturer',
        'ports',
        'legacy_id',
    ];

    public function antennas()
    {
        return $this->hasMany(Antenna::class, 'antenna_model_id');
    }
}
