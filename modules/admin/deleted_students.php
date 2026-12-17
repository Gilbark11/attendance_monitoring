<?php
/**
 * Deleted Students - Admin
 * OJT Attendance Monitoring System
 * Manage soft-deleted students with restore and permanent purge options
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Deleted Students';

$success = '';
$error = '';

// Ensure 'deleted' is a valid enum value for status column
try {
    $enumCheck = $db->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'status'");
    $enumType = $enumCheck->fetchColumn();
    
    if ($enumType && !preg_match("/'deleted'/", $enumType)) {
        $db->exec("ALTER TABLE users MODIFY COLUMN status enum('active','inactive','pending','deleted') NOT NULL DEFAULT 'pending'");
    }
} catch (PDOException $e) {
    error_log('Status enum check failed: ' . $e->getMessage());
}

// Handle restore
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $postAction = $_POST['form_action'] ?? '';
        
        if ($postAction === 'restore_student') {
            $restoreId = intval($_POST['restore_id'] ?? 0);
            
            if ($restoreId > 0) {
                // Check if soft delete columns exist
                $hasCols = false;
                try {
                    $colCheck = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'deleted_at'");
                    $hasCols = $colCheck->fetch() !== false;
                } catch (Exception $e) {
                    $hasCols = false;
                }
                
                if ($hasCols) {
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET status = 'active', deleted_at = NULL, deleted_by = NULL 
                        WHERE id = ? AND role = 'student' AND status = 'deleted'
                    ");
                } else {
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET status = 'active' 
                        WHERE id = ? AND role = 'student' AND status = 'deleted'
                    ");
                }
                
                if ($stmt->execute([$restoreId]) && $stmt->rowCount() > 0) {
                    logActivity('student_restored', "Restored student ID: $restoreId");
                    $success = 'Student restored successfully!';
                } else {
                    $error = 'Failed to restore student.';
                }
            }
        } elseif ($postAction === 'purge_student') {
            $purgeId = intval($_POST['purge_id'] ?? 0);
            $days = intval($_POST['purge_days'] ?? 90);
            
            if ($purgeId > 0) {
                $hasCols = false;
                try {
                    $colCheck = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'deleted_at'");
                    $hasCols = $colCheck->fetch() !== false;
                } catch (Exception $e) {
                    $hasCols = false;
                }
                
                if ($hasCols) {
                    $stmt = $db->prepare("
                        DELETE FROM users 
                        WHERE id = ? AND role = 'student' AND status = 'deleted' 
                        AND deleted_at <= DATE_SUB(NOW(), INTERVAL ? DAY)
                    ");
                    $stmt->execute([$purgeId, $days]);
                } else {
                    $stmt = $db->prepare("
                        DELETE FROM users 
                        WHERE id = ? AND role = 'student' AND status = 'deleted'
                    ");
                    $stmt->execute([$purgeId]);
                }
                
                logActivity('student_purged', "Permanently purged student ID: $purgeId");
                $success = 'Student permanently removed!';
            }
        }
    }
}

// Get deleted students list
$search = sanitize($_GET['search'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = DEFAULT_PAGE_SIZE;
$offset = ($page - 1) * $perPage;

$whereConditions = ["u.role = 'student' AND u.status = 'deleted'"];
$params = [];

if ($search) {
    $whereConditions[] = "(u.student_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
}

$whereClause = implode(' AND ', $whereConditions);

// Total count
$stmt = $db->prepare("SELECT COUNT(*) as total FROM users u WHERE $whereClause");
$stmt->execute($params);
$totalDeleted = $stmt->fetch()['total'];
$totalPages = ceil($totalDeleted / $perPage);

// Check if soft delete columns exist
$hasSoftDeleteCols = false;
try {
    $colCheck = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'deleted_at'");
    $hasSoftDeleteCols = $colCheck->fetch() !== false;
} catch (Exception $e) {
    $hasSoftDeleteCols = false;
}

// Get deleted students
$orderBy = $hasSoftDeleteCols ? "u.deleted_at DESC, u.student_id DESC" : "u.student_id DESC";
$stmt = $db->prepare("
    SELECT u.*, 
           COALESCE(SUM(a.rendered_hours), 0) as total_hours,
           COUNT(a.id) as attendance_count
    FROM users u
    LEFT JOIN attendance a ON a.student_id = u.id
    WHERE $whereClause
    GROUP BY u.id
    ORDER BY $orderBy
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$deletedStudents = $stmt->fetchAll();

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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">Deleted Students</h1>
                    <p class="text-muted mb-0">Soft-deleted student accounts. Restore or permanently remove them.</p>
                </div>
                <a href="<?php echo BASE_URL; ?>modules/admin/students.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Back to Students
                </a>
            </div>
            
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Info banner -->
            <div class="alert alert-info mb-4">
                <i class="bi bi-info-circle me-2"></i>
                Students marked as <strong>deleted</strong> are hidden from the main student list. 
                Restore them to bring them back, or purge to permanently remove them.
                <?php if ($hasSoftDeleteCols): ?>
                Students deleted more than 90 days ago are eligible for permanent purge.
                <?php else: ?>
                <span class="text-warning">Note: Run the migration (sql/migrations/002_add_soft_delete_users.sql) to enable date-based purge and restore with timestamps.</span>
                <?php endif; ?>
            </div>
            
            <!-- Search -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-8">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="search" placeholder="Search by ID, name, or email..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel me-1"></i>Search</button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Deleted Students Table -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-trash me-2"></i>Deleted Students</h5>
                    <span class="badge bg-danger"><?php echo number_format($totalDeleted); ?> deleted</span>
                </div>
                <div class="card-body p-0">
                    <?php if ($deletedStudents): ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Student ID</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Required Hours</th>
                                        <th>Rendered Hours</th>
                                        <th>Deleted At</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($deletedStudents as $s): 
                                        $deletedAt = $hasSoftDeleteCols && isset($s['deleted_at']) && $s['deleted_at'] 
                                            ? date('M d, Y h:i A', strtotime($s['deleted_at'])) 
                                            : 'Unknown';
                                        $canPurge = $hasSoftDeleteCols && isset($s['deleted_at']) && $s['deleted_at'] 
                                            && strtotime($s['deleted_at']) <= strtotime('-90 days');
                                    ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($s['student_id']); ?></strong></td>
                                            <td>
                                                <div class="fw-medium"><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></div>
                                                <?php if ($s['middle_name']): ?>
                                                    <small class="text-muted"><?php echo htmlspecialchars($s['middle_name']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($s['email'] ?? '—'); ?></td>
                                            <td><?php echo number_format($s['required_hours'], 1); ?> hrs</td>
                                            <td><?php echo number_format($s['total_hours'], 1); ?> hrs</td>
                                            <td>
                                                <span class="badge bg-danger"><?php echo $deletedAt; ?></span>
                                            </td>
                                            <td class="text-end">
                                                <button type="button" class="btn btn-outline-primary btn-sm w-100" data-bs-toggle="modal" data-bs-target="#studentActionModal" 
                                                    data-student-id="<?php echo $s['id']; ?>" 
                                                    data-student-name="<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>"
                                                    data-deleted-at="<?php echo isset($s['deleted_at']) ? htmlspecialchars($s['deleted_at']) : ''; ?>"
                                                    data-can-purge="<?php echo ($hasSoftDeleteCols && $canPurge) ? '1' : '0'; ?>"
                                                    title="Restore or Permanently Delete">
                                                    <i class="bi bi-gear me-1"></i>Action
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                            <nav class="px-3 py-3" aria-label="Deleted students pagination">
                                <ul class="pagination pagination-sm mb-0 justify-content-center">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">Previous</a>
                                        </li>
                                    <?php endif; ?>
                                    
                                    <?php
                                    $start = max(1, $page - 2);
                                    $end = min($totalPages, $page + 2);
                                    for ($i = $start; $i <= $end; $i++): ?>
                                        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">Next</a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="empty-state">
                                <i class="bi bi-trash"></i>
                                <h5>No deleted students</h5>
                                <p class="text-muted">No soft-deleted student accounts found.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
    <!-- Student Action Modal (Restore or Permanent Delete) -->
    <div class="modal fade" id="studentActionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-gear me-2"></i>Student Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Select an action for <strong id="actionStudentName"></strong>:</p>
                    
                    <!-- Restore Section -->
                    <div class="card mb-3">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="bi bi-arrow-counterclockwise me-2"></i>Restore Student</h6>
                        </div>
                        <div class="card-body">
                            <p class="text-muted small mb-3">Set the student back to active status. They will appear in the main student list again.</p>
                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="restore_student">
                                <input type="hidden" name="restore_id" id="restoreStudentId">
                                <button type="submit" class="btn btn-success"><i class="bi bi-arrow-counterclockwise me-1"></i>Confirm Restore</button>
                            </form>
                        </div>
                    </div>
                    
                    <!-- Permanent Delete Section -->
                    <div class="card mb-3">
                        <div class="card-header bg-danger text-white">
                            <h6 class="mb-0"><i class="bi bi-trash-fill me-2"></i>Permanent Delete (Purge)</h6>
                        </div>
                        <div class="card-body">
                            <p class="text-muted small mb-3">This cannot be undone. The student account will be permanently removed.</p>
                            <div class="mb-3">
                                <label class="form-label">Deleted on</label>
                                <input type="text" class="form-control" id="actionDeletedAt" readonly>
                            </div>
                            <form method="POST" action="" id="purgeForm" class="d-inline">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="purge_student">
                                <input type="hidden" name="purge_id" id="purgeStudentId">
                                <input type="hidden" name="purge_days" value="90">
                                <button type="submit" class="btn btn-danger" id="actionPurgeBtn"><i class="bi bi-trash-fill me-1"></i>Confirm Permanent Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <script>
    // Populate student action modal
    document.getElementById('studentActionModal').addEventListener('show.bs.modal', function(e) {
        const button = e.relatedTarget;
        const studentId = button.dataset.studentId;
        const studentName = button.dataset.studentName;
        const deletedAt = button.dataset.deletedAt || '';
        const canPurge = button.dataset.canPurge === '1';
        
        document.getElementById('actionStudentName').textContent = studentName;
        document.getElementById('restoreStudentId').value = studentId;
        document.getElementById('purgeStudentId').value = studentId;
        document.getElementById('actionDeletedAt').value = deletedAt || 'Unknown';
        
        // Enable/disable purge button based on 90-day rule
        const purgeBtn = document.getElementById('actionPurgeBtn');
        if (!canPurge) {
            purgeBtn.disabled = true;
            purgeBtn.title = 'Can only purge after 90 days from deletion.';
        } else {
            purgeBtn.disabled = false;
            purgeBtn.title = '';
        }
    });
    </script>
</body>
</html>