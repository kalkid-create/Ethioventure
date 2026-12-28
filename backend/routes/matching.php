<?php
return [
    ['/api/matches', 'GET', 'MatchingController@index'],
    ['/api/matches/{id}', 'GET', 'MatchingController@show'],
    ['/api/matches/{id}/request', 'POST', 'MatchingController@requestConnection'],
    ['/api/matches/{id}/accept', 'POST', 'MatchingController@acceptConnection'],
    ['/api/matches/{id}/decline', 'POST', 'MatchingController@declineConnection'],
    ['/api/matching/refresh', 'POST', 'MatchingController@refresh'],
];
