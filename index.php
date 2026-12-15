<?php
/**
 * Main Entry Point
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/config/app.php';

if (isLoggedIn()) {
    if (hasRole('admin')) {
        header('Location: ' . BASE_URL . 'modules/admin/dashboard.php');
    } else {
        header('Location: ' . BASE_URL . 'modules/student/dashboard.php');
    }
} else {
    header('Location: ' . BASE_URL . 'login.php');
}
exit;
