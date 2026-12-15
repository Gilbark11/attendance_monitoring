<?php
/**
 * Admin Entry Point
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../config/app.php';
requireRole('admin');

header('Location: ' . BASE_URL . 'modules/admin/dashboard.php');
exit;