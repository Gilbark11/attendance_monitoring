<?php
/**
 * API: Check Attendance Status
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireLogin();

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
// Students may only query their own status; admins may query any student
$studentId = hasRole('admin') ? ($input['student_id'] ?? ($_SESSION['user_id'] ?? 0)) : ($_SESSION['user_id'] ?? 0);

if (!$studentId) {
    echo json_encode(['success' => false, 'message' => 'Student ID required']);
    exit;
}

$db = getDB();
$today = date('Y-m-d');

$stmt = $db->prepare("SELECT time_in, time_out FROM attendance WHERE student_id = ? AND date = ?");
$stmt->execute([$studentId, $today]);
$attendance = $stmt->fetch();

echo json_encode([
    'success' => true,
    'has_timed_in' => $attendance && $attendance['time_in'] !== null,
    'has_timed_out' => $attendance && $attendance['time_out'] !== null,
    'time_in' => $attendance['time_in'] ?? null,
    'time_out' => $attendance['time_out'] ?? null
]);