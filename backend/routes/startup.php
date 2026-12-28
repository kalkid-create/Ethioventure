<?php
return [
    ['/api/startups', 'GET', 'StartupController@index'],
    ['/api/startups/profile', 'GET', 'StartupController@profile'],
    ['/api/startups/dashboard', 'GET', 'StartupController@dashboard'],
    ['/api/startups/create', 'POST', 'StartupController@createProfile'],
    ['/api/startups/update', 'PUT', 'StartupController@updateProfile'],
    ['/api/startups/logo', 'POST', 'StartupController@uploadLogo'],
    ['/api/startups/funding-requests', 'GET', 'StartupController@fundingRequests'],
    ['/api/startups/funding-requests', 'POST', 'StartupController@createFundingRequest'],
    ['/api/startups/funding-requests/{id}', 'PUT', 'StartupController@updateFundingRequest'],
    ['/api/startups/{id}', 'GET', 'StartupController@show'],
];
