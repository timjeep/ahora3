<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    // Use string primary key (code) instead of numeric id
    protected $primaryKey = 'code';

    // The primary key is not an incrementing integer
    public $incrementing = false;

    // Primary key is a string
    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'units', 'enabled'];

    public function sites()
    {
        return $this->hasMany(Site::class, 'country_code', 'code');
    }

    public static function countrySelect(): array
    {
        return Country::pluck('name', 'code')->toArray();
    }
}
