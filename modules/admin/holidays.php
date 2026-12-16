<?php
/**
 * Holidays & OJT Schedule - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Holidays & Schedule';
$success = '';
$error = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $formAction = $_POST['form_action'] ?? '';

        if ($formAction === 'save_schedule') {
            $days = array_map('intval', (array)($_POST['weekdays'] ?? []));
            $days = array_values(array_unique(array_filter($days, fn($d) => $d >= 1 && $d <= 7)));
            sort($days);
            $autoAbsent = isset($_POST['auto_absent_enabled']) ? '1' : '0';

            if (!$days) {
                $error = 'Select at least one scheduled OJT day.';
            } else {
                setSetting('ojt_weekdays', implode(',', $days), 'Scheduled OJT weekdays ISO format (1=Mon..7=Sun), comma-separated');
                setSetting('auto_absent_enabled', $autoAbsent, 'Enable nightly auto-absent marking (0/1)');
                logActivity('schedule_updated', 'OJT schedule updated: weekdays=' . implode(',', $days) . ', auto_absent=' . $autoAbsent);
                $success = 'Schedule saved. Auto-absent marking and student calendars now use these days.';
            }
        } elseif ($formAction === 'add_holiday') {
            $holidayDate = trim($_POST['holiday_date'] ?? '');
            $name = trim(sanitize($_POST['name'] ?? ''));

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $holidayDate) || date('Y-m-d', strtotime($holidayDate)) !== $holidayDate) {
                $error = 'Please enter a valid holiday date.';
            } elseif (strlen($name) < 2) {
                $error = 'Please enter the holiday name.';
            } else {
                try {
                    $stmt = $db->prepare("INSERT INTO holidays (holiday_date, name, created_by) VALUES (?, ?, ?)");
                    $stmt->execute([$holidayDate, $name, $_SESSION['user_id']]);
                    logActivity('holiday_added', "Holiday added: $name on $holidayDate");
                    $success = 'Holiday added: ' . htmlspecialchars($name) . ' (' . htmlspecialchars($holidayDate) . '). No absent records will be created for that date.';
                } catch (PDOException $e) {
                    $error = 'A holiday already exists on that date.';
                }
            }
        } elseif ($formAction === 'delete_holiday') {
            $holidayId = intval($_POST['holiday_id'] ?? 0);
            if ($holidayId > 0) {
                $stmt = $db->prepare("SELECT holiday_date, name FROM holidays WHERE id = ?");
                $stmt->execute([$holidayId]);
                $row = $stmt->fetch();
                if ($row) {
                    $stmt = $db->prepare("DELETE FROM holidays WHERE id = ?");
                    $stmt->execute([$holidayId]);
                    logActivity('holiday_deleted', "Holiday deleted: {$row['name']} on {$row['holiday_date']}");
                    $success = 'Holiday deleted.';
                }
            }
        }
    }
}

$scheduledDays = getScheduledWeekdays();
$autoAbsentEnabled = getSetting('auto_absent_enabled', '1') === '1';
$dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

$stmt = $db->query("SELECT h.*, u.first_name, u.last_name FROM holidays h LEFT JOIN users u ON u.id = h.created_by ORDER BY h.holiday_date DESC");
$holidays = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>css/style.css" rel="stylesheet">
</head>
<body>
    <?php include __DIR__ . '/../../includes/navbar.php'; ?>

    <main class="main-content" style="min-height: calc(100vh - 76px);">
        <div class="container-fluid py-4">
            <div class="mb-4">
                <h1 class="h3 fw-bold mb-1"><i class="bi bi-calendar-event me-2"></i>Holidays &amp; Schedule</h1>
                <p class="text-muted mb-0">Scheduled OJT days and holidays. The nightly auto-absent job and student calendars use these settings.</p>
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-calendar-week me-2"></i>OJT Schedule</h5></div>
                        <div class="card-body">
                            <form method="POST" action="">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo generateCSRFToken(); ?>">
                                <input type="hidden" name="form_action" value="save_schedule">
                                <p class="form-label">Scheduled OJT days</p>
                                <div class="d-flex flex-wrap gap-3 mb-4">
                                    <?php foreach ($dayNames as $num => $label): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="weekdays[]" value="<?php echo $num; ?>" id="day_<?php echo $num; ?>" <?php echo in_array($num, $scheduledDays, true) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="day_<?php echo $num; ?>"><?php echo $label; ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="form-check form-switch mb-4">
                                    <input class="form-check-input" type="checkbox" name="auto_absent_enabled" id="auto_absent_enabled" value="1" <?php echo $autoAbsentEnabled ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="auto_absent_enabled">Enable nightly auto-absent marking</label>
                                    <div class="form-text">Runs via <code>mark_absent.php</code> (CLI/cron). Absent students also get an in-app notification.</div>
                                </div>
                                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-2"></i>Save Schedule</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-header"><h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Add Holiday / Suspension</h5></div>
                        <div class="card-body">
                            <form method="POST" action="">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo generateCSRFToken(); ?>">
                                <input type="hidden" name="form_action" value="add_holiday">
                                <div class="row g-3">
                                    <div class="col-md-5">
                                        <label for="holiday_date" class="form-label">Date</label>
                                        <input type="date" class="form-control" id="holiday_date" name="holiday_date" required value="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                    <div class="col-md-7">
                                        <label for="holiday_name" class="form-label">Name</label>
                                        <input type="text" class="form-control" id="holiday_name" name="name" required maxlength="150" placeholder="e.g. Christmas Day, Class Suspension">
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary mt-3"><i class="bi bi-plus-lg me-2"></i>Add Holiday</button>
                            </form>
                            <hr>
                            <p class="text-muted small mb-0">Holidays are excluded from auto-absent marking and marked on student calendars.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>Holidays</h5></div>
                <div class="card-body p-0">
                    <?php if ($holidays): ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr><th>Date</th><th>Holiday</th><th>Day</th><th>Added By</th><th class="text-end">Action</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($holidays as $holiday): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($holiday['holiday_date'])); ?></td>
                                            <td class="fw-medium"><?php echo htmlspecialchars($holiday['name']); ?></td>
                                            <td><?php echo date('l', strtotime($holiday['holiday_date'])); ?></td>
                                            <td><?php echo htmlspecialchars(trim(($holiday['first_name'] ?? '') . ' ' . ($holiday['last_name'] ?? '')) ?: '—'); ?></td>
                                            <td class="text-end">
                                                <form method="POST" action="" class="d-inline" onsubmit="return confirm('Delete this holiday?');">
                                                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="form_action" value="delete_holiday">
                                                    <input type="hidden" name="holiday_id" value="<?php echo (int)$holiday['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="bi bi-calendar-event"></i>
                            <h5>No holidays yet</h5>
                            <p class="text-muted mb-0">Add holidays or class suspensions above so students are not marked absent on those dates.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
