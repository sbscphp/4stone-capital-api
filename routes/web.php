<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => config('app.name'),
        'status' => 'online',
        'message' => 'Welcome to the API service.',
    ]);
});
