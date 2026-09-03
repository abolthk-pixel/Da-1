<?php

return [

    /*
    |--------------------------------------------------------------------------
    | JWT Secrets & lifetimes
    |--------------------------------------------------------------------------
    | Mirrors the Node backend contract: short-lived access token (default 15m)
    | plus a long-lived refresh token (default 7d). Signing is HS256 with the
    | same payload shape the old Express backend produced ({sub, role, ...}),
    | so the React frontend keeps working unchanged — it never decodes tokens,
    | it only stores and forwards them.
    */

    'secret' => env('JWT_SECRET', env('APP_KEY')),

    'ttl' => env('JWT_EXPIRES_IN', '15m'),

    'refresh_ttl' => env('JWT_REFRESH_EXPIRES_IN', '7d'),

    'bcrypt_rounds' => env('BCRYPT_SALT_ROUNDS', 12),
];
