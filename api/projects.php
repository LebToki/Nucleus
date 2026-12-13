<?php
/**
 * Nucleus - Projects API
 * Description: API for project visibility operations
 * Version: 3.2.0
 */

// Load configuration and helper functions
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

if (function_exists('check_auth')) {
    check_auth();
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

try {
    if ($action === 'list_ignored') {
        $result = ['success' => true, 'ignored_projects' => getIgnoredProjects()];
    } else {
        if ($action !== 'ignore' && $action !== 'unignore') {
            throw new InvalidArgumentException('Invalid action specified.');
        }
        $token = $data['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) || !verifyCSRFToken($token)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'CSRF token validation failed']);
            return;
        }
        $projectName = $data['project'] ?? '';
        if (!is_string($projectName) || $projectName === '') {
            throw new InvalidArgumentException('Project name is required.');
        }

        $ignore = $action === 'ignore';
        $result = [
            'success' => true,
            'message' => $ignore ? 'Project ignored successfully' : 'Project unignored successfully',
            'ignored_projects' => setProjectIgnored($projectName, $ignore),
        ];
    }

    echo json_encode(['success' => true, 'data' => $result]);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (RuntimeException $e) {
    http_response_code(500);
    error_log('Project API: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Failed to save the ignored projects list.']);
}
