<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | `disk` is where files live (a private S3-compatible disk, see
    | config/filesystems.php). `signing_disk` is optional: when set, temporary
    | URLs are signed with that disk instead (used in Docker so that the URL
    | points at a host the browser can reach). Leave it empty to sign with `disk`.
    |
    */

    'disk' => env('ATTACHMENTS_DISK', 'attachments'),

    'signing_disk' => env('ATTACHMENTS_SIGNING_DISK'),

    /*
    |--------------------------------------------------------------------------
    | Temporary URLs
    |--------------------------------------------------------------------------
    |
    | How long a download / thumbnail link stays valid. Keep it short: anyone
    | holding the link can open the file until it expires.
    |
    */

    'url_ttl_minutes' => (int) env('ATTACHMENTS_URL_TTL', 5),

    /*
    |--------------------------------------------------------------------------
    | Upload validation
    |--------------------------------------------------------------------------
    |
    | PHP's own upload_max_filesize / post_max_size must be at least as big as
    | `max_size_kb` * `max_files`, otherwise PHP rejects the request first.
    | SVG and HTML are deliberately NOT allowed (they can carry scripts).
    |
    */

    'max_files' => 5,

    'max_size_kb' => 5 * 1024,

    'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'txt', 'csv', 'docx', 'xlsx'],

    /*
    |--------------------------------------------------------------------------
    | Thumbnails
    |--------------------------------------------------------------------------
    */

    'thumbnail' => [
        'width' => 320,
        'height' => 320,
        'quality' => 80,
    ],

];
