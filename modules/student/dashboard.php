<?php
/**
 * Student Dashboard
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('student');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Dashboard';

$studentId = $_SESSION['user_id'];
$stats = getStudentStats($studentId);
$today = date('Y-m-d');

// Today's attendance
$stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? AND date = ?");
$stmt->execute([$studentId, $today]);
$todayAttendance = $stmt->fetch();

// Recent attendance (last 5)
$stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? ORDER BY date DESC LIMIT 5");
$stmt->execute([$studentId]);
$recentAttendance = $stmt->fetchAll();

// Active QR codes for display
$stmt = $db->prepare("SELECT * FROM qr_codes WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY type");
$stmt->execute();
$activeQRCodes = $stmt->fetchAll();

$csrfToken = generateCSRFToken();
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
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">Dashboard</h1>
                    <p class="text-muted mb-0">Welcome back, <?php echo htmlspecialchars($currentUser['first_name']); ?>!</p>
                </div>
                <div class="text-end">
                    <small class="text-muted d-block"><?php echo date('l, F d, Y'); ?></small>
                    <small class="text-muted" id="currentTime"><?php echo date('h:i:s A'); ?></small>
                </div>
            </div>
            
            <!-- Progress Overview -->
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="stat-card primary">
                        <div class="stat-label">Required Hours</div>
                        <div class="stat-value"><?php echo number_format($stats['required_hours'], 1); ?> hrs</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card info">
                        <div class="stat-label">Completed Hours</div>
                        <div class="stat-value"><?php echo number_format($stats['total_hours'], 1); ?> hrs</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card <?php echo $stats['remaining_hours'] <= 0 ? 'success' : 'warning'; ?>">
                        <div class="stat-label">Remaining Hours</div>
                        <div class="stat-value"><?php echo number_format($stats['remaining_hours'], 1); ?> hrs</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card success">
                        <div class="stat-label">Progress</div>
                        <div class="stat-value"><?php echo $stats['progress_percent']; ?>%</div>
                    </div>
                </div>
            </div>
            
            <!-- Progress Bar -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">Overall Progress</h5>
                        <span class="badge bg-primary"><?php echo $stats['progress_percent']; ?>% Complete</span>
                    </div>
                    <div class="progress" style="height: 12px;">
                        <div class="progress-bar bg-<?php echo $stats['progress_percent'] >= 100 ? 'success' : 'primary'; ?>" 
                             style="width: <?php echo min(100, $stats['progress_percent']); ?>%"></div>
                    </div>
                    <div class="d-flex justify-content-between mt-2 text-muted small">
                        <span>0 hrs</span>
                        <span><?php echo number_format($stats['required_hours'], 1); ?> hrs</span>
                    </div>
                    <?php if (!empty($stats['in_progress_hours']) && $stats['in_progress_hours'] > 0): ?>
                        <div class="mt-2 text-info small">
                            <i class="bi bi-hourglass-split me-1"></i>
                            In progress today: <strong><?php echo number_format($stats['in_progress_hours'], 1); ?> hrs</strong>
                            since <?php echo date('h:i A', strtotime($stats['in_progress_since'])); ?>
                            <span class="text-muted">(added to progress after time-out)</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="row g-4">
                <!-- Today's Status & Quick Actions -->
                <div class="col-lg-5">
                    <!-- Today's Attendance -->
                    <div class="card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-calendar-day me-2"></i>Today's Attendance</h5>
                            <span class="badge bg-<?php echo $todayAttendance ? ($todayAttendance['time_out'] ? 'success' : 'primary') : 'secondary'; ?>">
                                <?php echo $todayAttendance ? ($todayAttendance['time_out'] ? 'Completed' : 'In Progress') : 'Not Started'; ?>
                            </span>
                        </div>
                        <div class="card-body">
                            <?php if ($todayAttendance): ?>
                                <div class="row g-3 text-center">
                                    <div class="col-6">
                                        <div class="p-3 bg-light rounded">
                                            <div class="text-muted small">TIME IN</div>
                                            <div class="fw-bold fs-4"><?php echo $todayAttendance['time_in'] ? date('h:i A', strtotime($todayAttendance['time_in'])) : '<span class="text-muted">—</span>'; ?></div>
                                            <?php if ($todayAttendance['time_in'] && $todayAttendance['status'] === 'late'): ?>
                                                <span class="badge bg-warning mt-1">Late</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="p-3 bg-light rounded">
                                            <div class="text-muted small">TIME OUT</div>
                                            <div class="fw-bold fs-4"><?php echo $todayAttendance['time_out'] ? date('h:i A', strtotime($todayAttendance['time_out'])) : '<span class="text-muted">—</span>'; ?></div>
                                            <?php if ($todayAttendance['time_out'] && $todayAttendance['status'] === 'early_leave'): ?>
                                                <span class="badge bg-info mt-1">Early</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php if ($todayAttendance['time_in'] && !$todayAttendance['time_out']): ?>
                                    <div class="alert alert-info mt-3">
                                        <i class="bi bi-info-circle me-2"></i>
                                        You have timed in. Don't forget to time out before leaving!
                                    </div>
                                <?php elseif ($todayAttendance['time_out']): ?>
                                    <div class="alert alert-success mt-3">
                                        <i class="bi bi-check-circle me-2"></i>
                                        Attendance completed! Rendered: <?php echo number_format($todayAttendance['rendered_hours'], 2); ?> hours
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-calendar-x text-muted" style="font-size: 3rem;"></i>
                                    <h5 class="mt-3">No attendance today</h5>
                                    <p class="text-muted">Scan a QR code to start your attendance</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>Quick Actions</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <a href="<?php echo BASE_URL; ?>modules/student/attendance.php" class="btn btn-primary">
                                    <i class="bi bi-qr-code-scan me-2"></i>Scan QR Code (Time In/Out)
                                </a>
                                <a href="<?php echo BASE_URL; ?>modules/student/calendar.php" class="btn btn-outline-primary">
                                    <i class="bi bi-calendar-month me-2"></i>View Calendar
                                </a>
                                <a href="<?php echo BASE_URL; ?>modules/student/hours.php" class="btn btn-outline-success">
                                    <i class="bi bi-clock-history me-2"></i>My Hours Detail
                                </a>
                                <a href="<?php echo BASE_URL; ?>modules/student/leave.php" class="btn btn-outline-info">
                                    <i class="bi bi-calendar-x me-2"></i>File Leave Request
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Active QR Codes & Recent Attendance -->
                <div class="col-lg-7">
                    <!-- Active QR Codes -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-qr-code me-2"></i>Active QR Codes</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($activeQRCodes): ?>
                                <div class="row g-3">
                                    <?php foreach ($activeQRCodes as $qr): ?>
                                        <div class="col-md-6">
                                            <div class="card border-<?php echo $qr['type'] === 'time_in' ? 'primary' : 'success'; ?>">
                                                <div class="card-body text-center py-3">
                                                    <div class="d-inline-block mb-2" id="qr-dash-<?php echo $qr['id']; ?>"></div>
                                                    <div class="badge bg-<?php echo $qr['type'] === 'time_in' ? 'primary' : 'success'; ?> mb-2">
                                                        <?php echo ucfirst(str_replace('_', ' ', $qr['type'])); ?>
                                                    </div>
                                                    <div class="small text-muted">
                                                        Expires: <?php echo $qr['expires_at'] ? date('M d, Y H:i', strtotime($qr['expires_at'])) : 'Never'; ?>
                                                    </div>
                                                    <button class="btn btn-sm btn-outline-<?php echo $qr['type'] === 'time_in' ? 'primary' : 'success'; ?> mt-2 copy-qr" data-code="<?php echo $qr['code']; ?>">
                                                        <i class="bi bi-clipboard me-1"></i>Copy Code
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="bi bi-qr-code" style="font-size: 2rem;"></i>
                                    <p class="mt-2">No active QR codes available</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Recent Attendance -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent Attendance</h5>
                            <a href="<?php echo BASE_URL; ?>modules/student/calendar.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body p-0">
                            <?php if ($recentAttendance): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Time In</th>
                                                <th>Time Out</th>
                                                <th>Hours</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recentAttendance as $record): ?>
                                                <tr>
                                                    <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                                    <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '<span class="text-muted">—</span>'; ?></td>
                                                    <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '<span class="text-muted">—</span>'; ?></td>
                                                    <td><?php echo number_format($record['rendered_hours'], 2); ?> hrs</td>
                                                    <td><span class="badge badge-status-<?php echo $record['status']; ?>"><?php echo ucfirst(str_replace('_', ' ', $record['status'])); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <div class="empty-state">
                                        <i class="bi bi-clock-history"></i>
                                        <h6>No attendance records yet</h6>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <script>
    // Update clock
    function updateClock() {
        const now = new Date();
        document.getElementById('currentTime').textContent = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
    }
    setInterval(updateClock, 1000);
    
    // Generate QR codes
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('[id^="qr-dash-"]').forEach(el => {
            const qrId = el.id.replace('qr-dash-', '');
            const btn = el.closest('.card').querySelector('.copy-qr');
            if (btn) {
                new QRCode(el, {
                    text: btn.dataset.code,
                    width: 80,
                    height: 80,
                    colorDark: '#2563eb',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.L
                });
            }
        });
        
        // Copy QR code
        document.querySelectorAll('.copy-qr').forEach(btn => {
            btn.addEventListener('click', function() {
                navigator.clipboard.writeText(this.dataset.code).then(() => {
                    APP.toast('QR code copied!', 'success');
                });
            });
        });
    });
    </script>
</body>
</html>
