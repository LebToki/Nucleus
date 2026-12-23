<?php
/**
 * Service Management API
 * Handles starting, stopping, and reloading systemd services
 */

namespace Api;

use Includes\ServiceManager;
use Includes\Response;

class ServiceManagerAPI {
    private ServiceManager $manager;
    private Response $response;

    public function __construct(Response $response) {
        $this->response = $response;
        $this->manager = new ServiceManager();
    }

    /**
     * Start a service (camelCase for methods/variables)
     */
    public function start(string $service): void {
        try {
            $result = $this->manager->startService($service);
            $this->response->json([
                'success' => true,
                'service' => $service,
                'status' => $result['status']
            ]);
        } catch (\Exception $e) {
            $this->response->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Stop a service (camelCase for methods/variables)
     */
    public function stop(string $service): void {
        try {
            $result = $this->manager->stopService($service);
            $this->response->json([
                'success' => true,
                'service' => $service,
                'status' => $result['status']
            ]);
        } catch (\Exception $e) {
            $this->response->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Reload a service (camelCase for methods/variables)
     */
    public function reload(string $service): void {
        try {
            $result = $this->manager->reloadService($service);
            $this->response->json([
                'success' => true,
                'service' => $service,
                'status' => $result['status']
            ]);
        } catch (\Exception $e) {
            $this->response->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Restart a service (camelCase for methods/variables)
     */
    public function restart(string $service): void {
        try {
            $result = $this->manager->restartService($service);
            $this->response->json([
                'success' => true,
                'service' => $service,
                'status' => $result['status']
            ]);
        } catch (\Exception $e) {
            $this->response->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get service status (camelCase for methods/variables)
     */
    public function status(string $service): void {
        try {
            $result = $this->manager->getStatus($service);
            $this->response->json([
                'success' => true,
                'service' => $service,
                'status' => $result['status']
            ]);
        } catch (\Exception $e) {
            $this->response->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * List all services (camelCase for methods/variables)
     */
    public function listServices(): void {
        try {
            $services = $this->manager->getServices();
            $this->response->json([
                'success' => true,
                'services' => $services
            ]);
        } catch (\Exception $e) {
            $this->response->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }
}

// Router dispatch
if (isset($_SERVER['REQUEST_METHOD'])) {
    switch ($_SERVER['PATH_INFO'] ?? '') {
        case '/start':
        case '/start/':
            (new ServiceManagerAPI(new Response()))->start($_GET['service'] ?? '');
            exit;
        case '/stop':
        case '/stop/':
            (new ServiceManagerAPI(new Response()))->stop($_GET['service'] ?? '');
            exit;
        case '/restart':
        case '/restart/':
            (new ServiceManagerAPI(new Response()))->restart($_GET['service'] ?? '');
            exit;
        case '/reload':
        case '/reload/':
            (new ServiceManagerAPI(new Response()))->reload($_GET['service'] ?? '');
            exit;
        case '/status':
        case '/status/':
            (new ServiceManagerAPI(new Response()))->status($_GET['service'] ?? '');
            exit;
        case '/services':
        case '/services/':
            (new ServiceManagerAPI(new Response()))->listServices();
            exit;
        default:
            $response = new Response();
            $response->json([
                'error' => 'Invalid endpoint'
            ]);
    }
}
?>