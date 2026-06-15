<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

class Site extends Model
{
    use HasSpatial, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $fillable = [
        'contractor_id',
        'identifier',
        'name',
        'country_code',
        'island',
        'location',
        'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'location' => Point::class,
        ];
    }

    public function contractor()
    {
        return $this->belongsTo(Contractor::class);
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    public function clients()
    {
        return $this->belongsToMany(Client::class, 'client_site')->withPivot('owner');
    }

    public function antennas()
    {
        return $this->hasMany(Antenna::class);
    }

    public function microwaves()
    {
        return $this->hasMany(Microwave::class);
    }

    public function fixedWirelessAccess()
    {
        return $this->hasMany(FixedWirelessAccess::class);
    }

    public function ownerClient(): ?Client
    {
        return $this->clients()
            ->wherePivot('owner', ClientSite::OWNER_MAIN)
            ->first();
    }
}
