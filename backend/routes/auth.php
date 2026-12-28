<?php

return [
    ['/api/auth/csrf', 'GET', static fn() => json_response([
        'csrfToken' => csrf_token()
    ])],
    ['/api/auth/me', 'GET', 'AuthController@me'],
    ['/api/auth/forgot-password', 'POST', 'AuthController@forgotPassword'],
    ['/api/auth/reset-password', 'POST', 'AuthController@resetPassword'],
    ['/api/auth/reset-password/{token}', 'GET', 'AuthController@validateResetToken'],
    ['/api/auth/register', 'POST', 'AuthController@register'],
    ['/api/auth/login', 'POST', 'AuthController@login'],
    ['/api/auth/logout', 'POST', 'AuthController@logout'],
];
