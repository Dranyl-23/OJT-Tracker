<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Returns an empty 204 response. Starting the session for this route makes
 * Laravel queue the readable XSRF-TOKEN cookie, which the SPA echoes back as
 * the X-XSRF-TOKEN header on its first mutating request.
 */
class CsrfCookieController extends Controller
{
    public function __invoke(): Response
    {
        return response()->noContent();
    }
}
