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
                'email_enabled' => isset($_POST['email_enabled']) ? '1' : '0',
                'email_from_email' => sanitize($_POST['email_from_email'] ?? ''),
                'email_from_name' => sanitize($_POST['email_from_name'] ?? ''),
                'email_reply_to' => sanitize($_POST['email_reply_to'] ?? ''),
                'email_bcc' => sanitize($_POST['email_bcc'] ?? ''),
                'email_admin_alert' => sanitize($_POST['email_admin_alert'] ?? ''),
                'email_smtp_host' => sanitize($_POST['email_smtp_host'] ?? ''),
                'email_smtp_port' => intval($_POST['email_smtp_port'] ?? 587),
                'email_smtp_user' => sanitize($_POST['email_smtp_user'] ?? ''),
                'email_smtp_pass' => $_POST['email_smtp_pass'] ?? '', // Don't sanitize password
                'email_smtp_secure' => sanitize($_POST['email_smtp_secure'] ?? 'tls'),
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
    'email_enabled' => getSetting('email_enabled', '0'),
    'email_from_email' => getSetting('email_from_email', 'noreply@localhost'),
    'email_from_name' => getSetting('email_from_name', 'OJT Attendance System'),
    'email_reply_to' => getSetting('email_reply_to', 'noreply@localhost'),
    'email_bcc' => getSetting('email_bcc', ''),
    'email_admin_alert' => getSetting('email_admin_alert', ''),
    'email_smtp_host' => getSetting('email_smtp_host', ''),
    'email_smtp_port' => getSetting('email_smtp_port', '587'),
    'email_smtp_user' => getSetting('email_smtp_user', ''),
    'email_smtp_pass' => getSetting('email_smtp_pass', ''),
    'email_smtp_secure' => getSetting('email_smtp_secure', 'tls'),
];

// Get system stats
$stmt = $db->query("
    SELECT 
        (SELECT COUNT(*) FROM users WHERE role = 'student') as total_students,
        (SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'active') as active_students,
        (SELECT COUNT(*) FROM attendance) as total_attendance,
        (SELECT COUNT(*) FROM qr_codes) as total_qr_codes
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
                                <a href="<?php echo BASE_URL; ?>modules/admin/qr_codes.php?action=generate" class="btn btn-outline-primary">
                                    <i class="bi bi-qr-code me-2"></i>Generate QR Codes
                                </a>
                                <a href="<?php echo BASE_URL; ?>modules/admin/reports.php" class="btn btn-outline-info">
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
                    
                    <!-- Email Settings -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-envelope me-2"></i>Email Notifications</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="save_settings">
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <div class="form-check form-switch mt-3">
                                            <input class="form-check-input" type="checkbox" name="email_enabled" id="email_enabled" value="1" <?php echo $settings['email_enabled'] === '1' ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-bold" for="email_enabled">Enable Email Notifications</label>
                                        </div>
                                        <div class="form-text">When enabled, students will receive email notifications for time in/out records, and admins will receive alerts for anomalies.</div>
                                    </div>
                                </div>
                                
                                <hr>
                                <h6 class="mb-3">Email Configuration</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">From Email <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" name="email_from_email" value="<?php echo htmlspecialchars($settings['email_from_email']); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">From Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="email_from_name" value="<?php echo htmlspecialchars($settings['email_from_name']); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Reply-To Email</label>
                                        <input type="email" class="form-control" name="email_reply_to" value="<?php echo htmlspecialchars($settings['email_reply_to']); ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">BCC (All Notifications)</label>
                                        <input type="email" class="form-control" name="email_bcc" value="<?php echo htmlspecialchars($settings['email_bcc']); ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Admin Alert Email</label>
                                        <input type="email" class="form-control" name="email_admin_alert" value="<?php echo htmlspecialchars($settings['email_admin_alert']); ?>">
                                        <div class="form-text">Receives anomaly alerts (missed time in/out)</div>
                                    </div>
                                </div>
                                
                                <hr>
                                <h6 class="mb-3">SMTP Settings (Optional)</h6>
                                <div class="alert alert-info">
                                    <i class="bi bi-info-circle me-2"></i>Leave blank to use PHP's built-in mail() function. Fill in for SMTP authentication.
                                </div>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">SMTP Host</label>
                                        <input type="text" class="form-control" name="email_smtp_host" value="<?php echo htmlspecialchars($settings['email_smtp_host']); ?>" placeholder="smtp.example.com">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">SMTP Port</label>
                                        <input type="number" class="form-control" name="email_smtp_port" value="<?php echo htmlspecialchars($settings['email_smtp_port']); ?>" min="1" max="65535">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Encryption</label>
                                        <select class="form-select" name="email_smtp_secure">
                                            <option value="tls" <?php echo $settings['email_smtp_secure'] === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                            <option value="ssl" <?php echo $settings['email_smtp_secure'] === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                            <option value="none" <?php echo $settings['email_smtp_secure'] === 'none' ? 'selected' : ''; ?>>None</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">SMTP Username</label>
                                        <input type="text" class="form-control" name="email_smtp_user" value="<?php echo htmlspecialchars($settings['email_smtp_user']); ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">SMTP Password</label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" name="email_smtp_pass" id="smtp_pass" value="<?php echo htmlspecialchars($settings['email_smtp_pass']); ?>">
                                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="smtp_pass"><i class="bi bi-eye"></i></button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Email Settings</button>
                                    <button type="button" class="btn btn-outline-secondary" onclick="testEmail()"><i class="bi bi-send me-1"></i>Test Email</button>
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
    
    <script>
    async function testEmail() {
        const btn = event.target.closest('button');
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Sending...';
        btn.disabled = true;
        
        try {
            const formData = new FormData();
            formData.append('action', 'test_email');
            formData.append('<?php echo CSRF_TOKEN_NAME; ?>', '<?php echo $csrfToken; ?>');
            
            const response = await fetch('<?php echo BASE_URL; ?>modules/api/email_test.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            
            if (result.success) {
                showToast('Test email sent successfully!', 'success');
            } else {
                showToast('Failed: ' + result.message, 'danger');
            }
        } catch (error) {
            showToast('Error: ' + error.message, 'danger');
        } finally {
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    }
    
    function showToast(message, type = 'info') {
        const toastContainer = document.getElementById('toast-container') || createToastContainer();
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type} border-0`;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">${message}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast, { delay: 5000 });
        bsToast.show();
    }
    
    function createToastContainer() {
        const container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        document.body.appendChild(container);
        return container;
    }
    </script>
</body>
</html>
