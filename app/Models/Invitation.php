<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class Invitation extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $fillable = [
        'invitable_type',
        'invitable_id',
        'invited_by',
        'email',
        'role_id',
        'super_role',
        'token',
        'expires_at',
        'accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invitation $invitation): void {
            $invitation->token ??= Str::random(64);
            $invitation->expires_at ??= now()->addDays(7);
            $invitation->super_role ??= User::SUPERNONE;
        });
    }

    public function invitable(): MorphTo
    {
        return $this->morphTo();
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isValid(): bool
    {
        return $this->accepted_at === null && $this->expires_at?->isFuture();
    }

    public function markAsAccepted(): void
    {
        $this->accepted_at = now();
        $this->save();
    }
}
