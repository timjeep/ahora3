<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $fillable = [
        'legacy_id',
        'name',
        'symbol',
    ];
}
