<?php

declare(strict_types=1);

require_once __DIR__ . '/app/Helpers/functions.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/backend#', '', $path);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: http://localhost');
header('Access-Control-Allow-Credentials: true');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$routes = [];
foreach ([
    __DIR__ . '/routes/web.php',
    __DIR__ . '/routes/auth.php',
    __DIR__ . '/routes/startup.php',
    __DIR__ . '/routes/investor.php',
    __DIR__ . '/routes/matching.php',
    __DIR__ . '/routes/messaging.php',
    __DIR__ . '/routes/admin.php',
] as $routeFile) {
    foreach (require $routeFile as $route) {
        $routes[$route[0]] = [$route[1], $route[2]];
    }
}

if (!isset($routes[$path])) {
    json_response(['error' => 'Not found'], 404);
}

[$method, $handler] = $routes[$path];
if ($_SERVER['REQUEST_METHOD'] !== $method) {
    json_response(['error' => 'Method not allowed'], 405);
}

if (is_callable($handler)) {
    $handler();
} elseif (is_string($handler) && str_contains($handler, '@')) {
    [$controllerName, $action] = explode('@', $handler, 2);
    require_once __DIR__ . "/app/Controllers/{$controllerName}.php";
    $controller = new $controllerName();
    if (!method_exists($controller, $action)) {
        json_response(['error' => 'Endpoint not implemented'], 501);
    }
    $controller->{$action}();
}
