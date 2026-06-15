<?php

namespace App\Models;

use App\Models\Concerns\HasEquipmentStatus;
use App\Models\Concerns\OrdersSiteEquipment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Antenna extends Model
{
    use HasEquipmentStatus, HasUuids, OrdersSiteEquipment, SoftDeletes;

    protected static function orderColumn(): string
    {
        return 'antenna_order';
    }

    public $incrementing = false;

    protected $appends = ['status_label'];

    protected $fillable = [
        'site_id',
        'client_id',
        'antenna_model_id',
        'antenna_order',
        'identifier',
        'generation',
        'height',
        'azimuth',
        'sector',
        'mdt',
        'status',
        'model',
        'legacy_id',
    ];

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function antenna_model()
    {
        return $this->belongsTo(AntennaModel::class, 'antenna_model_id');
    }

    public function ports()
    {
        return $this->hasMany(Port::class);
    }

    public function radios()
    {
        return $this->hasMany(Radio::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->statusLabel();
    }
}
