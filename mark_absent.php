<?php
/**
 * Cron: Auto-Mark Absent
 * OJT Attendance Monitoring System
 *
 * Creates an `absent` attendance row for every active student who has no
 * record for the target date. Skips non-scheduled days (weekday settings),
 * holidays, students who already have a record, and approved-leave days
 * (recorded as excused). Also posts an in-app notification to each student
 * newly marked absent.
 *
 * Usage: php mark_absent.php [YYYY-MM-DD]
 * Without an argument the target date is yesterday (run nightly).
 * Example cron: 30 23 * * 1-6 /usr/bin/php /path/to/mark_absent.php
 */

if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden: CLI only.'); }
require_once __DIR__ . '/config/app.php';

$targetDate = $argv[1] ?? date('Y-m-d', strtotime('-1 day'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate) || date('Y-m-d', strtotime($targetDate)) !== $targetDate) {
    echo "Error: invalid date '$targetDate' (expected YYYY-MM-DD)" . PHP_EOL;
    exit(1);
}

try {
    if (getSetting('auto_absent_enabled', '1') !== '1') {
        echo "Auto-absent marking is disabled (auto_absent_enabled=0). Skipping $targetDate." . PHP_EOL;
        exit(0);
    }

    if (!isScheduledDay($targetDate)) {
        echo "Skipped: $targetDate (" . date('l', strtotime($targetDate)) . ") is not a scheduled OJT day." . PHP_EOL;
        exit(0);
    }

    $db = getDB();

    $stmt = $db->prepare("SELECT name FROM holidays WHERE holiday_date = ?");
    $stmt->execute([$targetDate]);
    $holiday = $stmt->fetch();
    if ($holiday) {
        echo "Skipped: $targetDate is a holiday ({$holiday['name']})." . PHP_EOL;
        exit(0);
    }

    $students = $db->query("SELECT id, first_name, last_name FROM users WHERE role = 'student' AND status = 'active' ORDER BY id")->fetchAll();

    $existing = 0;
    $excusedCreated = 0;
    $absentCreated = 0;
    $prettyDate = date('M d, Y', strtotime($targetDate));

    $checkStmt = $db->prepare("SELECT id FROM attendance WHERE student_id = ? AND date = ?");
    $leaveStmt = $db->prepare("SELECT id FROM leave_requests WHERE student_id = ? AND status = 'approved' AND date_from <= ? AND date_to >= ?");
    $insertAbsent = $db->prepare("INSERT IGNORE INTO attendance (student_id, date, status, rendered_hours, notes) VALUES (?, ?, 'absent', 0, 'Auto-marked absent (no scan)')");
    $insertExcused = $db->prepare("INSERT IGNORE INTO attendance (student_id, date, status, rendered_hours, notes) VALUES (?, ?, 'excused', 0, 'Approved leave')");

    foreach ($students as $student) {
        $studentId = (int)$student['id'];

        $checkStmt->execute([$studentId, $targetDate]);
        if ($checkStmt->fetch()) {
            $existing++;
            continue;
        }

        $leaveStmt->execute([$studentId, $targetDate, $targetDate]);
        if ($leaveStmt->fetch()) {
            $insertExcused->execute([$studentId, $targetDate]);
            if ($insertExcused->rowCount() === 1) {
                $excusedCreated++;
            } else {
                $existing++;
            }
            continue;
        }

        $insertAbsent->execute([$studentId, $targetDate]);
        if ($insertAbsent->rowCount() === 1) {
            $absentCreated++;
            createNotification(
                $studentId,
                'absent_marked',
                'Marked absent',
                "You have no attendance record for $prettyDate. If you were present, your QR scan may not have gone through — please check with the admin if needed.",
                'modules/student/attendance.php'
            );
        } else {
            $existing++;
        }
    }

    logActivity('auto_absent_marked', "Auto-absent run for $targetDate: absent=$absentCreated, excused=$excusedCreated, existing=$existing", null);

    echo "Auto-absent run completed at " . date('Y-m-d H:i:s') . PHP_EOL;
    echo "Target date: $targetDate (" . date('l', strtotime($targetDate)) . ")" . PHP_EOL;
    echo "Absent created: $absentCreated" . PHP_EOL;
    echo "Excused created (approved leave): $excusedCreated" . PHP_EOL;
    echo "Already had a record: $existing" . PHP_EOL;

} catch (Exception $e) {
    error_log("Auto-absent cron error: " . $e->getMessage());
    echo "Error: " . $e->getMessage() . PHP_EOL;
    exit(1);
}
