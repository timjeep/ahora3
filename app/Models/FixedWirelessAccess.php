<?php

namespace App\Models;

use App\Models\Concerns\HasEquipmentStatus;
use App\Models\Concerns\OrdersSiteEquipment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Fixed Wireless Access (FWA) installation at a site (distinct from cellular-sector antennas).
 */
class FixedWirelessAccess extends Model
{
    use HasEquipmentStatus, HasUuids, OrdersSiteEquipment, SoftDeletes;

    protected static function orderColumn(): string
    {
        return 'fwa_order';
    }

    public $incrementing = false;

    protected $appends = ['status_label'];

    protected $table = 'fixed_wireless_access';

    protected $fillable = [
        'site_id',
        'client_id',
        'status',
        'fwa_order',
        'identifier',
        'sector',
        'frequency',
        'dlul_ratio',
        'range',
        'bn_model',
        'carrier0',
        'carrier1',
        'bandwidth',
        'height',
        'tilt',
        'azimuth',
        'link',
        'capacity',
        'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'frequency' => 'decimal:1',
            'tilt' => 'decimal:2',
            'range' => 'decimal:2',
        ];
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->statusLabel();
    }
}
