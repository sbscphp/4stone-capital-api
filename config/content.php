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
    | Cache
    |--------------------------------------------------------------------------
    | How long replies to the website are kept. A change to live content drops them at once, so this
    | only limits what is missed, e.g. an edit made straight in the database. 0 turns it off.
    */

    'cache_minutes' => (int) env('CONTENT_CACHE_MINUTES', 60),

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
