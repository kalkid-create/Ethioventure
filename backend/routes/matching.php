<?php
return [
    ['/api/matches', 'GET', 'MatchingController@index'],
    ['/api/matches/{id}', 'GET', 'MatchingController@show'],
    ['/api/matching/refresh', 'POST', 'MatchingController@refresh'],
];
