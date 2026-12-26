<?php

/*
| Sign-in tokens for a customer mobile app (/api/v1, D-071). Only bearer tokens are accepted:
| no browser cookies, so there is no "stateful" domain, no guard to fall back on and no cookie route.
*/

return [

    'stateful' => [],

    'guard' => [],

    // Every token carries its own end date (App\Domain\CustomerApi\AppTokens).
    'expiration' => null,

    'token_prefix' => '',

    'routes' => false,

];
