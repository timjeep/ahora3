<?php

namespace App\Models\Legacy;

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
     */
    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('user_id', $this->getAttribute('user_id'))
            ->where('role_id', $this->getAttribute('role_id'))
            ->where('roleable_type', $this->getAttribute('roleable_type'))
            ->where('roleable_id', $this->getAttribute('roleable_id'));
    }
}
