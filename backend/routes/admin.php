<?php
return [
    ['/api/admin/users', 'GET', 'AdminController@users'],
    ['/api/admin/users/{id}/status', 'PUT', 'AdminController@updateUserStatus'],
    ['/api/admin/verification-applications', 'GET', 'AdminController@verificationApplications'],
    ['/api/admin/verification-applications/{id}/review', 'PUT', 'AdminController@reviewVerification'],
    ['/api/admin/reports', 'GET', 'AdminController@reports'],
];
