<?php

return [
    // List notifications
    ['/api/notifications', 'GET', 'NotificationController@index'],

    // Unread notification count
    ['/api/notifications/unread-count', 'GET', 'NotificationController@unreadCount'],

    // Mark all notifications as read
    ['/api/notifications/read-all', 'POST', 'NotificationController@markAllRead'],

    // Mark one notification as read
    ['/api/notifications/{id}/read', 'POST', 'NotificationController@markRead'],

    // Delete one notification
    ['/api/notifications/{id}', 'DELETE', 'NotificationController@delete'],
];
