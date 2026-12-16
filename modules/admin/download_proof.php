<?php
/**
 * Admin: Download Leave Proof
 * OJT Attendance Monitoring System
 * Serves student-uploaded proof files (stored outside the web root path).
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$requestId = intval($_GET['request_id'] ?? 0);

$db = getDB();
$stmt = $db->prepare("SELECT proof_path FROM leave_requests WHERE id = ?");
$stmt->execute([$requestId]);
$proof = $stmt->fetchColumn();

if (!$proof) {
    http_response_code(404);
    exit('Proof file not found.');
}

$dir = realpath(__DIR__ . '/../../uploads/leaves/');
$path = $dir ? realpath($dir . DIRECTORY_SEPARATOR . basename($proof)) : false;

if (!$path || strpos($path, $dir) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('Proof file not found.');
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mimeTypes = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'pdf' => 'application/pdf',
];
$mime = $mimeTypes[$ext] ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . basename($path) . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
readfile($path);
