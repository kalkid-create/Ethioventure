<?php
return [
    ['/api/investors', 'GET', 'InvestorController@index'],
    ['/api/investors/{id}', 'GET', 'InvestorController@show'],
];
