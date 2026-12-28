<?php

return [
    // Conversation list
    ['/api/conversations', 'GET', 'MessageController@conversations'],

    // Individual conversation
    ['/api/conversations/{id}', 'GET', 'MessageController@conversation'],

    // Conversation message history
    ['/api/conversations/{id}/messages', 'GET', 'MessageController@messages'],

    // Send a message
    ['/api/messages', 'POST', 'MessageController@send'],

    // Mark conversation messages as read
    ['/api/conversations/{id}/read', 'POST', 'MessageController@markRead'],

    // Unread message count
    ['/api/messages/unread-count', 'GET', 'MessageController@unreadCount'],
];
