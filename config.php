<?php

/**
 * Nucleus System Configuration
 * 
 * Audit Status: T-07 | Verified Secure Execution
 * 
 * Core Principle: Decoupled Logic - Componentized View.
 * 
 * State Management: Use config.php as the primary source of truth for environment variables.
 * 
 */

// Database Configuration
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'nucleus_db');
define('DB_USER', 'nucleus_admin');
define('DB_PASS', 'REPLACE_WITH_SECURE_PASSWORD');

// Environment Settings
define('APP_ENV', 'production');
define('APP_DEBUG', false);

// System Integration (Audit T-07: Ensure non-root execution)
define('SYSTEM_COMMAND_USER', 'www-data');
define('SYSTEM_COMMAND_TIMEOUT', 60);
define('ALLOWED_SERVICES', ['nginx', 'mysql', 'redis', 'php-fpm']);

// Host Ownership & Permissions
define('HOST_OWNER_USER', 'www-data');
define('HOST_OWNER_GROUP', 'www-data');
define('FILE_PERMISSIONS', 0644);
define('DIR_PERMISSIONS', 0755);

// Paths
define('BASE_PATH', __DIR__ . '/');
define('LOG_PATH', __DIR__ . '/logs/');

return [
    'db' => [
        'host' => DB_HOST,
        'name' => DB_NAME,
        'user' => DB_USER,
        'pass' => DB_PASS,
    ],
    'system' => [
        'user' => SYSTEM_COMMAND_USER,
        'timeout' => SYSTEM_COMMAND_TIMEOUT,
        'allowed_services' => ALLOWED_SERVICES,
        'permissions' => [
            'file' => FILE_PERMISSIONS,
            'dir' => DIR_PERMISSIONS,
        ],
    ],
    'paths' => [
        'base' => BASE_PATH,
        'logs' => LOG_PATH,
    ],
];