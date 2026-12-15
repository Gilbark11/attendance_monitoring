<?php
/**
 * Admin Dashboard
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$stats = getAdminDashboardStats();
$currentUser = getCurrentUser();
$pageTitle = 'Dashboard';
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
                    <p class="text-muted mb-0">Welcome back, <?php echo htmlspecialchars($currentUser['first_name']); ?>! Here's an overview of the system.</p>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#refreshModal">
                        <i class="bi bi-arrow-clockwise me-1"></i>Refresh Data
                    </button>
                </div>
            </div>
            
            <!-- Summary Cards -->
            <div class="row g-4 mb-4">
                <div class="col-xl-3 col-md-6">
                    <div class="stat-card primary animate-fade-in">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Total Students</div>
                                <div class="stat-value"><?php echo number_format($stats['total_students']); ?></div>
                            </div>
                            <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6">
                    <div class="stat-card success animate-fade-in" style="animation-delay: 0.1s;">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Active Students</div>
                                <div class="stat-value"><?php echo number_format($stats['active_students']); ?></div>
                            </div>
                            <div class="stat-icon"><i class="bi bi-person-check-fill"></i></div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6">
                    <div class="stat-card info animate-fade-in" style="animation-delay: 0.2s;">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Present Today</div>
                                <div class="stat-value"><?php echo number_format($stats['present_today']); ?></div>
                            </div>
                            <div class="stat-icon"><i class="bi bi-calendar-check-fill"></i></div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-3 col-md-6">
                    <div class="stat-card warning animate-fade-in" style="animation-delay: 0.3s;">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Completed Today</div>
                                <div class="stat-value"><?php echo number_format($stats['completed_today']); ?></div>
                            </div>
                            <div class="stat-icon"><i class="bi bi-check-circle-fill"></i></div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Second Row Stats -->
            <div class="row g-4 mb-4">
                <div class="col-xl-4 col-md-6">
                    <div class="stat-card danger animate-fade-in" style="animation-delay: 0.4s;">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Total Rendered Hours</div>
                                <div class="stat-value"><?php echo number_format($stats['total_rendered_hours'], 2); ?> hrs</div>
                            </div>
                            <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-4 col-md-6">
                    <div class="stat-card primary animate-fade-in" style="animation-delay: 0.5s;">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Incomplete Students</div>
                                <div class="stat-value"><?php echo number_format($stats['incomplete_students']); ?></div>
                            </div>
                            <div class="stat-icon"><i class="bi bi-hourglass-split"></i></div>
                        </div>
                    </div>
                </div>
                
                <div class="col-xl-4 col-md-6">
                    <div class="stat-card success animate-fade-in" style="animation-delay: 0.6s;">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Completion Rate</div>
                                <div class="stat-value">
                                    <?php 
                                    $rate = $stats['total_students'] > 0 
                                        ? round((($stats['total_students'] - $stats['incomplete_students']) / $stats['total_students']) * 100, 1)
                                        : 0;
                                    echo $rate . '%';
                                    ?>
                                </div>
                            </div>
                            <div class="stat-icon"><i class="bi bi-graph-up"></i></div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Charts and Recent Activity -->
            <div class="row g-4">
                <!-- Recent Attendance -->
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent Attendance Records</h5>
                            <a href="<?php echo BASE_URL; ?>admin/attendance.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body p-0">
                            <?php
                            $db = getDB();
                            $stmt = $db->query("
                                SELECT a.*, u.student_id, u.first_name, u.last_name, u.middle_name
                                FROM attendance a
                                JOIN users u ON a.student_id = u.id
                                ORDER BY a.created_at DESC
                                LIMIT 10
                            ");
                            $recentAttendance = $stmt->fetchAll();
                            ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>Student</th>
                                            <th>Date</th>
                                            <th>Time In</th>
                                            <th>Time Out</th>
                                            <th>Hours</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($recentAttendance): ?>
                                            <?php foreach ($recentAttendance as $record): ?>
                                                <tr>
                                                    <td>
                                                        <div class="fw-medium"><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></div>
                                                        <small class="text-muted"><?php echo htmlspecialchars($record['student_id']); ?></small>
                                                    </td>
                                                    <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                                    <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '<span class="text-muted">—</span>'; ?></td>
                                                    <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '<span class="text-muted">—</span>'; ?></td>
                                                    <td><?php echo number_format($record['rendered_hours'], 2); ?> hrs</td>
                                                    <td>
                                                        <span class="badge badge-status-<?php echo $record['status']; ?>">
                                                            <?php echo ucfirst(str_replace('_', ' ', $record['status'])); ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" class="text-center py-4">
                                                    <div class="empty-state">
                                                        <i class="bi bi-calendar-x"></i>
                                                        <h5>No attendance records yet</h5>
                                                        <p class="text-muted">Attendance records will appear here once students start scanning QR codes.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Actions & Students Needing Attention -->
                <div class="col-xl-4">
                    <!-- Quick Actions -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-lightning-fill me-2"></i>Quick Actions</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <a href="<?php echo BASE_URL; ?>admin/students.php?action=add" class="btn btn-primary">
                                    <i class="bi bi-person-plus me-2"></i>Add New Student
                                </a>
                                <a href="<?php echo BASE_URL; ?>admin/qr_codes.php?action=generate" class="btn btn-outline-primary">
                                    <i class="bi bi-qr-code me-2"></i>Generate QR Codes
                                </a>
                                <a href="<?php echo BASE_URL; ?>admin/geofence.php" class="btn btn-outline-success">
                                    <i class="bi bi-geo-alt me-2"></i>Configure Geofence
                                </a>
                                <a href="<?php echo BASE_URL; ?>admin/reports.php" class="btn btn-outline-info">
                                    <i class="bi bi-file-earmark-text me-2"></i>Generate Reports
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Students Not Completed -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-exclamation-triangle me-2"></i>Students Below Required Hours</h5>
                            <span class="badge bg-danger"><?php echo $stats['incomplete_students']; ?></span>
                        </div>
                        <div class="card-body p-0">
                            <?php
                            $stmt = $db->query("
                                SELECT u.id, u.student_id, u.first_name, u.last_name, u.required_hours,
                                       COALESCE(SUM(a.rendered_hours), 0) as total_hours
                                FROM users u
                                LEFT JOIN attendance a ON a.student_id = u.id AND a.status IN ('present', 'incomplete')
                                WHERE u.role = 'student' AND u.status = 'active'
                                GROUP BY u.id
                                HAVING COALESCE(SUM(a.rendered_hours), 0) < u.required_hours
                                ORDER BY (u.required_hours - COALESCE(SUM(a.rendered_hours), 0)) DESC
                                LIMIT 5
                            ");
                            $incompleteStudents = $stmt->fetchAll();
                            ?>
                            <div class="list-group list-group-flush">
                                <?php if ($incompleteStudents): ?>
                                    <?php foreach ($incompleteStudents as $student): 
                                        $remaining = $student['required_hours'] - $student['total_hours'];
                                        $progress = $student['required_hours'] > 0 ? round(($student['total_hours'] / $student['required_hours']) * 100) : 0;
                                    ?>
                                        <a href="<?php echo BASE_URL; ?>admin/students.php?action=view&id=<?php echo $student['id']; ?>" class="list-group-item list-group-item-action">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <div>
                                                    <div class="fw-medium"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                                                    <small class="text-muted"><?php echo htmlspecialchars($student['student_id']); ?></small>
                                                </div>
                                                <span class="badge bg-danger"><?php echo number_format($remaining, 1); ?> hrs left</span>
                                            </div>
                                            <div class="progress" style="height: 6px;">
                                                <div class="progress-bar bg-warning" style="width: <?php echo $progress; ?>%"></div>
                                            </div>
                                            <small class="text-muted"><?php echo number_format($student['total_hours'], 1); ?> / <?php echo number_format($student['required_hours'], 1); ?> hrs (<?php echo $progress; ?>%)</small>
                                        </a>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="list-group-item text-center py-4">
                                        <div class="empty-state">
                                            <i class="bi bi-check-circle-fill text-success"></i>
                                            <h5>All students on track!</h5>
                                            <p class="text-muted">All active students have met their required hours.</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <!-- Refresh Modal -->
    <div class="modal fade" id="refreshModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-arrow-clockwise me-2"></i>Refresh Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <div class="spinner-border text-primary mb-3" role="status"></div>
                    <p>Refreshing dashboard data...</p>
                </div>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <script>
    // Auto-refresh stats every 30 seconds
    setInterval(function() {
        fetch('<?php echo BASE_URL; ?>modules/api/get_stats.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update stat cards
                    document.querySelectorAll('.stat-value').forEach((el, index) => {
                        const keys = ['total_students', 'active_students', 'present_today', 'completed_today', 'total_rendered_hours', 'incomplete_students'];
                        if (data.stats[keys[index]] !== undefined) {
                            if (keys[index] === 'total_rendered_hours') {
                                el.textContent = data.stats[keys[index]].toFixed(2) + ' hrs';
                            } else {
                                el.textContent = data.stats[keys[index]].toLocaleString();
                            }
                        }
                    });
                }
            })
            .catch(console.error);
    }, 30000);
    </script>
</body>
</html>
