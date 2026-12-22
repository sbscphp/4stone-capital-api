<?php

use Illuminate\Support\Facades\Route;

/*
| Back office. Put a `permission:{resource}.{action}` middleware (from PermissionEnum) on every
| route; policies add the per-record rules.
| /api/v1/admin/...
*/

Route::prefix('admin')->name('admin.')
    ->middleware(['auth:sanctum', 'user.type:admin'])
    ->group(function () {
        //
    });
