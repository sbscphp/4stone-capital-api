<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Publishing
    |--------------------------------------------------------------------------
    | Default of the `content_approval_required` system setting, which staff change in the back
    | office, and how long a preview link of an unpublished version works.
    */

    'approval_required' => (bool) env('CONTENT_APPROVAL_REQUIRED', true),
    'preview_hours' => (int) env('CONTENT_PREVIEW_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Sections
    |--------------------------------------------------------------------------
    | Upper limits. A field's own `max` or `max_items` can only be lower. `depth` is how many
    | levels of fields a section type may have: 3 allows a repeater inside a repeater.
    */

    'sections' => [
        'per_page' => 100,
        'fields' => 50,
        'depth' => 3,
        'items' => 100,
        'text' => 5000,
        'rich_text' => 100000,
    ],

];
