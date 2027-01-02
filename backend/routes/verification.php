<?php

return [
    ['/api/verification', 'GET', 'VerificationController@mine'],
    ['/api/verification', 'PUT', 'VerificationController@save'],
    ['/api/verification/submit', 'POST', 'VerificationController@submit'],
];
