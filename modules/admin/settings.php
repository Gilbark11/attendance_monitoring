<?php
/**
 * System Settings - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'System Settings';

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $action = $_POST['form_action'] ?? '';
        
        if ($action === 'save_settings') {
            $settings = [
                'default_required_hours' => floatval($_POST['default_required_hours'] ?? 300),
                'time_in_start' => $_POST['time_in_start'] ?? '07:00:00',
                'time_in_end' => $_POST['time_in_end'] ?? '09:00:00',
                'time_out_start' => $_POST['time_out_start'] ?? '16:00:00',
                'time_out_end' => $_POST['time_out_end'] ?? '18:00:00',
                'qr_code_expiry_hours' => intval($_POST['qr_code_expiry_hours'] ?? 24),
                'session_timeout' => intval($_POST['session_timeout'] ?? 3600),
            ];
            
            foreach ($settings as $key => $value) {
                setSetting($key, $value, null, $_SESSION['user_id']);
            }
            
            logActivity('settings_updated', 'System settings updated');
            $message = 'Settings saved successfully!';
        } elseif ($action === 'change_admin_password') {
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
                $error = 'All fields are required.';
            } elseif ($newPassword !== $confirmPassword) {
                $error = 'New passwords do not match.';
            } elseif (strlen($newPassword) < 8) {
                $error = 'Password must be at least 8 characters.';
            } else {
                $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($currentPassword, $user['password'])) {
                    $hashedPassword = password_hash($newPassword, PASSWORD_HASH_ALGO, ['cost' => PASSWORD_HASH_COST]);
                    $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                    if ($stmt->execute([$hashedPassword, $_SESSION['user_id']])) {
                        logActivity('admin_password_changed', 'Admin password changed');
                        $message = 'Password changed successfully!';
                    } else {
                        $error = 'Failed to change password.';
                    }
                } else {
                    $error = 'Current password is incorrect.';
                }
            }
        }
    }
}

// Get current settings
$settings = [
    'default_required_hours' => getSetting('default_required_hours', 300),
    'time_in_start' => getSetting('time_in_start', '07:00:00'),
    'time_in_end' => getSetting('time_in_end', '09:00:00'),
    'time_out_start' => getSetting('time_out_start', '16:00:00'),
    'time_out_end' => getSetting('time_out_end', '18:00:00'),
    'qr_code_expiry_hours' => getSetting('qr_code_expiry_hours', 24),
    'session_timeout' => getSetting('session_timeout', 3600),
];

// Get system stats
$stmt = $db->query("
    SELECT 
        (SELECT COUNT(*) FROM users WHERE role = 'student') as total_students,
        (SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'active') as active_students,
        (SELECT COUNT(*) FROM attendance) as total_attendance,
        (SELECT COUNT(*) FROM qr_codes) as total_qr_codes,
        (SELECT COUNT(*) FROM geofence_settings) as total_geofences
");
$systemStats = $stmt->fetch();

$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>css/style.css" rel="stylesheet">
</head>
<body>
    <?php include __DIR__ . '/../../includes/navbar.php'; ?>
    
    <main class="main-content" style="min-height: calc(100vh - 76px);">
        <div class="container-fluid py-4">
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">System Settings</h1>
                    <p class="text-muted mb-0">Configure system-wide settings and preferences</p>
                </div>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <div class="row g-4">
                <!-- System Statistics -->
                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-graph-up me-2"></i>System Statistics</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 text-center">
                                <div class="col-6">
                                    <div class="stat-value text-primary"><?php echo $systemStats['total_students']; ?></div>
                                    <div class="stat-label">Total Students</div>
                                </div>
                                <div class="col-6">
                                    <div class="stat-value text-success"><?php echo $systemStats['active_students']; ?></div>
                                    <div class="stat-label">Active Students</div>
                                </div>
                                <div class="col-6">
                                    <div class="stat-value text-info"><?php echo $systemStats['total_attendance']; ?></div>
                                    <div class="stat-label">Attendance Records</div>
                                </div>
                                <div class="col-6">
                                    <div class="stat-value text-warning"><?php echo $systemStats['total_qr_codes']; ?></div>
                                    <div class="stat-label">QR Codes</div>
                                </div>
                                <div class="col-6">
                                    <div class="stat-value text-secondary"><?php echo $systemStats['total_geofences']; ?></div>
                                    <div class="stat-label">Geofences</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="card mt-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>Quick Actions</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <a href="<?php echo BASE_URL; ?>admin/qr_codes.php?action=generate" class="btn btn-outline-primary">
                                    <i class="bi bi-qr-code me-2"></i>Generate QR Codes
                                </a>
                                <a href="<?php echo BASE_URL; ?>admin/geofence.php" class="btn btn-outline-success">
                                    <i class="bi bi-geo-alt me-2"></i>Configure Geofence
                                </a>
                                <a href="<?php echo BASE_URL; ?>admin/reports.php" class="btn btn-outline-info">
                                    <i class="bi bi-file-earmark-text me-2"></i>Generate Reports
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Settings Form -->
                <div class="col-xl-8">
                    <!-- Attendance Settings -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-clock me-2"></i>Attendance Time Settings</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="save_settings">
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">Default Required Hours</label>
                                        <input type="number" class="form-control" name="default_required_hours" value="<?php echo $settings['default_required_hours']; ?>" min="1" step="0.5">
                                    </div>
                                </div>
                                
                                <hr>
                                <h6 class="mb-3">Time In Window</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">Earliest Time In</label>
                                        <input type="time" class="form-control" name="time_in_start" value="<?php echo $settings['time_in_start']; ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Latest Time In (Late Threshold)</label>
                                        <input type="time" class="form-control" name="time_in_end" value="<?php echo $settings['time_in_end']; ?>">
                                    </div>
                                </div>
                                
                                <hr>
                                <h6 class="mb-3">Time Out Window</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">Earliest Time Out</label>
                                        <input type="time" class="form-control" name="time_out_start" value="<?php echo $settings['time_out_start']; ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Latest Time Out</label>
                                        <input type="time" class="form-control" name="time_out_end" value="<?php echo $settings['time_out_end']; ?>">
                                    </div>
                                </div>
                                
                                <hr>
                                <h6 class="mb-3">Other Settings</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">QR Code Expiry (Hours)</label>
                                        <input type="number" class="form-control" name="qr_code_expiry_hours" value="<?php echo $settings['qr_code_expiry_hours']; ?>" min="1" max="168">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Session Timeout (Seconds)</label>
                                        <input type="number" class="form-control" name="session_timeout" value="<?php echo $settings['session_timeout']; ?>" min="300" max="86400">
                                    </div>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- Admin Password Change -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-key me-2"></i>Change Admin Password</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="change_admin_password">
                                
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Current Password</label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" name="current_password" required>
                                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="current_password"><i class="bi bi-eye"></i></button>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">New Password</label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" name="new_password" id="adminNewPass" required minlength="8">
                                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="adminNewPass"><i class="bi bi-eye"></i></button>
                                        </div>
                                        <div class="form-text">Min 8 characters</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Confirm New Password</label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" name="confirm_password" id="adminConfirmPass" required>
                                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="adminConfirmPass"><i class="bi bi-eye"></i></button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex gap-2 mt-3">
                                    <button type="submit" class="btn btn-warning"><i class="bi bi-key me-1"></i>Change Password</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- System Info -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>System Information</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-borderless mb-0">
                                <tbody>
                                    <tr>
                                        <th scope="row" class="text-muted" style="width: 30%;">Application</th>
                                        <td><?php echo APP_NAME; ?> v<?php echo APP_VERSION; ?></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="text-muted">PHP Version</th>
                                        <td><?php echo PHP_VERSION; ?></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="text-muted">Database</th>
                                        <td>MySQL / MariaDB</td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="text-muted">Timezone</th>
                                        <td><?php echo date_default_timezone_get(); ?></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="text-muted">Server Time</th>
                                        <td><?php echo date('Y-m-d H:i:s'); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
