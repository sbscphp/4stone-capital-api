<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    | Accepted types per MediaKindEnum. SVG is left out because it can carry scripts.
    | Then, per MediaPurposeEnum, where files go and the largest size in KB of each kind it accepts.
    | PHP's upload_max_filesize and post_max_size must allow the largest of them.
    */

    'mime_types' => [
        'image' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        'document' => ['application/pdf'],
        'video' => ['video/mp4', 'video/webm'],
    ],

    'purposes' => [
        'content' => ['directory' => 'content', 'max_kb' => ['image' => 5120, 'document' => 20480, 'video' => 51200]],
        'avatar' => ['directory' => 'avatars', 'max_kb' => ['image' => 2048]],
        'onboarding_document' => ['directory' => 'kyc', 'max_kb' => ['image' => 10240, 'document' => 10240]],
    ],

    /*
    | How long a link to a private file works. Short, because whoever has the link can open the file.
    */
    'link_minutes' => (int) env('MEDIA_LINK_MINUTES', 5),

];
