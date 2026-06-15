<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ClientSite extends Pivot
{
    public const OWNER_MAIN = 1;

    public const OWNER_SECONDARY = 2;

    protected $table = 'client_site';
}
