<?php
return [
    ['/api/matches', 'GET', 'MatchingController@index'],
    ['/api/matches/{id}', 'GET', 'MatchingController@show'],
];
