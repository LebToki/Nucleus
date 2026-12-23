<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(t_common('nucleus_dashboard') ?? 'Nucleus Dashboard'); ?></title>
    
    <!-- Bootstrap 5.3.2 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    
    <!-- Iconify -->
    <script type="module" src="https://unpkg.com/@iconify/script@4.1.0/dist/iconify.min.js"></script>
    
    <style>
        :root {
            --color-bg: #1a1f36;
            --color-bg-secondary: #222843;
            --color-bg-gradient-start: #1a1f36;
            --color-bg-gradient-end: #222843;
            --color-primary: #4cc9f0;
            --color-primary-dark: #265770;
            --color-success: #276749;
            --color-warning: #d97706;
            --color-error: #dc2626;
            --color-text: #ffffff;
            --color-text-secondary: #a0aab5;
        }
        
        body {
            background: var(--color-bg);
            color: var(--color-text);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        .dashboard-main-body {
            min-height: 100vh;
        }
        
        .radius-12 {
            border-radius: 12px;
        }
        
        .text-secondary-light {
            color: var(--color-text-secondary);
        }
        
        .bg-gradient-start-1 {
            background: linear-gradient(90deg, var(--color-bg-gradient-start), var(--color-bg-gradient-end));
        }
        
        .hover-text-primary {
            color: var(--color-primary);
        }
        
        .hover-text-primary:hover {
            color: var(--color-primary-dark);
        }
    </style>
</head>
<body>
    <div class="dashboard-main-body" id="dashboard">
        
        <!-- Header (below layoutTop.php) -->
        <div>
            
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
