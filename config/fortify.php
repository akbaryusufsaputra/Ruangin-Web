<?php

/*
 * Same as med-expo: Fortify's routes are ignored (FortifyServiceProvider) and
 * declared by hand at the top of routes/web.php.
 */
return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/backend/dashboard',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web'],
    'limiters' => [
        'login' => 'login',
    ],
    'views' => true,
    'features' => [],
];
