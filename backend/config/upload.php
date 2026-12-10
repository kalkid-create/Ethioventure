<?php

return [
    'max_size' => (int) env('UPLOAD_MAX_SIZE', 10485760),
    'path' => dirname(__DIR__) . '/' . env('UPLOAD_PATH', 'public/uploads'),
];
