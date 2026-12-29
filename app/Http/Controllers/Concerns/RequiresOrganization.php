<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Client;
use App\Models\Contractor;
use Illuminate\Database\Eloquent\Model;

trait RequiresOrganization
{
    protected function contractor(): Contractor
    {
        $roleable = request()->user()?->currentRoleable;

        if (! $roleable instanceof Contractor) {
            abort(404);
        }

        return $roleable;
    }

    protected function organization(): Model
    {
        $roleable = request()->user()?->currentRoleable;

        if (! $roleable instanceof Contractor && ! $roleable instanceof Client) {
            abort(404);
        }

        return $roleable;
    }
}
