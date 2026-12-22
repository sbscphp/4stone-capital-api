<?php

use Illuminate\Support\Facades\Route;

/*
| Customer portal. Same controllers as admin.php; policies and visibleTo() scopes restrict
| each customer to their own client accounts.
| /api/v1/client/...
*/

Route::prefix('client')->name('client.')
    ->middleware(['auth:sanctum', 'user.type:customer'])
    ->group(function () {
        //
    });
