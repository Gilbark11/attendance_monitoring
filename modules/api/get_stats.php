<?php
/**
 * API: Get Dashboard Stats
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireLogin();

header('Content-Type: application/json');

if (!hasRole('admin')) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    $stats = getAdminDashboardStats();
    echo json_encode(['success' => true, 'stats' => $stats]);
} catch (Exception $e) {
    error_log("API Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}