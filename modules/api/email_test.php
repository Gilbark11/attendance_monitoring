<?php
/**
 * API: Test Email
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

try {
    $adminUser = getCurrentUser();
    $result = sendEmail(
        $adminUser['email'],
        'Test Email - OJT Attendance System',
        getTestEmailTemplate($adminUser['first_name']),
        true
    );
    
    if ($result) {
        logActivity('email_test_sent', 'Test email sent to admin');
        echo json_encode(['success' => true, 'message' => 'Test email sent successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to send test email. Check email settings and server configuration.']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

function getTestEmailTemplate($firstName) {
    $appName = defined('APP_NAME') ? APP_NAME : 'OJT Attendance System';
    return "
<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
</head>
<body style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
    <div style='background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%); padding: 30px; border-radius: 12px 12px 0 0; text-align: center;'>
        <h1 style='color: white; margin: 0; font-size: 28px;'>Test Email</h1>
    </div>
    <div style='background: #f8f9fa; padding: 30px; border-radius: 0 0 12px 12px; border: 1px solid #dee2e6; border-top: none;'>
        <p>Hello <strong>$firstName</strong>,</p>
        <p>This is a test email from <strong>$appName</strong>.</p>
        <div style='text-align: center; margin: 25px 0; padding: 20px; background: white; border-radius: 8px; border: 1px solid #dee2e6;'>
            <span style='display: inline-block; padding: 10px 20px; background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%); color: white; border-radius: 20px; font-weight: 600;'>
                <i class='bi bi-check-circle me-2'></i>Email System Working
            </span>
        </div>
        <p>If you received this email, your email notification system is configured correctly.</p>
        <hr style='border-color: #dee2e6; margin: 25px 0;'>
        <p style='font-size: 12px; color: #6c757d; text-align: center; margin: 0;'>
            This is an automated test message from <strong>$appName</strong>.<br>
            Sent at " . date('Y-m-d H:i:s') . "
        </p>
    </div>
</body>
</html>";
}