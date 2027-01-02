<?php
declare(strict_types=1);
require_once __DIR__ . '/app/Helpers/functions.php';
require_once __DIR__ . '/config/database.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);

$scriptName = str_replace(
    '\\',
    '/',
    (string) ($_SERVER['SCRIPT_NAME'] ?? '')
);
$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

if ($basePath !== '' &&
    $basePath !== '.' &&
    str_starts_with($path, $basePath . '/')) {
    $path = substr($path, strlen($basePath));
}

$path = '/' . trim($path, '/');

if ($path === '/') {
    $path = '/';
}

// Start session for non-OPTIONS requests
if ($_SERVER['REQUEST_METHOD'] !== 'OPTIONS') {
    require_once __DIR__ . '/app/Middleware/AuthMiddleware.php';
    AuthMiddleware::startSession();
}

require_once __DIR__ . '/app/Helpers/security.php';

// Response headers
header('Content-Type: application/json');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$configuredOrigin = rtrim((string) env('APP_URL', 'http://localhost'), '/');
$originHost = parse_url($origin, PHP_URL_HOST);
$isLocalOrigin = in_array($originHost, ['localhost', '127.0.0.1'], true);
$isConfiguredOrigin = $origin !== '' && rtrim($origin, '/') === $configuredOrigin;

if ($isConfiguredOrigin || $isLocalOrigin) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Accept, Authorization, Content-Type, X-CSRF-Token');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Load all application routes
$routes = [];

$routeFiles = [
    __DIR__ . '/routes/web.php',
    __DIR__ . '/routes/auth.php',
    __DIR__ . '/routes/verification.php',
    __DIR__ . '/routes/startup.php',
    __DIR__ . '/routes/investor.php',
    __DIR__ . '/routes/matching.php',
    __DIR__ . '/routes/messaging.php',
    __DIR__ . '/routes/notifications.php',
    __DIR__ . '/routes/documents.php',
    __DIR__ . '/routes/admin.php',
    __DIR__ . '/routes/analytics.php',
];

foreach ($routeFiles as $routeFile) {
    if (!file_exists($routeFile)) {
        error_log('Route file missing: ' . $routeFile);
        continue;
    }

    foreach (require $routeFile as $route) {
        $routes[$route[1] . ' ' . $route[0]] = [$route[1], $route[2]];
    }
}

// Match exact routes
$routeKey = $_SERVER['REQUEST_METHOD'] . ' ' . $path;
if (isset($routes[$routeKey])) {
    [$method, $handler] = $routes[$routeKey];
    $routeParams = [];

} else {
    // Match dynamic routes
    $matchedRoute = null;

    foreach ($routes as $routeKey => $route) {
        [$routeMethod, $routePath] = explode(' ', $routeKey, 2);
        if ($routeMethod !== $_SERVER['REQUEST_METHOD']) {
            continue;
        }
        $segments = preg_split(
            '/(\{[A-Za-z_][A-Za-z0-9_]*\})/',
            $routePath,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );

        $pattern = '';
        $parameterNames = [];

        foreach ($segments as $segment) {
            if (
                preg_match(
                    '/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/',
                    $segment,
                    $matches
                )
            ) {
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

// Validate route
if (!isset($method, $handler)) {
    json_response(['error' => 'Not found'], 404);
}

// Validate HTTP method
if ($_SERVER['REQUEST_METHOD'] !== $method) {
    json_response(['error' => 'Method not allowed'], 405);
}

// Validate CSRF for every session-state-changing API request.
if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

    if (!is_string($csrfToken) || !verify_csrf_token($csrfToken)) {
        json_response(['error' => 'Invalid or missing CSRF token'], 403);
    }
}

// Execute route handler
if (is_callable($handler)) {
    $handler();

} elseif (is_string($handler) && str_contains($handler, '@')) {

    [$controllerName, $action] = explode('@', $handler, 2);

    $controllerFile = __DIR__ . "/app/Controllers/{$controllerName}.php";

    if (!file_exists($controllerFile)) {
        json_response(['error' => 'Controller not found'], 500);
    }

    require_once $controllerFile;

    $controller = new $controllerName();

    if (!method_exists($controller, $action)) {
        json_response(['error' => 'Endpoint not implemented'], 501);
    }

    $controller->{$action}(...array_values($routeParams));
}
