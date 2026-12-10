<?php

return [
    ['/api/health', 'GET', static fn() => json_response(['status' => 'ok'])],
];
