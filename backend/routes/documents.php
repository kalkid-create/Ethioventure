<?php

return [
    ['/api/documents', 'GET', 'DocumentController@index'],
    ['/api/documents', 'POST', 'DocumentController@upload'],
    ['/api/documents/{id}/download', 'GET', 'DocumentController@download'],
    ['/api/documents/{id}', 'DELETE', 'DocumentController@delete'],
];
