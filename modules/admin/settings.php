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
$success = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $postAction = $_POST['form_action'] ?? '';
        
        if ($postAction === 'save_attendance') {
            $timeInStart = sanitize($_POST['time_in_start'] ?? '');
            $timeInEnd = sanitize($_POST['time_in_end'] ?? '');
            $timeOutStart = sanitize($_POST['time_out_start'] ?? '');
            $timeOutEnd = sanitize($_POST['time_out_end'] ?? '');
            $qrExpiry = intval($_POST['qr_code_expiry_hours'] ?? 24);
            $weekdays = isset($_POST['ojt_weekdays']) ? implode(',', array_map('intval', $_POST['ojt_weekdays'])) : '1,2,3,4,5';
            $defaultHours = floatval($_POST['default_required_hours'] ?? 300);
            $sessionTimeout = intval($_POST['session_timeout'] ?? 3600);
            $autoAbsent = isset($_POST['auto_absent_enabled']) ? '1' : '0';
            $timezone = sanitize($_POST['timezone'] ?? 'Asia/Manila');
            
            if ($qrExpiry < 1 || $qrExpiry > 168) {
                $error = 'QR code expiry must be between 1 and 168 hours.';
            } elseif ($sessionTimeout < 300 || $sessionTimeout > 86400) {
                $error = 'Session timeout must be between 300 and 86400 seconds.';
            } else {
                $settings = [
                    'time_in_start' => $timeInStart,
                    'time_in_end' => $timeInEnd,
                    'time_out_start' => $timeOutStart,
                    'time_out_end' => $timeOutEnd,
                    'qr_code_expiry_hours' => $qrExpiry,
                    'ojt_weekdays' => $weekdays,
                    'default_required_hours' => $defaultHours,
                    'session_timeout' => $sessionTimeout,
                    'auto_absent_enabled' => $autoAbsent,
                    'timezone' => $timezone,
                ];
                
                $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, setting_description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                foreach ($settings as $key => $value) {
                    $descriptions = [
                        'time_in_start' => 'Time-in window start (HH:MM)',
                        'time_in_end' => 'Time-in window end (HH:MM)',
                        'time_out_start' => 'Time-out window start (HH:MM)',
                        'time_out_end' => 'Time-out window end (HH:MM)',
                        'qr_code_expiry_hours' => 'QR code expiration in hours',
                        'ojt_weekdays' => 'OJT scheduled weekdays (1=Mon, 7=Sun)',
                        'default_required_hours' => 'Default required hours for new students',
                        'session_timeout' => 'Session timeout in seconds',
                        'auto_absent_enabled' => 'Enable nightly auto-absent marking (0/1)',
                        'timezone' => 'System timezone',
                    ];
                    $stmt->execute([$key, $value, $descriptions[$key] ?? '']);
                }
                
                logActivity('settings_updated', 'Updated attendance settings');
                $success = 'Attendance settings saved successfully!';
            }
        } elseif ($postAction === 'save_email') {
            $emailEnabled = isset($_POST['email_enabled']) ? '1' : '0';
            $smtpHost = sanitize($_POST['smtp_host'] ?? '');
            $smtpPort = intval($_POST['smtp_port'] ?? 587);
            $smtpUsername = sanitize($_POST['smtp_username'] ?? '');
            $smtpPassword = $_POST['smtp_password'] ?? '';
            $smtpEncryption = sanitize($_POST['smtp_encryption'] ?? 'tls');
            $fromEmail = sanitize($_POST['from_email'] ?? '');
            $fromName = sanitize($_POST['from_name'] ?? APP_NAME);
            $replyTo = sanitize($_POST['reply_to'] ?? $fromEmail);
            $bcc = sanitize($_POST['bcc'] ?? '');
            $missedReminder = isset($_POST['missed_attendance_reminder']) ? '1' : '0';
            $missedReminderTime = sanitize($_POST['missed_attendance_reminder_time'] ?? '09:00');
            
            if ($emailEnabled && (!$smtpHost || !$smtpUsername || !$fromEmail)) {
                $error = 'SMTP Host, Username, and From Email are required when email is enabled.';
            } elseif ($emailEnabled && !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                $error = 'Invalid From Email address.';
            } else {
                $settings = [
                    'email_enabled' => $emailEnabled,
                    'email_smtp_host' => $smtpHost,
                    'email_smtp_port' => $smtpPort,
                    'email_smtp_user' => $smtpUsername,
                    'email_smtp_secure' => $smtpEncryption,
                    'email_from_email' => $fromEmail,
                    'email_from_name' => $fromName,
                    'email_reply_to' => $replyTo,
                    'email_bcc' => $bcc,
                ];
                
                $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, setting_description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                foreach ($settings as $key => $value) {
                    $descriptions = [
                        'email_enabled' => 'Enable email notifications (0/1)',
                        'email_smtp_host' => 'SMTP server hostname',
                        'email_smtp_port' => 'SMTP server port',
                        'email_smtp_user' => 'SMTP username',
                        'email_smtp_pass' => 'SMTP password (encrypted)',
                        'email_smtp_secure' => 'SMTP encryption (tls/ssl/none)',
                        'email_from_email' => 'From email address',
                        'email_from_name' => 'From name',
                        'email_reply_to' => 'Reply-to email',
                        'email_bcc' => 'BCC email (optional)',
                    ];
                    
                    if ($key === 'email_smtp_pass') {
                        if ($value !== '') {
                            // Encrypt password before storing
                            $value = openssl_encrypt($value, 'AES-256-CBC', ENCRYPTION_KEY, 0, ENCRYPTION_IV);
                        } else {
                            continue; // Don't update empty password
                        }
                    }
                    
                    $stmt->execute([$key, $value, $descriptions[$key] ?? '']);
                }
                
                logActivity('settings_updated', 'Updated email settings');
                $success = 'Email settings saved successfully!';
            }
        } elseif ($postAction === 'test_email') {
            $testEmail = sanitize($_POST['test_email'] ?? '');
            
            if (!$testEmail || !filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address to test.';
            } else {
                $emailSettings = [
                    'enabled' => getSetting('email_enabled', '0') === '1',
                    'smtp_host' => getSetting('email_smtp_host', ''),
                    'smtp_port' => getSetting('email_smtp_port', '587'),
                    'smtp_user' => getSetting('email_smtp_user', ''),
                    'smtp_pass' => getSetting('email_smtp_pass', ''),
                    'smtp_secure' => getSetting('email_smtp_secure', 'tls'),
                    'from_email' => getSetting('email_from_email', ''),
                    'from_name' => getSetting('email_from_name', APP_NAME),
                ];
                
                // Decrypt password
                if ($emailSettings['smtp_pass']) {
                    try {
                        $emailSettings['smtp_pass'] = openssl_decrypt($emailSettings['smtp_pass'], 'AES-256-CBC', ENCRYPTION_KEY, 0, ENCRYPTION_IV);
                    } catch (Exception $e) {
                        $emailSettings['smtp_pass'] = '';
                    }
                }
                
                if (!$emailSettings['enabled'] || !$emailSettings['smtp_host'] || !$emailSettings['smtp_user'] || !$emailSettings['from_email']) {
                    $error = 'Please save and enable email settings first before testing.';
                } else {
                    require_once __DIR__ . '/../../config/email.php';
                    // Use PHP's mail with SMTP settings
                    $headers = [
                        "MIME-Version: 1.0",
                        "Content-Type: text/html; charset=UTF-8",
                        "From: {$emailSettings['from_name']} <{$emailSettings['from_email']}>",
                    ];
                    $params = "-f{$emailSettings['from_email']}";
                    
                    $result = @mail($testEmail, 'Test Email from ' . APP_NAME, 
                        '<h3>Test Email</h3><p>This is a test email from your OJT Attendance Monitoring System.</p><p>If you received this, email configuration is working correctly.</p>', 
                        implode("\r\n", $headers), $params);
                    
                    if ($result) {
                        logActivity('email_test', "Sent test email to $testEmail");
                        $success = 'Test email sent successfully!';
                    } else {
                        $error = 'Failed to send test email. Check SMTP settings and error log.';
                    }
                }
            }
        } elseif ($postAction === 'save_security') {
            $minPasswordLength = intval($_POST['min_password_length'] ?? 8);
            $passwordExpiry = intval($_POST['password_expiry_days'] ?? 90);
            $maxLoginAttempts = intval($_POST['max_login_attempts'] ?? 5);
            $lockoutDuration = intval($_POST['lockout_duration_minutes'] ?? 15);
            
            if ($minPasswordLength < 6 || $minPasswordLength > 32) {
                $error = 'Minimum password length must be between 6 and 32.';
            } elseif ($maxLoginAttempts < 3 || $maxLoginAttempts > 20) {
                $error = 'Max login attempts must be between 3 and 20.';
            } else {
                $settings = [
                    'min_password_length' => $minPasswordLength,
                    'password_expiry_days' => $passwordExpiry,
                    'max_login_attempts' => $maxLoginAttempts,
                    'lockout_duration_minutes' => $lockoutDuration,
                ];
                
                $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, setting_description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                foreach ($settings as $key => $value) {
                    $descriptions = [
                        'min_password_length' => 'Minimum password length',
                        'password_expiry_days' => 'Password expiry in days (0 = never)',
                        'max_login_attempts' => 'Max failed login attempts before lockout',
                        'lockout_duration_minutes' => 'Lockout duration in minutes',
                    ];
                    $stmt->execute([$key, $value, $descriptions[$key] ?? '']);
                }
                
                logActivity('settings_updated', 'Updated security settings');
                $success = 'Security settings saved successfully!';
            }
        } elseif ($postAction === 'run_auto_absent') {
            $targetDate = sanitize($_POST['target_date'] ?? date('Y-m-d', strtotime('-1 day')));
            
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
                $error = 'Invalid date format.';
            } else {
                // Run the mark_absent logic inline
                $weekdays = getSetting('ojt_weekdays', '1,2,3,4,5');
                $scheduledDays = array_map('intval', explode(',', $weekdays));
                $dayOfWeek = (int)date('N', strtotime($targetDate));
                
                if (!in_array($dayOfWeek, $scheduledDays)) {
                    $error = 'Selected date is not a scheduled OJT day.';
                } else {
                    // Check holidays
                    $stmt = $db->prepare("SELECT 1 FROM holidays WHERE date = ?");
                    $stmt->execute([$targetDate]);
                    if ($stmt->fetch()) {
                        $error = 'Selected date is a holiday.';
                    } else {
                        $processed = 0;
                        $excused = 0;
                        $absent = 0;
                        
                        $stmt = $db->prepare("
                            SELECT u.id 
                            FROM users u 
                            WHERE u.role = 'student' AND u.status = 'active'
                        ");
                        $stmt->execute();
                        $students = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        
                        foreach ($students as $studentId) {
                            // Check if already has attendance for this date
                            $stmt = $db->prepare("SELECT id, time_in, time_out FROM attendance WHERE student_id = ? AND date = ?");
                            $stmt->execute([$studentId, $targetDate]);
                            $existing = $stmt->fetch();
                            
                            if ($existing) {
                                if ($existing['time_in'] && !$existing['time_out']) {
                                    // Incomplete - mark absent
                                    $stmt = $db->prepare("UPDATE attendance SET status = 'absent', time_in = NULL, time_out = NULL, rendered_hours = 0 WHERE id = ?");
                                    $stmt->execute([$existing['id']]);
                                    $absent++;
                                    $processed++;
                                }
                                continue;
                            }
                            
                            // Check approved leave
                            $stmt = $db->prepare("
                                SELECT 1 FROM leave_requests 
                                WHERE student_id = ? AND status = 'approved' 
                                AND ? BETWEEN date_from AND date_to
                            ");
                            $stmt->execute([$studentId, $targetDate]);
                            if ($stmt->fetch()) {
                                $stmt = $db->prepare("
                                    INSERT INTO attendance (student_id, date, status, time_in, time_out, rendered_hours) 
                                    VALUES (?, ?, 'excused', NULL, NULL, 0)
                                ");
                                $stmt->execute([$studentId, $targetDate]);
                                $excused++;
                                $processed++;
                                continue;
                            }
                            
                            // Mark absent
                            $stmt = $db->prepare("
                                INSERT INTO attendance (student_id, date, status, time_in, time_out, rendered_hours) 
                                VALUES (?, ?, 'absent', NULL, NULL, 0)
                            ");
                            $stmt->execute([$studentId, $targetDate]);
                            $absent++;
                            $processed++;
                        }
                        
                        logActivity('manual_auto_absent', "Manual auto-absent run for $targetDate: $processed processed ($absent absent, $excused excused)");
                        $success = "Auto-absent marking completed for $targetDate: $processed students processed ($absent marked absent, $excused excused).";
                    }
                }
            }
        }
    }
}

// Load current settings
$settings = [];
$stmt = $db->query("SELECT setting_key, setting_value FROM system_settings");
foreach ($stmt->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Decrypt email password for display (masked)
if (isset($settings['email_smtp_pass']) && $settings['email_smtp_pass']) {
    try {
        $decrypted = openssl_decrypt($settings['email_smtp_pass'], 'AES-256-CBC', ENCRYPTION_KEY, 0, ENCRYPTION_IV);
        $settings['email_smtp_pass_display'] = str_repeat('*', strlen($decrypted));
    } catch (Exception $e) {
        $settings['email_smtp_pass_display'] = '********';
    }
} else {
    $settings['email_smtp_pass_display'] = '';
}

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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">System Settings</h1>
                    <p class="text-muted mb-0">Configure system-wide settings for attendance, email, and security</p>
                </div>
            </div>
            
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <ul class="nav nav-tabs mb-4" id="settingsTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="attendance-tab" data-bs-toggle="tab" data-bs-target="#attendance" type="button" role="tab">
                        <i class="bi bi-clock me-1"></i>Attendance
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="email-tab" data-bs-toggle="tab" data-bs-target="#email" type="button" role="tab">
                        <i class="bi bi-envelope me-1"></i>Email
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#security" type="button" role="tab">
                        <i class="bi bi-shield-lock me-1"></i>Security
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="maintenance-tab" data-bs-toggle="tab" data-bs-target="#maintenance" type="button" role="tab">
                        <i class="bi bi-tools me-1"></i>Maintenance
                    </button>
                </li>
            </ul>
            
            <div class="tab-content" id="settingsTabsContent">
                <!-- Attendance Settings -->
                <div class="tab-pane fade show active" id="attendance" role="tabpanel">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-clock me-2"></i>Attendance Windows & QR Codes</h5></div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="save_attendance">
                                
                                <h6 class="mb-3">Time Windows (Classification Only)</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-3">
                                        <label class="form-label">Time-In Start</label>
                                        <input type="time" class="form-control" name="time_in_start" value="<?php echo htmlspecialchars($settings['time_in_start'] ?? '07:00'); ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Time-In End</label>
                                        <input type="time" class="form-control" name="time_in_end" value="<?php echo htmlspecialchars($settings['time_in_end'] ?? '09:00'); ?>">
                                        <div class="form-text">After this = Late</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Time-Out Start</label>
                                        <input type="time" class="form-control" name="time_out_start" value="<?php echo htmlspecialchars($settings['time_out_start'] ?? '16:00'); ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Time-Out End</label>
                                        <input type="time" class="form-control" name="time_out_end" value="<?php echo htmlspecialchars($settings['time_out_end'] ?? '18:00'); ?>">
                                        <div class="form-text">Before this = Early Leave</div>
                                    </div>
                                </div>
                                
                                <h6 class="mb-3">QR Code & Scheduling</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-3">
                                        <label class="form-label">QR Code Expiry (Hours)</label>
                                        <input type="number" class="form-control" name="qr_code_expiry_hours" value="<?php echo htmlspecialchars($settings['qr_code_expiry_hours'] ?? 24); ?>" min="1" max="168">
                                        <div class="form-text">1-168 hours (1 week max)</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Default Required Hours</label>
                                        <input type="number" class="form-control" name="default_required_hours" value="<?php echo htmlspecialchars($settings['default_required_hours'] ?? 300); ?>" min="1" step="0.5">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Session Timeout (Seconds)</label>
                                        <input type="number" class="form-control" name="session_timeout" value="<?php echo htmlspecialchars($settings['session_timeout'] ?? 3600); ?>" min="300" max="86400">
                                        <div class="form-text">Default: 3600 (1 hour)</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Timezone</label>
                                        <select class="form-select" name="timezone">
                                            <option value="Asia/Manila" <?php echo ($settings['timezone'] ?? '') === 'Asia/Manila' ? 'selected' : ''; ?>>Asia/Manila (PHT)</option>
                                            <option value="UTC" <?php echo ($settings['timezone'] ?? '') === 'UTC' ? 'selected' : ''; ?>>UTC</option>
                                            <option value="America/New_York" <?php echo ($settings['timezone'] ?? '') === 'America/New_York' ? 'selected' : ''; ?>>America/New_York (EST)</option>
                                            <option value="Europe/London" <?php echo ($settings['timezone'] ?? '') === 'Europe/London' ? 'selected' : ''; ?>>Europe/London (GMT)</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <h6 class="mb-3">OJT Weekdays</h6>
                                <div class="row g-3 mb-4">
                                    <?php
                                    $selectedWeekdays = explode(',', $settings['ojt_weekdays'] ?? '1,2,3,4,5');
                                    $dayNames = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                                    for ($i = 1; $i <= 7; $i++): ?>
                                        <div class="col-md-2 col-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="ojt_weekdays[]" value="<?php echo $i; ?>" id="weekday_<?php echo $i; ?>" <?php echo in_array((string)$i, $selectedWeekdays) ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="weekday_<?php echo $i; ?>"><?php echo $dayNames[$i]; ?></label>
                                            </div>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                                
                                <h6 class="mb-3">Auto-Absent Marking</h6>
                                <div class="form-check form-switch mb-4">
                                    <input class="form-check-input" type="checkbox" name="auto_absent_enabled" id="auto_absent_enabled" value="1" <?php echo ($settings['auto_absent_enabled'] ?? '1') === '1' ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="auto_absent_enabled">Enable nightly auto-absent marking (runs via cron)</label>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Attendance Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Email Settings -->
                <div class="tab-pane fade" id="email" role="tabpanel">
                    <div class="card mb-4">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-envelope me-2"></i>SMTP Configuration</h5></div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="save_email">
                                
                                <div class="form-check form-switch mb-4">
                                    <input class="form-check-input" type="checkbox" name="email_enabled" id="email_enabled" value="1" <?php echo ($settings['email_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
                                    <label class="form-check-label fw-medium" for="email_enabled">Enable Email Notifications</label>
                                </div>
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <label class="form-label">SMTP Host</label>
                                        <input type="text" class="form-control" name="smtp_host" value="<?php echo htmlspecialchars($settings['email_smtp_host'] ?? ''); ?>" placeholder="smtp.gmail.com">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">SMTP Port</label>
                                        <input type="number" class="form-control" name="smtp_port" value="<?php echo htmlspecialchars($settings['email_smtp_port'] ?? 587); ?>" min="1" max="65535">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Encryption</label>
                                        <select class="form-select" name="smtp_encryption">
                                            <option value="tls" <?php echo ($settings['email_smtp_secure'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS (587)</option>
                                            <option value="ssl" <?php echo ($settings['email_smtp_secure'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL (465)</option>
                                            <option value="none" <?php echo ($settings['email_smtp_secure'] ?? '') === 'none' ? 'selected' : ''; ?>>None (25)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">SMTP Username</label>
                                        <input type="text" class="form-control" name="smtp_username" value="<?php echo htmlspecialchars($settings['email_smtp_user'] ?? ''); ?>" placeholder="your_email@gmail.com">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">SMTP Password</label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" name="smtp_password" value="" placeholder="Leave blank to keep current">
                                            <span class="input-group-text"><?php echo $settings['email_smtp_pass_display'] ?: 'Not set'; ?></span>
                                        </div>
                                        <div class="form-text">Leave blank to keep current password</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">From Email <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" name="from_email" value="<?php echo htmlspecialchars($settings['email_from_email'] ?? ''); ?>" placeholder="noreply@school.edu" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">From Name</label>
                                        <input type="text" class="form-control" name="from_name" value="<?php echo htmlspecialchars($settings['email_from_name'] ?? APP_NAME); ?>" placeholder="<?php echo APP_NAME; ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Reply-To Email</label>
                                        <input type="email" class="form-control" name="reply_to" value="<?php echo htmlspecialchars($settings['email_reply_to'] ?? ''); ?>" placeholder="reply@school.edu">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">BCC (Optional)</label>
                                        <input type="email" class="form-control" name="bcc" value="<?php echo htmlspecialchars($settings['email_bcc'] ?? ''); ?>" placeholder="bcc@school.edu">
                                    </div>
                                </div>
                                
                                <h6 class="mb-3">Missed Attendance Reminders</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-4">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="missed_attendance_reminder" id="missed_attendance_reminder" value="1" <?php echo ($settings['email_missed_reminder'] ?? '0') === '1' ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="missed_attendance_reminder">Enable missed attendance emails</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Send Time</label>
                                        <input type="time" class="form-control" name="missed_attendance_reminder_time" value="<?php echo htmlspecialchars($settings['email_missed_reminder_time'] ?? '09:00'); ?>">
                                    </div>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Email Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-send me-2"></i>Test Email</h5></div>
                        <div class="card-body">
                            <form method="POST" class="row g-3">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="test_email">
                                <div class="col-md-6">
                                    <label class="form-label">Test Email Address</label>
                                    <input type="email" class="form-control" name="test_email" placeholder="your@email.com" required>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-send me-1"></i>Send Test Email</button>
                                </div>
                            </form>
                            <div class="alert alert-info mt-3 mb-0 small">
                                <i class="bi bi-info-circle me-1"></i>
                                Save email settings first. Test uses current saved configuration.
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Security Settings -->
                <div class="tab-pane fade" id="security" role="tabpanel">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-shield-lock me-2"></i>Password & Login Security</h5></div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="save_security">
                                
                                <div class="row g-3 mb-4">
                                    <div class="col-md-4">
                                        <label class="form-label">Min Password Length</label>
                                        <input type="number" class="form-control" name="min_password_length" value="<?php echo htmlspecialchars($settings['min_password_length'] ?? 8); ?>" min="6" max="32">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Password Expiry (Days)</label>
                                        <input type="number" class="form-control" name="password_expiry_days" value="<?php echo htmlspecialchars($settings['password_expiry_days'] ?? 90); ?>" min="0" max="365">
                                        <div class="form-text">0 = never expires</div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Max Login Attempts</label>
                                        <input type="number" class="form-control" name="max_login_attempts" value="<?php echo htmlspecialchars($settings['max_login_attempts'] ?? 5); ?>" min="3" max="20">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Lockout Duration (Minutes)</label>
                                        <input type="number" class="form-control" name="lockout_duration_minutes" value="<?php echo htmlspecialchars($settings['lockout_duration_minutes'] ?? 15); ?>" min="5" max="1440">
                                    </div>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Security Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Maintenance -->
                <div class="tab-pane fade" id="maintenance" role="tabpanel">
                    <div class="card mb-4">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-calendar-x me-2"></i>Manual Auto-Absent Run</h5></div>
                        <div class="card-body">
                            <form method="POST" class="row g-3">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="run_auto_absent">
                                <div class="col-md-4">
                                    <label class="form-label">Target Date</label>
                                    <input type="date" class="form-control" name="target_date" value="<?php echo date('Y-m-d', strtotime('-1 day')); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-warning w-100" onclick="return confirm('Run auto-absent marking for this date? This cannot be undone.');">
                                        <i class="bi bi-play-circle me-1"></i>Run Now
                                    </button>
                                </div>
                            </form>
                            <div class="alert alert-warning mt-3 mb-0 small">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                Normally runs nightly via cron (<code>mark_absent.php</code>). Use for manual runs or missed dates. Marks absent for scheduled days (excluding holidays). Students with approved leave get <strong>excused</strong>. Incomplete sessions become <strong>absent</strong>.
                            </div>
                        </div>
                    </div>
                    
                    <div class="card mb-4">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-database me-2"></i>Database Info</h5></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="text-center p-3 bg-light rounded">
                                        <div class="fw-bold fs-3 text-primary"><?php echo number_format($db->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn()); ?></div>
                                        <div class="text-muted small">Total Students</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-center p-3 bg-light rounded">
                                        <div class="fw-bold fs-3 text-info"><?php echo number_format($db->query("SELECT COUNT(*) FROM attendance")->fetchColumn()); ?></div>
                                        <div class="text-muted small">Attendance Records</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-center p-3 bg-light rounded">
                                        <div class="fw-bold fs-3 text-warning"><?php echo number_format($db->query("SELECT COUNT(*) FROM leave_requests")->fetchColumn()); ?></div>
                                        <div class="text-muted small">Leave Requests</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-trash me-2"></i>Clear Old Data</h5></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="alert alert-danger">
                                        <h6 class="mb-2"><i class="bi bi-exclamation-triangle me-1"></i>Dangerous Actions</h6>
                                        <p class="mb-2 small">These actions cannot be undone. Use with extreme caution.</p>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <button class="btn btn-outline-danger btn-sm" disabled><i class="bi bi-calendar-x me-1"></i>Clear Attendance > 1 Year</button>
                                            <button class="btn btn-outline-danger btn-sm" disabled><i class="bi bi-envelope me-1"></i>Clear Read Notifications > 90 Days</button>
                                            <button class="btn btn-outline-danger btn-sm" disabled><i class="bi bi-clipboard-data me-1"></i>Clear Activity Logs > 1 Year</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>