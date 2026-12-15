<?php
/**
 * Attendance Management - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Attendance Records';

// Filters
$search = sanitize($_GET['search'] ?? '');
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$studentFilter = intval($_GET['student_id'] ?? 0);
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = DEFAULT_PAGE_SIZE;
$offset = ($page - 1) * $perPage;

// Build where clause
$whereConditions = ["1=1"];
$params = [];

if ($search) {
    $whereConditions[] = "(u.student_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
}

if ($dateFrom) {
    $whereConditions[] = "a.date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $whereConditions[] = "a.date <= ?";
    $params[] = $dateTo;
}

if ($statusFilter && in_array($statusFilter, ['present', 'absent', 'incomplete', 'late', 'early_leave'])) {
    $whereConditions[] = "a.status = ?";
    $params[] = $statusFilter;
}

if ($studentFilter > 0) {
    $whereConditions[] = "a.student_id = ?";
    $params[] = $studentFilter;
}

$whereClause = implode(' AND ', $whereConditions);

// Get total count
$stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM attendance a
    JOIN users u ON a.student_id = u.id
    WHERE $whereClause
");
$stmt->execute($params);
$totalRecords = $stmt->fetch()['total'];
$totalPages = ceil($totalRecords / $perPage);

// Get attendance records
$stmt = $db->prepare("
    SELECT a.*, u.student_id, u.first_name, u.last_name, u.middle_name
    FROM attendance a
    JOIN users u ON a.student_id = u.id
    WHERE $whereClause
    ORDER BY a.date DESC, a.time_in DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$records = $stmt->fetchAll();

// Get students for filter dropdown
$stmt = $db->query("SELECT id, student_id, first_name, last_name FROM users WHERE role = 'student' AND status = 'active' ORDER BY first_name");
$students = $stmt->fetchAll();

// Summary stats for filtered results
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total,
        COALESCE(SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END), 0) as present,
        COALESCE(SUM(CASE WHEN a.status = 'incomplete' THEN 1 ELSE 0 END), 0) as incomplete,
        COALESCE(SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END), 0) as absent,
        COALESCE(SUM(a.rendered_hours), 0) as total_hours
    FROM attendance a
    JOIN users u ON a.student_id = u.id
    WHERE $whereClause
");
$stmt->execute($params);
$summary = $stmt->fetch();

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
                    <h1 class="h3 fw-bold mb-0">Attendance Records</h1>
                    <p class="text-muted mb-0">View and manage all student attendance records</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="?action=export" class="btn btn-outline-success">
                        <i class="bi bi-download me-1"></i>Export CSV
                    </a>
                </div>
            </div>
            
            <!-- Summary Cards -->
            <div class="row g-3 mb-4">
                <div class="col-xl-2 col-md-4 col-6">
                    <div class="stat-card primary">
                        <div class="stat-label">Total Records</div>
                        <div class="stat-value"><?php echo number_format($summary['total']); ?></div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <div class="stat-card success">
                        <div class="stat-label">Present</div>
                        <div class="stat-value"><?php echo number_format($summary['present']); ?></div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <div class="stat-card warning">
                        <div class="stat-label">Incomplete</div>
                        <div class="stat-value"><?php echo number_format($summary['incomplete']); ?></div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <div class="stat-card danger">
                        <div class="stat-label">Absent</div>
                        <div class="stat-value"><?php echo number_format($summary['absent']); ?></div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <div class="stat-card info">
                        <div class="stat-label">Total Hours</div>
                        <div class="stat-value"><?php echo number_format($summary['total_hours'], 1); ?></div>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <div class="stat-card secondary">
                        <div class="stat-label">Avg Hours</div>
                        <div class="stat-value"><?php echo $summary['total'] > 0 ? number_format($summary['total_hours'] / $summary['total'], 1) : '0'; ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label visually-hidden">Search</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="search" placeholder="Search student..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label visually-hidden">Date From</label>
                            <input type="date" class="form-control" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label visually-hidden">Date To</label>
                            <input type="date" class="form-control" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                        <div class="col-md-2">
                            <select class="form-select" name="status">
                                <option value="">All Status</option>
                                <option value="present" <?php echo $statusFilter === 'present' ? 'selected' : ''; ?>>Present</option>
                                <option value="incomplete" <?php echo $statusFilter === 'incomplete' ? 'selected' : ''; ?>>Incomplete</option>
                                <option value="absent" <?php echo $statusFilter === 'absent' ? 'selected' : ''; ?>>Absent</option>
                                <option value="late" <?php echo $statusFilter === 'late' ? 'selected' : ''; ?>>Late</option>
                                <option value="early_leave" <?php echo $statusFilter === 'early_leave' ? 'selected' : ''; ?>>Early Leave</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select class="form-select" name="student_id">
                                <option value="">All Students</option>
                                <?php foreach ($students as $s): ?>
                                    <option value="<?php echo $s['id']; ?>" <?php echo $studentFilter === $s['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($s['student_id'] . ' - ' . $s['first_name'] . ' ' . $s['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel"></i></button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Attendance Table -->
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Student</th>
                                    <th>Time In</th>
                                    <th>Time Out</th>
                                    <th>Hours</th>
                                    <th>Status</th>
                                    <th>Location (In)</th>
                                    <th>Location (Out)</th>
                                    <th>Recorded</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($records): ?>
                                    <?php foreach ($records as $record): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                            <td>
                                                <div class="fw-medium"><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></div>
                                                <small class="text-muted"><?php echo htmlspecialchars($record['student_id']); ?></small>
                                            </td>
                                            <td>
                                                <?php if ($record['time_in']): ?>
                                                    <?php echo date('h:i A', strtotime($record['time_in'])); ?>
                                                    <?php 
                                                    $timeIn = new DateTime($record['time_in']);
                                                    $lateThreshold = new DateTime($record['date'] . ' ' . getSetting('time_in_end', '09:00:00'));
                                                    if ($timeIn > $lateThreshold): ?>
                                                        <span class="badge bg-warning ms-1">Late</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($record['time_out']): ?>
                                                    <?php echo date('h:i A', strtotime($record['time_out'])); ?>
                                                    <?php 
                                                    $timeOut = new DateTime($record['time_out']);
                                                    $earlyThreshold = new DateTime($record['date'] . ' ' . getSetting('time_out_start', '16:00:00'));
                                                    if ($timeOut < $earlyThreshold): ?>
                                                        <span class="badge bg-info ms-1">Early</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo number_format($record['rendered_hours'], 2); ?> hrs</td>
                                            <td>
                                                <span class="badge badge-status-<?php echo $record['status']; ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $record['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($record['time_in_latitude'] && $record['time_in_longitude']): ?>
                                                    <small>
                                                        <?php echo $record['time_in_latitude']; ?>, 
                                                        <?php echo $record['time_in_longitude']; ?>
                                                    </small>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($record['time_out_latitude'] && $record['time_out_longitude']): ?>
                                                    <small>
                                                        <?php echo $record['time_out_latitude']; ?>, 
                                                        <?php echo $record['time_out_longitude']; ?>
                                                    </small>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <small><?php echo date('M d, Y h:i A', strtotime($record['created_at'])); ?></small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-5">
                                            <div class="empty-state">
                                                <i class="bi bi-calendar-x"></i>
                                                <h5>No attendance records found</h5>
                                                <p class="text-muted">Try adjusting your filters or wait for students to scan QR codes.</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Attendance pagination" class="px-3 py-3">
                            <ul class="pagination pagination-sm justify-content-center mb-0">
                                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" aria-label="Previous">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                </li>
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" aria-label="Next">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
