<?php
/**
 * Router Module
 * Handles incoming requests and routes them to the appropriate controller or view.
 */

require_once __DIR__ . '/config.php';

/**
 * Route Registry
 * Maps URL paths to file components.
 */
$routeMap = [
    // Hub Navigation
    'hub' => 'pages/hub.php',
    'hub/overview' => 'pages/hub_overview.php',
    'hub/services' => 'pages/hub_services.php',
    'hub/analytics' => 'pages/hub_analytics.php',

    // Service Management Actions
    'hub/service/view' => 'pages/service_view.php',
    'hub/service/edit' => 'pages/service_edit.php',
    'hub/service/delete' => 'includes/service_actions.php',
    
    // Direct Actions
    'hub/action/restart' => 'includes/service_actions.php',
    'hub/action/stop' => 'includes/service_actions.php',
    'hub/action/start' => 'includes/service_actions.php',
    'hub/action/reload' => 'includes/service_actions.php',
];

/**
 * Parse Request URI
 */
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$requestUri = trim($requestUri, '/');

// Handle Hub with parameters (e.g., /hub/service/123)
if (preg_match('/^hub\/service\/(\d+)$/', $requestUri, $matches)) {
    $serviceId = $matches[1];
    $target = $routeMap['hub/service/view'];
    if (file_exists(__DIR__ . '/' . $target)) {
        $_GET['service_id'] = $serviceId;
        require __DIR__ . '/' . $target;
        exit;
    }
}

// Handle standard routes
if (array_key_exists($requestUri, $routeMap)) {
    $target = $routeMap[$requestUri];
    if (file_exists(__DIR__ . '/' . $target)) {
        require __DIR__ . '/' . $target;
        exit;
    }
}

// 404 Not Found
header("HTTP/1.0 404 Not Found");
if (file_exists(__DIR__ . '/pages/404.php')) {
    require __DIR__ . '/pages/404.php';
} else {
    echo "404 Not Found";
}
