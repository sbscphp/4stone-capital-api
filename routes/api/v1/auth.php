<?php

use Illuminate\Support\Facades\Route;

/*
| Authentication for both audiences. Admins and customers log in on separate endpoints because
| the same email may belong to one of each.
| /api/v1/auth/{client|admin}/...
*/

Route::prefix('auth')->name('auth.')->middleware('throttle:api')->group(function () {
    Route::prefix('client')->name('client.')->group(function () {
        //
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        //
    });
});
