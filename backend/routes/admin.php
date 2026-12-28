<?php
return [
    ['/api/admin/users', 'GET', 'AdminController@users'],
    ['/api/admin/users/{id}/status', 'PUT', 'AdminController@updateUserStatus'],
    ['/api/admin/reports', 'GET', 'AdminController@reports'],
];
