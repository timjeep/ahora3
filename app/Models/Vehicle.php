<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $fillable = [
        'contractor_id',
        'user_id',
        'status',
        'name',
        'licence',
        'year',
        'engine',
        'insurance_expires',
        'insurer',
        'legacy_id',
    ];

    protected function casts(): array
    {
        return [
            'insurance_expires' => 'date',
        ];
    }

    public function contractor()
    {
        return $this->belongsTo(Contractor::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
