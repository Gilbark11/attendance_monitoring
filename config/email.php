<?php
/**
 * Email Notification Functions
 * OJT Attendance Monitoring System
 */

// Send email using PHP's mail() with proper headers
function sendEmail($to, $subject, $message, $isHtml = true) {
    $settings = getEmailSettings();
    
    if (!$settings['enabled']) {
        return ['success' => false, 'message' => 'Email notifications disabled'];
    }
    
    if (empty($to)) {
        return ['success' => false, 'message' => 'No recipient'];
    }
    
    $headers = [];
    $headers[] = "MIME-Version: 1.0";
    $headers[] = "Content-Type: " . ($isHtml ? 'text/html' : 'text/plain') . "; charset=UTF-8";
    $headers[] = "From: {$settings['from_name']} <{$settings['from_email']}>";
    $headers[] = "Reply-To: {$settings['reply_to']}";
    $headers[] = "X-Mailer: " . APP_NAME . " v" . APP_VERSION;
    
    if (!empty($settings['bcc'])) {
        $headers[] = "Bcc: {$settings['bcc']}";
    }
    
    $headersStr = implode("\r\n", $headers);
    
    // Add sendmail -f parameter for better deliverability
    $params = "-f{$settings['from_email']}";
    
    $result = @mail($to, $subject, $message, $headersStr, $params);
    
    if ($result) {
        return ['success' => true, 'message' => 'Email sent'];
    } else {
        return ['success' => false, 'message' => 'Mail function failed'];
    }
}

// Get email settings from database
function getEmailSettings() {
    $db = getDB();
    
    $defaults = [
        'enabled' => false,
        'from_email' => 'noreply@localhost',
        'from_name' => APP_NAME,
        'reply_to' => 'noreply@localhost',
        'bcc' => '',
        'smtp_host' => '',
        'smtp_port' => 587,
        'smtp_user' => '',
        'smtp_pass' => '',
        'smtp_secure' => 'tls'
    ];
    
    $keys = array_keys($defaults);
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    
    $stmt = $db->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ($placeholders)");
    $stmt->execute($keys);
    $results = $stmt->fetchAll();
    
    $settings = $defaults;
    foreach ($results as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
    return $settings;
}

// Save email settings
function saveEmailSettings($data, $userId = null) {
    $db = getDB();
    $userId = $userId ?? ($_SESSION['user_id'] ?? null);
    
    $allowedKeys = ['email_enabled', 'email_from_email', 'email_from_name', 'email_reply_to', 'email_bcc', 
                    'email_smtp_host', 'email_smtp_port', 'email_smtp_user', 'email_smtp_pass', 'email_smtp_secure'];
    
    foreach ($allowedKeys as $key) {
        if (isset($data[$key])) {
            setSetting($key, $data[$key], null, $userId);
        }
    }
    
    logActivity('email_settings_updated', 'Email settings updated');
    return true;
}

// Send attendance notification to student
function notifyStudentAttendance($studentId, $type, $time, $status = null) {
    $db = getDB();
    $stmt = $db->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    
    if (!$student || empty($student['email'])) {
        return ['success' => false, 'message' => 'No email on file'];
    }
    
    $subject = "Attendance {$type} Recorded - " . APP_NAME;
    $message = getAttendanceEmailTemplate($student['first_name'], $type, $time, $status);
    
    return sendEmail($student['email'], $subject, $message);
}

// Send missed attendance alert to student
function notifyMissedTimeIn($studentId, $date) {
    $db = getDB();
    $stmt = $db->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    
    if (!$student || empty($student['email'])) {
        return false;
    }
    
    $subject = "Missed Time In Alert - " . APP_NAME;
    $message = getMissedAttendanceTemplate($student['first_name'], 'Time In', $date);
    
    return sendEmail($student['email'], $subject, $message);
}

function notifyMissedTimeOut($studentId, $date) {
    $db = getDB();
    $stmt = $db->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    
    if (!$student || empty($student['email'])) {
        return false;
    }
    
    $subject = "Missed Time Out Alert - " . APP_NAME;
    $message = getMissedAttendanceTemplate($student['first_name'], 'Time Out', $date);
    
    return sendEmail($student['email'], $subject, $message);
}

// Send admin alert for anomalies
function notifyAdminAnomaly($type, $details) {
    $settings = getEmailSettings();
    if (empty($settings['admin_alert_email'])) {
        return false;
    }
    
    $subject = "System Alert: {$type} - " . APP_NAME;
    $message = getAdminAlertTemplate($type, $details);
    
    return sendEmail($settings['admin_alert_email'], $subject, $message);
}

// Email Templates
function getAttendanceEmailTemplate($firstName, $type, $time, $status) {
    $typeLabel = $type === 'time_in' ? 'Time In' : 'Time Out';
    $statusLabel = '';
    if ($status === 'late') $statusLabel = ' (Late)';
    elseif ($status === 'early_leave') $statusLabel = ' (Early Leave)';
    
    return "
<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #2563eb; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { background: #f8fafc; padding: 20px; border: 1px solid #e2e8f0; }
        .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 12px; color: #64748b; border-radius: 0 0 8px 8px; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; }
        .badge-primary { background: #dbeafe; color: #1e40af; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .badge-success { background: #dcfce7; color: #166534; }
    </style>
</head>
<body>
    <div class='container'>
        <div class='header'>
            <h2>Attendance {$typeLabel} Recorded</h2>
        </div>
        <div class='content'>
            <p>Hello <strong>{$firstName}</strong>,</p>
            <p>Your {$typeLabel} has been successfully recorded.</p>
            <div style='text-align: center; margin: 20px 0;'>
                <span class='badge badge-primary'>{$typeLabel}</span>
                <span class='badge badge-primary' style='margin-left: 10px;'>{$time}</span>
                " . ($statusLabel ? "<span class='badge badge-warning' style='margin-left: 10px;'>{$statusLabel}</span>" : "") . "
            </div>
            <p>Keep up the good work with your OJT!</p>
        </div>
        <div class='footer'>
            <p>This is an automated message from <strong>" . APP_NAME . "</strong>.</p>
            <p>Please do not reply to this email.</p>
        </div>
    </div>
</body>
</html>";
}

function getMissedAttendanceTemplate($firstName, $type, $date) {
    return "
<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #dc2626; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { background: #fef2f2; padding: 20px; border: 1px solid #fecaca; }
        .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 12px; color: #64748b; border-radius: 0 0 8px 8px; }
        .alert { background: #fee2e2; border-left: 4px solid #dc2626; padding: 15px; margin: 15px 0; }
    </style>
</head>
<body>
    <div class='container'>
        <div class='header'>
            <h2>⚠ Missed {$type} Alert</h2>
        </div>
        <div class='content'>
            <p>Hello <strong>{$firstName}</strong>,</p>
            <div class='alert'>
                <strong>You missed your {$type} on {$date}.</strong>
            </div>
            <p>Please make sure to scan the QR code next time. If you have already timed in/out, please contact your administrator.</p>
            <p>Your attendance is important for your OJT completion.</p>
        </div>
        <div class='footer'>
            <p>This is an automated alert from <strong>" . APP_NAME . "</strong>.</p>
        </div>
    </div>
</body>
</html>";
}

function getAdminAlertTemplate($type, $details) {
    return "
<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #ea580c; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
        .content { background: #fff7ed; padding: 20px; border: 1px solid #fed7aa; }
        .footer { background: #f1f5f9; padding: 15px; text-align: center; font-size: 12px; color: #64748b; border-radius: 0 0 8px 8px; }
        .details { background: white; padding: 15px; border-radius: 6px; font-family: monospace; white-space: pre-wrap; }
    </style>
</head>
<body>
    <div class='container'>
        <div class='header'>
            <h2>System Alert: {$type}</h2>
        </div>
        <div class='content'>
            <p><strong>Alert Type:</strong> {$type}</p>
            <p><strong>Time:</strong> " . date('Y-m-d H:i:s') . "</p>
            <p><strong>Details:</strong></p>
            <div class='details'>" . htmlspecialchars($details) . "</div>
            <p>Please review and take appropriate action.</p>
        </div>
        <div class='footer'>
            <p>This is an automated alert from <strong>" . APP_NAME . "</strong>.</p>
        </div>
    </div>
</body>
</html>";
}

// Check for missed time-ins and send alerts (run via cron)
function checkAndNotifyMissedAttendance() {
    $db = getDB();
    $today = date('Y-m-d');
    $timeInEnd = getSetting('time_in_end', '09:00:00');
    $timeOutEnd = getSetting('time_out_end', '18:00:00');
    $currentTime = date('H:i:s');
    
    $result = [
        'sent' => 0,
        'errors' => 0,
        'details' => []
    ];
    
    // Check missed time-in (after time_in_end)
    if ($currentTime > $timeInEnd) {
        $stmt = $db->prepare("
            SELECT u.id, u.email, u.first_name, u.last_name
            FROM users u
            LEFT JOIN attendance a ON a.student_id = u.id AND a.date = ?
            WHERE u.role = 'student' AND u.status = 'active'
            AND (a.time_in IS NULL OR a.id IS NULL)
            AND u.email IS NOT NULL AND u.email != ''
        ");
        $stmt->execute([$today]);
        $missedStudents = $stmt->fetchAll();
        
        foreach ($missedStudents as $student) {
            $success = notifyMissedTimeIn($student['id'], $today);
            if ($success) {
                $result['sent']++;
                $result['details'][] = ['student' => $student['first_name'] . ' ' . $student['last_name'], 'type' => 'missed_time_in', 'status' => 'sent'];
            } else {
                $result['errors']++;
                $result['details'][] = ['student' => $student['first_name'] . ' ' . $student['last_name'], 'type' => 'missed_time_in', 'status' => 'failed'];
            }
        }
    }
    
    // Check missed time-out (after time_out_end)
    if ($currentTime > $timeOutEnd) {
        $stmt = $db->prepare("
            SELECT u.id, u.email, u.first_name, u.last_name
            FROM users u
            JOIN attendance a ON a.student_id = u.id AND a.date = ?
            WHERE u.role = 'student' AND u.status = 'active'
            AND a.time_in IS NOT NULL
            AND a.time_out IS NULL
            AND u.email IS NOT NULL AND u.email != ''
        ");
        $stmt->execute([$today]);
        $missedStudents = $stmt->fetchAll();
        
        foreach ($missedStudents as $student) {
            $success = notifyMissedTimeOut($student['id'], $today);
            if ($success) {
                $result['sent']++;
                $result['details'][] = ['student' => $student['first_name'] . ' ' . $student['last_name'], 'type' => 'missed_time_out', 'status' => 'sent'];
            } else {
                $result['errors']++;
                $result['details'][] = ['student' => $student['first_name'] . ' ' . $student['last_name'], 'type' => 'missed_time_out', 'status' => 'failed'];
            }
        }
    }
    
    logActivity('missed_attendance_check', "Checked missed attendance for $today (Sent: {$result['sent']}, Errors: {$result['errors']})");
    
    return $result;
}