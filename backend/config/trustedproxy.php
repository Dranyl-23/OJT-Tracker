<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Reverse Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated proxy IPs/CIDRs, or "*" to trust every proxy. Leave empty
    | when the API is reached directly (local dev, single-server setups).
    |
    | Set this when the backend sits behind a reverse proxy (nginx in Docker
    | Compose, a load balancer, or a TLS-terminating edge) so client IPs in
    | audit logs and the detected HTTPS scheme come from X-Forwarded-* headers.
    | Only use "*" when the backend cannot be reached except through the proxy.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', ''),

];
