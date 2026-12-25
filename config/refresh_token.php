<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Refresh Tokens
    |--------------------------------------------------------------------------
    |
    | Access tokens (JWTs) are short-lived (JWT_TTL). To stay signed in, the
    | browser holds a refresh token in an HttpOnly cookie that JavaScript cannot
    | read. POST /api/refresh exchanges it for a new access token and a new
    | refresh token; each refresh token works once. Only a SHA-256 hash of the
    | token is stored in the database.
    |
    */

    // Lifetime of a refresh token in minutes (default: 7 days).
    'ttl' => (int) env('REFRESH_TOKEN_TTL', 10080),

    'cookie' => [
        'name' => 'refresh_token',

        // Sent only to API routes; no other path on the site receives it.
        'path' => '/api',

        // true = only over HTTPS. When unset, the cookie is Secure whenever the request
        // arrived over HTTPS, so local http:// development still works.
        'secure' => env('REFRESH_TOKEN_COOKIE_SECURE'),

        // Never sent with requests that another website starts.
        'same_site' => 'strict',
    ],

];
