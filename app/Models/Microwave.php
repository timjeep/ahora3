<?php

namespace App\Models;

use App\Models\Concerns\HasEquipmentStatus;
use App\Models\Concerns\OrdersSiteEquipment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Microwave extends Model
{
    use HasEquipmentStatus, HasUuids, OrdersSiteEquipment, SoftDeletes;

    /**
     * @return array<int, string>
     */
    protected static function statusStrings(): array
    {
        return [
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_TECHADD => 'Tech Added',
            self::STATUS_NOTPRESENT => 'Not Present',
        ];
    }

    protected static function orderColumn(): string
    {
        return 'microwave_order';
    }

    const ROLE_MAIN = 'main';

    const ROLE_DIVERSITY = 'diversity';

    public static $roleStrings = [
        self::ROLE_MAIN => 'MAIN',
        self::ROLE_DIVERSITY => 'DIV',
    ];

    public $incrementing = false;

    protected $appends = ['status_label', 'role_label'];

    protected $fillable = [
        'site_id',
        'client_id',
        'identifier',
        'status',
        'role',
        'microwave_order',
        'model',
        'height',
        'txlinetype',
        'txlinelength',
        'size',
        'polarization',
        'azimuth',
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

    public function raus(): HasMany
    {
        return $this->hasMany(Rau::class);
    }

    public function roleLabel(): string
    {
        if ($this->role === null || $this->role === '') {
            return '—';
        }

        return self::$roleStrings[$this->role] ?? 'Unknown';
    }

    public function getRoleLabelAttribute(): string
    {
        return $this->roleLabel();
    }

    /** Farend rows where this microwave is microwave1_id */
    public function farendSide1()
    {
        return $this->belongsToMany(Microwave::class, 'microwave_farends', 'microwave1_id', 'microwave2_id');
    }

    /** Farend rows where this microwave is microwave2_id */
    public function farendSide2()
    {
        return $this->belongsToMany(Microwave::class, 'microwave_farends', 'microwave2_id', 'microwave1_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->statusLabel();
    }

    /**
     * @return list<string>
     */
    public static function validRoleKeys(): array
    {
        return array_keys(self::$roleStrings);
    }
}
