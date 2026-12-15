<?php
/**
 * API: Record Attendance (QR Scan)
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireLogin();

header('Content-Type: application/json');

if (!hasRole('student')) {
    echo json_encode(['success' => false, 'message' => 'Only students can record attendance']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$qrCode = $input['qr_code'] ?? '';
$type = $input['type'] ?? ''; // 'time_in' or 'time_out'
$latitude = $input['latitude'] ?? null;
$longitude = $input['longitude'] ?? null;
$accuracy = $input['accuracy'] ?? null;

if (empty($qrCode) || empty($type)) {
    echo json_encode(['success' => false, 'message' => 'QR code and type are required']);
    exit;
}

if (!in_array($type, ['time_in', 'time_out'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid attendance type']);
    exit;
}

if ($latitude === null || $longitude === null) {
    echo json_encode(['success' => false, 'message' => 'Location is required for attendance']);
    exit;
}

$db = getDB();
$studentId = $_SESSION['user_id'];
$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');

try {
    $db->beginTransaction();
    
    // Validate QR code
    $qrValidation = validateQRCode($qrCode, $type);
    if (!$qrValidation['valid']) {
        throw new Exception($qrValidation['message']);
    }
    $qr = $qrValidation['qr'];
    
    // Check geofence
    $locationCheck = isWithinGeofence($latitude, $longitude);
    if (!$locationCheck['allowed']) {
        throw new Exception($locationCheck['message']);
    }
    
    // Get or create attendance record for today
    $stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? AND date = ?");
    $stmt->execute([$studentId, $today]);
    $attendance = $stmt->fetch();
    
    if ($type === 'time_in') {
        // Check if already timed in
        if ($attendance && $attendance['time_in']) {
            throw new Exception('You have already timed in today');
        }
        
        // Check time window
        $timeInStart = getSetting('time_in_start', '07:00:00');
        $timeInEnd = getSetting('time_in_end', '09:00:00');
        $currentTime = date('H:i:s');
        
        if ($currentTime < $timeInStart) {
            throw new Exception("Time in not allowed before $timeInStart");
        }
        
        $isLate = $currentTime > $timeInEnd;
        
        if ($attendance) {
            // Update existing record
            $stmt = $db->prepare("
                UPDATE attendance 
                SET time_in = ?, time_in_qr_id = ?, time_in_latitude = ?, time_in_longitude = ?, 
                    status = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $status = $isLate ? 'late' : 'incomplete';
            $stmt->execute([$now, $qr['id'], $latitude, $longitude, $status, $attendance['id']]);
        } else {
            // Create new record
            $stmt = $db->prepare("
                INSERT INTO attendance (student_id, date, time_in, time_in_qr_id, time_in_latitude, time_in_longitude, status)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $status = $isLate ? 'late' : 'incomplete';
            $stmt->execute([$studentId, $today, $now, $qr['id'], $latitude, $longitude, $status]);
        }
        
        logActivity('time_in', "Timed in at $now (Late: " . ($isLate ? 'Yes' : 'No') . ")", $studentId);
        
        $db->commit();
        echo json_encode([
            'success' => true, 
            'message' => 'Time in recorded successfully' . ($isLate ? ' (Late)' : ''),
            'time' => $now,
            'type' => 'time_in',
            'late' => $isLate
        ]);
        
    } else { // time_out
        // Check if timed in but not timed out
        if (!$attendance || !$attendance['time_in']) {
            throw new Exception('You must time in first before timing out');
        }
        
        if ($attendance['time_out']) {
            throw new Exception('You have already timed out today');
        }
        
        // Check time window
        $timeOutStart = getSetting('time_out_start', '16:00:00');
        $timeOutEnd = getSetting('time_out_end', '18:00:00');
        $currentTime = date('H:i:s');
        
        if ($currentTime < $timeOutStart) {
            throw new Exception("Time out not allowed before $timeOutStart");
        }
        
        $isEarly = $currentTime < $timeOutStart;
        
        // Calculate rendered hours
        $renderedHours = calculateRenderedHours($attendance['time_in'], $now);
        
        // Determine status
        $status = 'present';
        if ($attendance['status'] === 'late') {
            $status = 'late';
        } elseif ($isEarly) {
            $status = 'early_leave';
        }
        
        $stmt = $db->prepare("
            UPDATE attendance 
            SET time_out = ?, time_out_qr_id = ?, time_out_latitude = ?, time_out_longitude = ?, 
                rendered_hours = ?, status = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$now, $qr['id'], $latitude, $longitude, $renderedHours, $status, $attendance['id']]);
        
        logActivity('time_out', "Timed out at $now (Hours: $renderedHours, Early: " . ($isEarly ? 'Yes' : 'No') . ")", $studentId);
        
        $db->commit();
        echo json_encode([
            'success' => true, 
            'message' => 'Time out recorded successfully' . ($isEarly ? ' (Early Leave)' : ''),
            'time' => $now,
            'type' => 'time_out',
            'rendered_hours' => $renderedHours,
            'early' => $isEarly
        ]);
    }
    
} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}