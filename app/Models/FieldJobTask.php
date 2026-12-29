<?php

namespace App\Models;

use App\FieldJobTaskStatus;
use Illuminate\Database\Eloquent\Relations\Pivot;

class FieldJobTask extends Pivot
{
    public $incrementing = false;

    protected $table = 'field_job_task';

    protected $hidden = [
        'report_link_token',
        'report_link_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'placement' => 'array',
            'report_format_definition' => 'array',
            'report_link_token' => 'encrypted',
            'report_media_id' => 'string',
            'status' => FieldJobTaskStatus::class,
        ];
    }
}
