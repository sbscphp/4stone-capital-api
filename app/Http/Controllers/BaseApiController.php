<?php

namespace App\Http\Controllers;

use App\Traits\ApiResponse;

/**
 * Base for every API controller. Controllers stay thin: authorize, validate, call one
 * service method, return a Resource through the ApiResponse helpers.
 */
abstract class BaseApiController extends Controller
{
    use ApiResponse;
}
