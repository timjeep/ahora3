<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Media disk
    |--------------------------------------------------------------------------
    |
    | Photos and generated reports are private objects in one bucket. The
    | object key starts with the contractor id and a folder (photos, reports).
    | Logos and icons use the brand disk under branding/contractors/{id} and
    | branding/clients/{id}. Those keys are public; photos and reports are not.
    | Permanent files belong on S3 so every web server can read them.
    |
    */

    'disk' => env('MEDIA_DISK', 's3'),

    'photo_disk' => env('MEDIA_PHOTO_DISK', 's3'),

    'report_disk' => env('MEDIA_REPORT_DISK', 's3'),

    'brand_disk' => env('MEDIA_BRAND_DISK', 's3'),

    'temporary_url_minutes' => (int) env('MEDIA_TEMPORARY_URL_MINUTES', 10),

    'thumb_pixels' => (int) env('MEDIA_THUMB_PIXELS', 200),

    'thumb_quality' => (int) env('MEDIA_THUMB_QUALITY', 75),

    'report_pixels' => (int) env('MEDIA_REPORT_PIXELS', 1200),

    'report_quality' => (int) env('MEDIA_REPORT_QUALITY', 82),

    'full_pixels' => (int) env('MEDIA_FULL_PIXELS', 2400),

    'full_quality' => (int) env('MEDIA_FULL_QUALITY', 85),

    'cover_pixels' => (int) env('MEDIA_COVER_PIXELS', 2200),

    'cover_quality' => (int) env('MEDIA_COVER_QUALITY', 86),

];
