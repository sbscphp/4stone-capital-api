<?php

use Illuminate\Support\Facades\Route;

/*
| Public website routes (no login): products, research/content, calculators, onboarding entry.
| /api/v1/...
*/

Route::middleware('throttle:api')->group(function () {
    //
});
