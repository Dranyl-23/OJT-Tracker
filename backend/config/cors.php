<?php

$frontendOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('FRONTEND_URL', 'http://localhost:5173')),
)));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS)
    |--------------------------------------------------------------------------
    |
    | The SPA authenticates with the Laravel session cookie, so browsers must
    | be allowed to send credentialed cross-origin requests from the frontend
    | origin(s). FRONTEND_URL accepts a comma-separated list of exact origins
    | (scheme + host + port, no trailing slash), e.g.
    | "http://localhost:5173,https://app.example.com".
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $frontendOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
