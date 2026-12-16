<?php
/**
 * Student Hours - Time Management
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('student');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'My Hours';

$studentId = $_SESSION['user_id'];
$stats = getStudentStats($studentId);

// Get all attendance records
$stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? ORDER BY date DESC");
$stmt->execute([$studentId]);
$allAttendance = $stmt->fetchAll();

// Monthly breakdown
$stmt = $db->prepare("
    SELECT 
        DATE_FORMAT(date, '%Y-%m') as month,
        DATE_FORMAT(date, '%M %Y') as month_name,
        COUNT(*) as days,
        SUM(CASE WHEN time_in IS NOT NULL AND time_out IS NOT NULL THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN time_in IS NOT NULL AND time_out IS NULL THEN 1 ELSE 0 END) as incomplete,
        SUM(CASE WHEN time_in IS NULL AND time_out IS NULL THEN 1 ELSE 0 END) as absent,
        COALESCE(SUM(rendered_hours), 0) as hours
    FROM attendance 
    WHERE student_id = ?
    GROUP BY DATE_FORMAT(date, '%Y-%m')
    ORDER BY month DESC
");
$stmt->execute([$studentId]);
$monthlyStats = $stmt->fetchAll();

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
                    <h1 class="h3 fw-bold mb-0">My Hours</h1>
                    <p class="text-muted mb-0">Track your OJT hours progress</p>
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
                        <h5 class="mb-0">Overall OJT Progress</h5>
                        <span class="badge bg-<?php echo $stats['progress_percent'] >= 100 ? 'success' : 'primary'; ?> fs-6">
                            <?php echo $stats['progress_percent']; ?>% Complete
                        </span>
                    </div>
                    <div class="progress" style="height: 16px;">
                        <div class="progress-bar bg-<?php echo $stats['progress_percent'] >= 100 ? 'success' : 'primary'; ?>" 
                             style="width: <?php echo min(100, $stats['progress_percent']); ?>%"
                             role="progressbar">
                            <?php echo $stats['progress_percent']; ?>%
                        </div>
                    </div>
                    <div class="d-flex justify-content-between mt-2 text-muted small">
                        <span>0 hrs</span>
                        <span><?php echo number_format($stats['total_hours'], 1); ?> / <?php echo number_format($stats['required_hours'], 1); ?> hrs</span>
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
                    
                    <?php if ($stats['remaining_hours'] <= 0): ?>
                        <div class="alert alert-success mt-3 mb-0">
                            <i class="bi bi-check-circle-fill me-2"></i>
                            <strong>Congratulations!</strong> You have completed your required OJT hours!
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info mt-3 mb-0">
                            <i class="bi bi-info-circle me-2"></i>
                            You need <strong><?php echo number_format($stats['remaining_hours'], 1); ?> more hours</strong> to complete your OJT requirement.
                            At your current pace, that's approximately <strong><?php echo ceil($stats['remaining_hours'] / 8); ?> more days</strong> (8 hrs/day).
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="row g-4">
                <!-- Monthly Breakdown -->
                <div class="col-lg-5">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-calendar-month me-2"></i>Monthly Breakdown</h5>
                        </div>
                        <div class="card-body p-0">
                            <?php if ($monthlyStats): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Month</th>
                                                <th>Days</th>
                                                <th>Hours</th>
                                                <th>Completed</th>
                                                <th>Incomplete</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($monthlyStats as $month): ?>
                                                <tr>
                                                    <td><?php echo $month['month_name']; ?></td>
                                                    <td><?php echo $month['days']; ?></td>
                                                    <td><?php echo number_format($month['hours'], 1); ?> hrs</td>
                                                    <td><span class="badge bg-success"><?php echo $month['completed']; ?></span></td>
                                                    <td><span class="badge bg-warning"><?php echo $month['incomplete']; ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="empty-state">
                                        <i class="bi bi-calendar-month"></i>
                                        <h6>No attendance data</h6>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Sessions Summary -->
                <div class="col-lg-7">
                    <div class="card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-list-check me-2"></i>Completed Sessions</h5>
                            <span class="badge bg-primary"><?php echo $stats['completed_sessions']; ?> sessions</span>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <div class="text-center p-3 bg-light rounded">
                                        <div class="fw-bold fs-3 text-primary"><?php echo $stats['completed_sessions']; ?></div>
                                        <div class="text-muted small">Completed</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-center p-3 bg-light rounded">
                                        <div class="fw-bold fs-3 text-warning"><?php echo $stats['incomplete_sessions']; ?></div>
                                        <div class="text-muted small">Incomplete</div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-center p-3 bg-light rounded">
                                        <div class="fw-bold fs-3 text-info"><?php echo number_format($stats['total_hours'] / max(1, $stats['completed_sessions']), 1); ?></div>
                                        <div class="text-muted small">Avg Hours/Session</div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Recent Sessions -->
                            <h6 class="mb-3">Recent Sessions</h6>
                            <?php if ($allAttendance): ?>
                                <div class="list-group list-group-flush">
                                    <?php foreach (array_slice($allAttendance, 0, 10) as $record): ?>
                                        <div class="list-group-item px-0">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <div class="fw-medium"><?php echo date('M d, Y', strtotime($record['date'])); ?></div>
                                                    <small class="text-muted">
                                                        <?php echo $record['time_in'] ? 'In: ' . date('h:i A', strtotime($record['time_in'])) : 'No time in'; ?>
                                                        <?php echo $record['time_out'] ? ' | Out: ' . date('h:i A', strtotime($record['time_out'])) : ''; ?>
                                                    </small>
                                                </div>
                                                <div class="text-end">
                                                    <div class="fw-medium"><?php echo number_format($record['rendered_hours'], 2); ?> hrs</div>
                                                    <span class="badge badge-status-<?php echo $record['status']; ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $record['status'])); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="text-center mt-3">
                                    <a href="<?php echo BASE_URL; ?>modules/student/calendar.php" class="btn btn-outline-primary btn-sm">View Full Calendar</a>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <div class="empty-state">
                                        <i class="bi bi-list-check"></i>
                                        <h6>No sessions recorded</h6>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- All Attendance Records -->
            <div class="card mt-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-table me-2"></i>All Attendance Records</h5>
                </div>
                <div class="card-body p-0">
                    <?php if ($allAttendance): ?>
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
                                    <?php foreach ($allAttendance as $record): ?>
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
                        <div class="text-center py-5">
                            <div class="empty-state">
                                <i class="bi bi-table"></i>
                                <h6>No records found</h6>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
