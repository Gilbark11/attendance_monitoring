<?php
/**
 * Student Entry Point
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../config/app.php';
requireRole('student');

header('Location: ' . BASE_URL . 'modules/student/dashboard.php');
exit;