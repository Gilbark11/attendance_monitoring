<?php
/**
 * API: Check Geofence
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireLogin();

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$latitude = $input['latitude'] ?? null;
$longitude = $input['longitude'] ?? null;

if ($latitude === null || $longitude === null) {
    echo json_encode(['success' => false, 'message' => 'Coordinates required']);
    exit;
}

$result = isWithinGeofence($latitude, $longitude);

echo json_encode([
    'success' => true,
    'allowed' => $result['allowed'],
    'distance' => $result['distance'],
    'radius' => $result['radius'],
    'message' => $result['message']
]);