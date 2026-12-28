<?php
return [
    ['/api/investors', 'GET', 'InvestorController@index'],
    ['/api/investors/profile', 'GET', 'InvestorController@profile'],
    ['/api/investors/create', 'POST', 'InvestorController@createProfile'],
    ['/api/investors/update', 'PUT', 'InvestorController@updateProfile'],
    ['/api/investors/profile-image', 'POST', 'InvestorController@uploadImage'],
    ['/api/investors/dashboard', 'GET', 'InvestorController@dashboard'],
    ['/api/investors/investments', 'GET', 'InvestorController@investments'],
    ['/api/investors/investments', 'POST', 'InvestorController@createInvestment'],
    ['/api/investors/funding-requests', 'GET', 'InvestorController@fundingRequests'],
    ['/api/investors/matches', 'GET', 'InvestorController@matches'],
    ['/api/investors/{id}', 'GET', 'InvestorController@show'],
];
