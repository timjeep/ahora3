<?php

namespace App\Models;

class Connection
{
    /** @var array<string, string> */
    public static array $discoverableSelect = [
        'none' => 'None',
        'name' => 'By organization name',
    ];

    /** @var array<string, string> */
    public static array $visibilitySelect = [
        'name' => 'Name',
        'contact_email' => 'Contact email',
        'contact_phone' => 'Contact phone',
    ];
}
