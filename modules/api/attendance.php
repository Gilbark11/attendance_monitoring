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

if (empty($qrCode) || empty($type)) {
    echo json_encode(['success' => false, 'message' => 'QR code and type are required']);
    exit;
}

if (!in_array($type, ['time_in', 'time_out'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid attendance type']);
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
    
    // Get or create attendance record for today
    $stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? AND date = ?");
    $stmt->execute([$studentId, $today]);
    $attendance = $stmt->fetch();
    
    if ($type === 'time_in') {
        // Check if already timed in
        if ($attendance && $attendance['time_in']) {
            throw new Exception('You have already timed in today');
        }
        
        // Check time window for status tracking (not blocking)
        $timeInStart = getSetting('time_in_start', '07:00:00');
        $timeInEnd = getSetting('time_in_end', '09:00:00');
        $currentTime = date('H:i:s');
        
        $isLate = $currentTime > $timeInEnd;
        
        if ($attendance) {
            // Update existing record
            $stmt = $db->prepare("
                UPDATE attendance 
                SET time_in = ?, time_in_qr_id = ?, status = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $status = $isLate ? 'late' : 'incomplete';
            $stmt->execute([$now, $qr['id'], $status, $attendance['id']]);
        } else {
            // Create new record
            $stmt = $db->prepare("
                INSERT INTO attendance (student_id, date, time_in, time_in_qr_id, status)
                VALUES (?, ?, ?, ?, ?)
            ");
            $status = $isLate ? 'late' : 'incomplete';
            $stmt->execute([$studentId, $today, $now, $qr['id'], $status]);
        }
        
        logActivity('time_in', "Timed in at $now (Late: " . ($isLate ? 'Yes' : 'No') . ")", $studentId);
        
        // Send email notification (async - don't fail if email fails)
        notifyStudentAttendance($studentId, 'time_in', $now, $status);
        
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
        
        // Check time window for status tracking (not blocking)
        $timeOutStart = getSetting('time_out_start', '16:00:00');
        $timeOutEnd = getSetting('time_out_end', '18:00:00');
        $currentTime = date('H:i:s');
        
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
            SET time_out = ?, time_out_qr_id = ?, rendered_hours = ?, status = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$now, $qr['id'], $renderedHours, $status, $attendance['id']]);
        
        logActivity('time_out', "Timed out at $now (Hours: $renderedHours, Early: " . ($isEarly ? 'Yes' : 'No') . ")", $studentId);
        
        // Send email notification
        notifyStudentAttendance($studentId, 'time_out', $now, $status);
        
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