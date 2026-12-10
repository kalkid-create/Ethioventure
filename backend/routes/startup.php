<?php
return [
    ['/api/startups', 'GET', 'StartupController@index'],
    ['/api/startups/{id}', 'GET', 'StartupController@show'],
];
