<?php
return [
    ['/api/conversations', 'GET', 'MessageController@conversations'],
    ['/api/messages', 'POST', 'MessageController@send'],
];
