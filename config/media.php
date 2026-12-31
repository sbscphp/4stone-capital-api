<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    | Accepted types, and the largest size in KB, per MediaKindEnum. SVG is left out because it can
    | carry scripts. PHP's upload_max_filesize and post_max_size must allow the largest of them.
    */

    'mime_types' => [
        'image' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        'document' => ['application/pdf'],
        'video' => ['video/mp4', 'video/webm'],
    ],

    'max_kb' => ['image' => 10240, 'document' => 20480, 'video' => 51200],

    'directories' => ['public' => 'media/public', 'private' => 'media/private'],

    /*
    | How long a link to a private file works. Short, because whoever has the link can open the file.
    */
    'link_minutes' => (int) env('MEDIA_LINK_MINUTES', 5),

];
