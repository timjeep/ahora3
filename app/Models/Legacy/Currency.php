<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    public function apiCurrencyInfo()
    {
        return ['id' => $this->id, 'symbol' => $this->symbol, 'name' => $this->name];
    }
}
