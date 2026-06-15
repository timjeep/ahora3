<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $fillable = [
        'legacy_id',
        'street1',
        'street2',
        'city',
        'state',
        'postal_code',
        'country_code',
    ];

    public function country()
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }
}
