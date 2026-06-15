<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class RoleUser extends MorphPivot
{
    public $timestamps = false;

    protected $table = 'role_user';

    protected $fillable = [
        'roleable_type',
        'roleable_id',
        'role_id',
        'user_id',
        'qualification',
    ];

    public function roleable(): MorphTo
    {
        return $this->morphTo('roleable');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Allow updates/deletes by applying a composite key constraint.
     * Uses user_id + roleable_type + roleable_id (excludes role_id since it may be updated to null).
     */
    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('user_id', $this->getAttribute('user_id'))
            ->where('roleable_type', $this->getAttribute('roleable_type'))
            ->where('roleable_id', $this->getAttribute('roleable_id'));
    }
}
