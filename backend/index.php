<?php

declare(strict_types=1);

require_once __DIR__ . '/app/Helpers/functions.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

$path = rawurldecode($path);

$basePath = '/Ethio Venture/backend';

if (str_starts_with($path, $basePath)) {
    $path = substr($path, strlen($basePath));
}

$path = '/' . trim($path, '/');


if (str_starts_with($path, $basePath)) {
    $path = substr($path, strlen($basePath));
}

$path = '/' . trim($path, '/');

if ($path === '/') {
    $path = '/';
}

if ($_SERVER['REQUEST_METHOD'] !== 'OPTIONS') {
    require_once __DIR__ . '/app/Middleware/AuthMiddleware.php';
    AuthMiddleware::startSession();
}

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

if (isset($routes[$path])) {
    [$method, $handler] = $routes[$path];
    $routeParams = [];
} else {
    $matchedRoute = null;

    foreach ($routes as $routePath => $route) {
        $segments = preg_split(
            '/(\{[A-Za-z_][A-Za-z0-9_]*\})/',
            $routePath,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        $pattern = '';
        $parameterNames = [];

        foreach ($segments as $segment) {
            if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/', $segment, $matches)) {
                $parameterNames[] = $matches[1];
                $pattern .= '([^/]+)';
            } else {
                $pattern .= preg_quote($segment, '#');
            }
        }

        if (preg_match('#^' . $pattern . '$#D', $path, $matches)) {
            $routeParams = [];
            foreach ($parameterNames as $index => $parameterName) {
                $routeParams[$parameterName] = $matches[$index + 1];
            }

            [$method, $handler] = $route;
            $matchedRoute = true;
            break;
        }
    }

    if ($matchedRoute === null) {
        json_response(['error' => 'Not found'], 404);
    }
}

if (!isset($method, $handler)) {
    json_response(['error' => 'Not found'], 404);
}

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
    $controller->{$action}(...array_values($routeParams));
}
