<?php
/**
 * Activity Logs - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Activity Logs';

// Filters
$search = sanitize($_GET['search'] ?? '');
$userFilter = intval($_GET['user_id'] ?? 0); // 0 = all, -1 = system (no user)
$actionFilter = sanitize($_GET['action'] ?? '');
$dateFrom = sanitize($_GET['date_from'] ?? '');
$dateTo = sanitize($_GET['date_to'] ?? '');
$export = isset($_GET['export']);
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = DEFAULT_PAGE_SIZE;
$offset = ($page - 1) * $perPage;

$whereConditions = [];
$params = [];

if ($search !== '') {
    $whereConditions[] = "(l.description LIKE ? OR l.action LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($userFilter === -1) {
    $whereConditions[] = "l.user_id IS NULL";
} elseif ($userFilter > 0) {
    $whereConditions[] = "l.user_id = ?";
    $params[] = $userFilter;
}
if ($actionFilter !== '') {
    $whereConditions[] = "l.action = ?";
    $params[] = $actionFilter;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $whereConditions[] = "l.created_at >= ?";
    $params[] = "$dateFrom 00:00:00";
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $whereConditions[] = "l.created_at <= ?";
    $params[] = "$dateTo 23:59:59";
}

$whereClause = $whereConditions ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Users + distinct actions for filter dropdowns
$users = $db->query("SELECT id, student_id, first_name, last_name, role FROM users ORDER BY role DESC, first_name")->fetchAll();
$actions = $db->query("SELECT DISTINCT action FROM activity_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

// Overall stats (unfiltered)
$statsStmt = $db->query("
    SELECT
        COUNT(*) as total_logs,
        SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today_logs,
        COUNT(DISTINCT user_id) as active_users,
        COUNT(DISTINCT action) as distinct_actions,
        SUM(CASE WHEN action IN ('failed_login', 'unauthorized_access') THEN 1 ELSE 0 END) as security_events
    FROM activity_logs
");
$logStats = $statsStmt->fetch();

// CSV export (all filtered rows)
if ($export) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="activity_logs_' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date/Time', 'User', 'Student/Admin ID', 'Role', 'Action', 'Description', 'IP Address']);
    $stmt = $db->prepare("
        SELECT l.created_at, l.action, l.description, l.ip_address,
               u.first_name, u.last_name, u.student_id, u.role
        FROM activity_logs l
        LEFT JOIN users u ON l.user_id = u.id
        $whereClause
        ORDER BY l.created_at DESC
    ");
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $row) {
        fputcsv($output, [
            $row['created_at'],
            $row['first_name'] ? trim($row['first_name'] . ' ' . $row['last_name']) : 'System',
            $row['student_id'] ?? '',
            $row['role'] ?? '',
            $row['action'],
            $row['description'] ?? '',
            $row['ip_address'] ?? ''
        ]);
    }
    fclose($output);
    exit;
}

// Total count (filtered) + paginated logs
$stmt = $db->prepare("SELECT COUNT(*) as total FROM activity_logs l $whereClause");
$stmt->execute($params);
$totalLogs = (int)$stmt->fetch()['total'];
$totalPages = max(1, (int)ceil($totalLogs / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $db->prepare("
    SELECT l.*, u.first_name, u.last_name, u.student_id, u.role
    FROM activity_logs l
    LEFT JOIN users u ON l.user_id = u.id
    $whereClause
    ORDER BY l.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actionBadge = function ($action) {
    $map = [
        'login' => 'success',
        'logout' => 'secondary',
        'failed_login' => 'danger',
        'unauthorized_access' => 'danger',
        'time_in' => 'primary',
        'time_out' => 'primary',
        'password_change' => 'warning',
        'password_reset' => 'warning',
        'settings_updated' => 'dark',
        'qr_generated' => 'info',
        'qr_toggled' => 'info',
        'qr_deleted' => 'info',
        'student_added' => 'success',
        'student_imported' => 'success',
        'student_updated' => 'info',
        'student_deleted' => 'danger',
        'student_status_changed' => 'warning',
        'email_test_sent' => 'info',
    ];
    return $map[$action] ?? 'secondary';
};

$queryString = http_build_query(array_filter([
    'search' => $search,
    'user_id' => $userFilter !== 0 ? $userFilter : null,
    'action' => $actionFilter,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
]));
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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">Activity Logs</h1>
                    <p class="text-muted mb-0">Audit trail of logins, attendance, and system actions</p>
                </div>
                <a href="?<?php echo $queryString ? $queryString . '&' : ''; ?>export=1" class="btn btn-success">
                    <i class="bi bi-download me-1"></i>Export CSV
                </a>
            </div>

            <!-- Stats -->
            <div class="row g-3 mb-4">
                <div class="col-md-3 col-6">
                    <div class="card h-100"><div class="card-body text-center">
                        <div class="stat-value text-primary"><?php echo number_format((int)$logStats['total_logs']); ?></div>
                        <div class="stat-label">Total Logs</div>
                    </div></div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="card h-100"><div class="card-body text-center">
                        <div class="stat-value text-success"><?php echo number_format((int)$logStats['today_logs']); ?></div>
                        <div class="stat-label">Today</div>
                    </div></div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="card h-100"><div class="card-body text-center">
                        <div class="stat-value text-info"><?php echo number_format((int)$logStats['active_users']); ?></div>
                        <div class="stat-label">Active Users</div>
                    </div></div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="card h-100"><div class="card-body text-center">
                        <div class="stat-value text-danger"><?php echo number_format((int)$logStats['security_events']); ?></div>
                        <div class="stat-label">Security Events</div>
                    </div></div>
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
                                <input type="text" class="form-control" name="search" placeholder="Search description or action..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label visually-hidden">User</label>
                            <select class="form-select" name="user_id">
                                <option value="0" <?php echo $userFilter === 0 ? 'selected' : ''; ?>>All Users</option>
                                <option value="-1" <?php echo $userFilter === -1 ? 'selected' : ''; ?>>System / Unknown</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo $u['id']; ?>" <?php echo $userFilter === (int)$u['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name'] . ' (' . $u['student_id'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label visually-hidden">Action</label>
                            <select class="form-select" name="action">
                                <option value="">All Actions</option>
                                <?php foreach ($actions as $a): ?>
                                    <option value="<?php echo htmlspecialchars($a); ?>" <?php echo $actionFilter === $a ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $a))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label visually-hidden">Date From</label>
                            <input type="date" class="form-control" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label visually-hidden">Date To</label>
                            <input type="date" class="form-control" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                        <div class="col-md-12 d-flex gap-2">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
                            <a href="<?php echo BASE_URL; ?>modules/admin/activity_logs.php" class="btn btn-outline-secondary">
                                <i class="bi bi-x-circle me-1"></i>Clear
                            </a>
                            <span class="text-muted small align-self-center ms-auto">
                                Showing <?php echo $totalLogs; ?> log(s)<?php echo $actionFilter ? ' for “' . htmlspecialchars(ucwords(str_replace('_', ' ', $actionFilter))) . '”' : ''; ?>
                            </span>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Logs Table -->
            <div class="card">
                <div class="card-body p-0">
                    <?php if ($logs): ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Date / Time</th>
                                        <th>User</th>
                                        <th>Action</th>
                                        <th>Description</th>
                                        <th>IP Address</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($logs as $log): ?>
                                        <tr>
                                            <td class="text-nowrap">
                                                <div><?php echo date('M d, Y', strtotime($log['created_at'])); ?></div>
                                                <small class="text-muted"><?php echo date('h:i:s A', strtotime($log['created_at'])); ?></small>
                                            </td>
                                            <td>
                                                <?php if ($log['first_name']): ?>
                                                    <strong><?php echo htmlspecialchars($log['first_name'] . ' ' . $log['last_name']); ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($log['student_id']); ?></small>
                                                    <span class="badge bg-<?php echo $log['role'] === 'admin' ? 'danger' : 'primary'; ?> ms-1"><?php echo ucfirst($log['role']); ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted fst-italic"><i class="bi bi-cpu me-1"></i>System</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $actionBadge($log['action']); ?>">
                                                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $log['action']))); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($log['description'] ?? ''); ?></td>
                                            <td><code><?php echo htmlspecialchars($log['ip_address'] ?? '—'); ?></code></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="empty-state">
                                <i class="bi bi-journal-x"></i>
                                <h5>No logs found</h5>
                                <p class="text-muted">Try adjusting your filters.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($totalPages > 1): ?>
                    <div class="card-footer d-flex justify-content-between align-items-center">
                        <span class="text-muted small">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item"><a class="page-link" href="?<?php echo $queryString ? $queryString . '&' : ''; ?>page=<?php echo $page - 1; ?>">Previous</a></li>
                                <?php endif; ?>
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?<?php echo $queryString ? $queryString . '&' : ''; ?>page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item"><a class="page-link" href="?<?php echo $queryString ? $queryString . '&' : ''; ?>page=<?php echo $page + 1; ?>">Next</a></li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
