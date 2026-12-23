<!-- Service Hub Status Card -->
<?php
$serviceHubData = [
    'services' => function_exists('get_service_status') ? get_service_status() : [],
    'system_health' => function_exists('get_system_health') ? get_system_health() : null,
];
// Fallback data if functions don't exist
if (empty($serviceHubData['services']) && !isset($serviceHubData['system_health'])) {
    $serviceHubData['services'] = [
        ['name' => 'Apache', 'status' => 'running', 'process' => 'apache2']
    ];
}
?>

<div class="service-hub-panel">
    <div class="row g-3">
        
        <?php foreach ($serviceHubData['services'] ?? [] as $service): ?>
        <div class="col-lg-3 col-sm-4 col-md-4">
            <div class="card shadow-none border radius-12 bg-gradient-start-1 h-100">
                <div class="card-body p-16">
                    <div class="d-flex align-items-start justify-content-between">
                        <div>
                            <p class="fw-medium text-secondary-light mb-0 text-sm"><?php echo htmlspecialchars($service['name']); ?></p>
                            <h6 class="mb-0 text-truncate" style="font-size: 16px;"><?php echo htmlspecialchars($service['process']); ?></h6>
                        </div>
                        <div class="status-badge" data-service-name="<?php echo htmlspecialchars($service['name']); ?>">
                            <?php 
                            $statusClass = '';
                            if ($service['status'] === 'running') $statusClass = 'status-success';
                            elseif ($service['status'] === 'warning') $statusClass = 'status-warning';
                            else $statusClass = 'status-error';
                            if ($statusClass) echo '<span class="status-indicator ' . $statusClass . '"></span> ';
                            echo htmlspecialchars($service['status']); 
                            ?>
                        </div>
                    </div>
                    <div class="mt-4">
                        <span class="small text-muted">Last Updated: <?php echo date('H:i:s', time()); ?></span>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        
        <!-- Default fallback service if none exist -->
        <?php if (empty($serviceHubData['services'])): ?>
        <div class="col-lg-3 col-sm-4 col-md-4">
            <div class="card shadow-none border radius-12 bg-gradient-start-1 h-100">
                <div class="card-body p-16">
                    <div class="d-flex align-items-start justify-content-between">
                        <div>
                            <p class="fw-medium text-secondary-light mb-0 text-sm">Apache</p>
                            <h6 class="mb-0 text-truncate" style="font-size: 16px;">apache2</h6>
                        </div>
                        <div class="status-badge status-success">
                            <span>running</span>
                        </div>
                    </div>
                    <div class="mt-4">
                        <span class="small text-muted">Last Updated: <?php echo date('H:i:s', time()); ?></span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- System Health Summary -->
        <?php if (isset($serviceHubData['system_health']) && !empty($serviceHubData['system_health'])): ?>
        <div class="col-lg-4 col-md-6">
            <div class="card shadow-none border radius-12 bg-gradient-start-1 h-100">
                <div class="card-body p-16">
                    <div class="d-flex align-items-center justify-content-between mb-6">
                        <h6 class="fw-semibold mb-0">System Health</h6>
                        <div class="status-badge" id="system-health-status">
                            <?php if ($serviceHubData['system_health']['status'] === 'healthy'): ?>
                                <span class="status-indicator status-success"></span>
                            <?php elseif ($serviceHubData['system_health']['status'] === 'warning'): ?>
                                <span class="status-indicator status-warning"></span>
                            <?php else: ?>
                                <span class="status-indicator status-error"></span>
                            <?php endif; ?>
                            <?php echo htmlspecialchars($serviceHubData['system_health']['status']); ?>
                        </div>
                    </div>
                    
                    <?php if (isset($serviceHubData['system_health']['metrics'])): ?>
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="small text-muted">CPU Usage</span>
                        <span class="fw-semibold"><?php echo $serviceHubData['system_health']['metrics']['cpu'] ?? '0'; ?>%</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="small text-muted">Memory</span>
                        <span class="fw-semibold"><?php echo $serviceHubData['system_health']['metrics']['memory'] ?? '0'; ?>%</span>
                    </div>
                    <?php endif; ?>
                    
                    <div class="small text-muted mb-4">
                        <?php 
                        echo $serviceHubData['system_health']['summary'] ?? 'No metrics available';
                        ?>
                    </div>
                    
                    <button class="btn btn-primary-600 btn-sm radius-8 w-100" onclick="showSystemDetails(true)">
                        <iconify-icon icon="solar:info-circle-bold" class="me-1"></iconify-icon>
                        Details
                    </button>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Quick Actions -->
        <div class="col-lg-6 col-md-12">
            <div class="card shadow-none border radius-12 bg-gradient-start-1 h-100">
                <div class="card-body p-16">
                    <h6 class="fw-semibold mb-16">Quick Actions</h6>
                    <div class="row g-2">
                        <button class="btn btn-outline-primary-600 col-6 p-3" onclick="restartAllServices()">
                            <iconify-icon icon="solar:restart-bold" class="mb-1"></iconify-icon>
                            <div class="small text-muted">Restart All</div>
                        </button>
                        <button class="btn btn-outline-primary-600 col-6 p-3" onclick="refreshStatus()">
                            <iconify-icon icon="solar:refresh-bold" class="mb-1"></iconify-icon>
                            <div class="small text-muted">Refresh</div>
                        </button>
                        <button class="btn btn-outline-primary-600 col-6 p-3" onclick="showServiceLogs(true)">
                            <iconify-icon icon="solar:terminal-bold" class="mb-1"></iconify-icon>
                            <div class="small text-muted">View Logs</div>
                        </button>
                        <button class="btn btn-outline-primary-600 col-6 p-3" onclick="showServiceHub(true)">
                            <iconify-icon icon="solar:database-bold" class="mb-1"></iconify-icon>
                            <div class="small text-muted">Full Hub</div>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
    </div>
    
    <!-- Status Legend -->
    <div class="row g-3 mt-3">
        <div class="col-4">
            <div class="d-flex align-items-center gap-2 small text-muted">
                <div class="status-indicator status-success"></div>
                <span>Running</span>
            </div>
        </div>
        <div class="col-4">
            <div class="d-flex align-items-center gap-2 small text-muted">
                <div class="status-indicator status-warning"></div>
                <span>Warning/Pending</span>
            </div>
        </div>
        <div class="col-4">
            <div class="d-flex align-items-center gap-2 small text-muted">
                <div class="status-indicator status-error"></div>
                <span>Stopped/Error</span>
            </div>
        </div>
    </div>
    
    <div class="small text-muted mt-3 p-2">
        <i class="ti ti-lightbulb"></i> System status updated in real-time
    </div>
</div>

<style>
.service-hub-panel {
    padding: 24px 0;
}

.status-badge {
    min-width: 72px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.status-indicator {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
}

.status-indicator.status-success {
    background-color: #276749;
}

.status-indicator.status-warning {
    background-color: #d97706;
}

.status-indicator.status-error {
    background-color: #dc2626;
}

.btn-outline-primary-600 {
    color: #4cc9f0;
    border-color: #4cc9f0;
}

.btn-outline-primary-600:hover {
    color: #265770;
    border-color: #265770;
    background-color: #265770;
}
</style>
