<?php
/**
 * Cron: Check Missed Attendance & Send Notifications
 * OJT Attendance Monitoring System
 * 
 * Run this script via cron (e.g., every hour during business hours)
 * Example: 0 * 7-18 * * 1-5 /usr/bin/php /path/to/check_missed_attendance.php
 */

if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden: CLI only.'); }
require_once __DIR__ . '/config/app.php';

try {
    $result = checkAndNotifyMissedAttendance();
    
    echo "Missed attendance check completed at " . date('Y-m-d H:i:s') . PHP_EOL;
    echo "Notifications sent: " . ($result['sent'] ?? 0) . PHP_EOL;
    echo "Errors: " . ($result['errors'] ?? 0) . PHP_EOL;
    
    if (!empty($result['details'])) {
        foreach ($result['details'] as $detail) {
            echo "  - {$detail['student']}: {$detail['type']} - {$detail['status']}" . PHP_EOL;
        }
    }
    
} catch (Exception $e) {
    error_log("Cron error: " . $e->getMessage());
    echo "Error: " . $e->getMessage() . PHP_EOL;
    exit(1);
}