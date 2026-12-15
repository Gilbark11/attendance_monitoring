<?php
/**
 * Unauthorized Access Page
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/config/app.php';

$currentUser = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unauthorized - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>css/style.css" rel="stylesheet">
</head>
<body class="login-page">
    <div class="container">
        <div class="row justify-content-center align-items-center min-vh-100">
            <div class="col-md-6 col-lg-4">
                <div class="card shadow-lg border-0 text-center">
                    <div class="card-body p-5">
                        <div class="mb-4">
                            <i class="bi bi-shield-lock-fill text-danger" style="font-size: 4rem;"></i>
                        </div>
                        <h1 class="h3 fw-bold mb-3">Access Denied</h1>
                        <p class="text-muted mb-4">
                            You don't have permission to access this page. 
                            Please contact your administrator if you believe this is an error.
                        </p>
                        <div class="d-grid gap-2">
                            <a href="<?php echo BASE_URL; ?>" class="btn btn-primary">
                                <i class="bi bi-house-door me-2"></i>Go to Dashboard
                            </a>
                            <a href="<?php echo BASE_URL; ?>logout.php" class="btn btn-outline-secondary">
                                <i class="bi bi-box-arrow-right me-2"></i>Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>