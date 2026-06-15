<?php

namespace App\Http\Requests\Concerns;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Site;

trait AuthorizesSiteEquipment
{
    protected function authorizeSitePermission(string $permission): bool
    {
        $user = $this->user();

        if (! $user?->hasPermission($permission)) {
            return false;
        }

        $site = Site::find($this->route('site'));
        if (! $site) {
            return false;
        }

        $roleable = $user->currentRoleable;

        return match (true) {
            $roleable instanceof Contractor => $roleable->sites()->whereKey($site->id)->exists(),
            $roleable instanceof Client => $roleable->sites()->whereKey($site->id)->exists(),
            default => false,
        };
    }
}
