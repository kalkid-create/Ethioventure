<?php

return [
    ['/api/auth/register', 'POST', 'AuthController@register'],
    ['/api/auth/login', 'POST', 'AuthController@login'],
    ['/api/auth/logout', 'POST', 'AuthController@logout'],
];
