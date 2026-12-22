<?php

use Illuminate\Support\Facades\Route;

/*
| API loader. Every route lives in routes/api/v1/{audience}.php — see .ai/rules/routes.md.
| Admin and client files point at the same model-based controllers; middleware, permissions
| and policies separate them.
*/

Route::prefix('v1')->name('v1.')->group(function () {
    require __DIR__.'/api/v1/public.php';
    require __DIR__.'/api/v1/auth.php';
    require __DIR__.'/api/v1/client.php';
    require __DIR__.'/api/v1/admin.php';
    require __DIR__.'/api/v1/webhooks.php';
});
