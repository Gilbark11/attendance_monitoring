<?php
/**
 * Students Management - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$action = $_GET['action'] ?? 'list';
$studentId = $_GET['id'] ?? null;
$message = '';
$error = '';
$currentUser = getCurrentUser();
$pageTitle = 'Students Management';

$db = getDB();

// Check if soft delete columns exist (migration may not have been run yet)
$hasSoftDeleteCols = false;
try {
    $colCheck = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'deleted_at'");
    $hasSoftDeleteCols = $colCheck->fetch() !== false;
} catch (Exception $e) {
    $hasSoftDeleteCols = false;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $postAction = $_POST['form_action'] ?? '';
        
        if ($postAction === 'add_student') {
            $studentIdNum = sanitize($_POST['student_id'] ?? '');
            $firstName = sanitize($_POST['first_name'] ?? '');
            $lastName = sanitize($_POST['last_name'] ?? '');
            $middleName = sanitize($_POST['middle_name'] ?? '');
            $email = sanitize($_POST['email'] ?? '');
            $phone = sanitize($_POST['phone'] ?? '');
            $requiredHours = floatval($_POST['required_hours'] ?? getSetting('default_required_hours', 300));
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            if (empty($studentIdNum) || empty($firstName) || empty($lastName) || empty($password)) {
                $error = 'Required fields are missing.';
            } elseif ($password !== $confirmPassword) {
                $error = 'Passwords do not match.';
            } elseif (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters.';
            } else {
                // Check if student ID exists
                $stmt = $db->prepare("SELECT id FROM users WHERE student_id = ?");
                $stmt->execute([$studentIdNum]);
                if ($stmt->fetch()) {
                    $error = 'Student ID already exists.';
                } else {
                    $hashedPassword = password_hash($password, PASSWORD_HASH_ALGO, ['cost' => PASSWORD_HASH_COST]);
                    $stmt = $db->prepare("
                        INSERT INTO users (student_id, password, first_name, last_name, middle_name, email, phone, role, status, required_hours, password_changed)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'student', 'active', ?, 0)
                    ");
                    if ($stmt->execute([$studentIdNum, $hashedPassword, $firstName, $lastName, $middleName, $email, $phone, $requiredHours])) {
                        logActivity('student_added', "Added student: $studentIdNum", $db->lastInsertId());
                        $message = 'Student added successfully! Initial password has been set.';
                        $action = 'list';
                    } else {
                        $error = 'Failed to add student.';
                    }
                }
            }
        } elseif ($postAction === 'edit_student') {
            $editId = intval($_POST['student_id_hidden'] ?? 0);
            $firstName = sanitize($_POST['first_name'] ?? '');
            $lastName = sanitize($_POST['last_name'] ?? '');
            $middleName = sanitize($_POST['middle_name'] ?? '');
            $email = sanitize($_POST['email'] ?? '');
            $phone = sanitize($_POST['phone'] ?? '');
            $requiredHours = floatval($_POST['required_hours'] ?? 300);
            $status = $_POST['status'] ?? 'active';
            
            if ($editId > 0) {
                $stmt = $db->prepare("
                    UPDATE users SET first_name = ?, last_name = ?, middle_name = ?, email = ?, phone = ?, required_hours = ?, status = ?
                    WHERE id = ? AND role = 'student'
                ");
                if ($stmt->execute([$firstName, $lastName, $middleName, $email, $phone, $requiredHours, $status, $editId])) {
                    logActivity('student_updated', "Updated student ID: $editId");
                    $message = 'Student updated successfully!';
                    $action = 'list';
                } else {
                    $error = 'Failed to update student.';
                }
            }
        } elseif ($postAction === 'reset_password') {
            $resetId = intval($_POST['reset_student_id'] ?? 0);
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            if ($resetId > 0 && $newPassword && $newPassword === $confirmPassword) {
                if (strlen($newPassword) < 8) {
                    $error = 'Password must be at least 8 characters.';
                } else {
                    $hashedPassword = password_hash($newPassword, PASSWORD_HASH_ALGO, ['cost' => PASSWORD_HASH_COST]);
                    $stmt = $db->prepare("UPDATE users SET password = ?, password_changed = 0 WHERE id = ? AND role = 'student'");
                    if ($stmt->execute([$hashedPassword, $resetId])) {
                        logActivity('password_reset', "Reset password for student ID: $resetId");
                        $message = 'Password reset successfully! Student must change password on next login.';
                    } else {
                        $error = 'Failed to reset password.';
                    }
                }
            } else {
                $error = 'Invalid request or passwords do not match.';
            }
        } elseif ($postAction === 'toggle_status') {
            $toggleId = intval($_POST['toggle_id'] ?? 0);
            $newStatus = $_POST['new_status'] ?? 'active';
            
            if ($toggleId > 0 && in_array($newStatus, ['active', 'inactive'])) {
                $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'student'");
                if ($stmt->execute([$newStatus, $toggleId])) {
                    logActivity('student_status_changed', "Changed student $toggleId status to $newStatus");
                    $message = 'Student status updated!';
                } else {
                    $error = 'Failed to update status.';
                }
            }
        } elseif ($postAction === 'delete_student') {
            $deleteId = intval($_POST['delete_id'] ?? 0);
            
            if ($deleteId > 0) {
                if ($hasSoftDeleteCols) {
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET status = 'deleted', deleted_at = NOW(), deleted_by = ? 
                        WHERE id = ? AND role = 'student'
                    ");
                    $stmt->execute([$_SESSION['user_id'], $deleteId]);
                } else {
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET status = 'deleted' 
                        WHERE id = ? AND role = 'student'
                    ");
                    $stmt->execute([$deleteId]);
                }
                if ($stmt->rowCount() > 0) {
                    logActivity('student_soft_deleted', "Soft-deleted student ID: $deleteId");
                    $message = 'Student deleted successfully. It can be restored or will be permanently removed after 90 days.';
                } else {
                    $error = 'Failed to delete student.';
                }
            }
        } elseif ($postAction === 'restore_student') {
            $restoreId = intval($_POST['restore_id'] ?? 0);
            
            if ($restoreId > 0) {
                if ($hasSoftDeleteCols) {
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET status = 'active', deleted_at = NULL, deleted_by = NULL 
                        WHERE id = ? AND role = 'student' AND status = 'deleted'
                    ");
                    $stmt->execute([$restoreId]);
                } else {
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET status = 'active' 
                        WHERE id = ? AND role = 'student' AND status = 'deleted'
                    ");
                    $stmt->execute([$restoreId]);
                }
                logActivity('student_restored', "Restored student ID: $restoreId");
                $message = 'Student restored successfully!';
            } else {
                $error = 'Failed to restore student.';
            }
        } elseif ($postAction === 'purge_student') {
            $purgeId = intval($_POST['purge_id'] ?? 0);
            $days = intval($_POST['purge_days'] ?? 90);
            
            if ($purgeId > 0) {
                if ($hasSoftDeleteCols) {
                    $stmt = $db->prepare("
                        DELETE FROM users 
                        WHERE id = ? AND role = 'student' AND status = 'deleted' 
                        AND deleted_at <= DATE_SUB(NOW(), INTERVAL ? DAY)
                    ");
                    $stmt->execute([$purgeId, $days]);
                } else {
                    // Without soft delete columns, purge just deletes permanently
                    $stmt = $db->prepare("
                        DELETE FROM users 
                        WHERE id = ? AND role = 'student' AND status = 'deleted'
                    ");
                    $stmt->execute([$purgeId]);
                }
                logActivity('student_purged', "Permanently purged student ID: $purgeId");
                $message = 'Student permanently removed!';
            } else {
                $error = 'Failed to purge student.';
            }
        }
    }
}

// Get student for edit/view
$student = null;
if ($studentId && in_array($action, ['edit', 'view', 'reset_password', 'restore'])) {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    
    if (!$student) {
        $error = 'Student not found.';
        $action = 'list';
    }
}

// Get students list
$search = sanitize($_GET['search'] ?? '');
$statusFilter = $_GET['status_filter'] ?? '';
$showDeleted = isset($_GET['show_deleted']) && $_GET['show_deleted'] === '1';
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = DEFAULT_PAGE_SIZE;
$offset = ($page - 1) * $perPage;

$whereConditions = ["u.role = 'student'"];
$params = [];

if (!$showDeleted) {
    $whereConditions[] = "u.status <> 'deleted'";
}

if ($search) {
    $whereConditions[] = "(u.student_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
}

if ($statusFilter && in_array($statusFilter, ['active', 'inactive', 'pending', 'deleted'])) {
    $whereConditions[] = "u.status = ?";
    $params[] = $statusFilter;
}

$whereClause = implode(' AND ', $whereConditions);

// Total count
$stmt = $db->prepare("SELECT COUNT(*) as total FROM users u WHERE $whereClause");
$stmt->execute($params);
$totalStudents = $stmt->fetch()['total'];
$totalPages = ceil($totalStudents / $perPage);

// Get students with stats
$stmt = $db->prepare("
    SELECT u.*, 
           COALESCE(SUM(a.rendered_hours), 0) as total_hours,
           COUNT(a.id) as attendance_count,
           MAX(a.date) as last_attendance
    FROM users u
    LEFT JOIN attendance a ON a.student_id = u.id AND a.time_in IS NOT NULL AND a.time_out IS NOT NULL
    WHERE $whereClause
    GROUP BY u.id
    ORDER BY u.student_id DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$students = $stmt->fetchAll();

$csrfToken = generateCSRFToken();

/**
 * Generate next student ID in sequence (e.g., 2023-0001, 2023-0002)
 */
function getNextStudentId($db) {
    $year = date('Y');
    $prefix = $year . '-';
    $stmt = $db->prepare("
        SELECT student_id FROM users 
        WHERE student_id LIKE ? 
        ORDER BY student_id DESC 
        LIMIT 1
    ");
    $stmt->execute([$prefix . '%']);
    $lastId = $stmt->fetchColumn();
    
    if ($lastId) {
        $num = (int)substr($lastId, strlen($prefix));
        $nextNum = $num + 1;
    } else {
        $nextNum = 1;
    }
    
    return $prefix . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
}

$nextStudentId = getNextStudentId($db);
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
            <?php if ($action === 'list'): ?>
                <!-- Students List View -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h3 fw-bold mb-0">Students Management</h1>
                        <p class="text-muted mb-0">Manage OJT student accounts and monitor their progress</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="<?php echo BASE_URL; ?>modules/admin/import_students.php" class="btn btn-outline-primary">
                            <i class="bi bi-upload me-1"></i>Bulk Import
                        </a>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                            <i class="bi bi-person-plus me-1"></i>Add Student
                        </button>
                    </div>
                </div>
                
                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i><?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Search and Filters -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <input type="hidden" name="action" value="list">
                            <div class="col-md-6">
                                <label class="form-label visually-hidden">Search</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control" name="search" placeholder="Search by ID, name, or email..." value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="status_filter">
                                    <option value="">All Status</option>
                                    <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="deleted" <?php echo $statusFilter === 'deleted' ? 'selected' : ''; ?>>Deleted</option>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="show_deleted" value="1" id="showDeleted" <?php echo $showDeleted ? 'checked' : ''; ?>>
                                    <label class="form-check-label small" for="showDeleted">Show deleted</label>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel me-1"></i>Filter</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Students Table -->
                <div class="card">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Student ID</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Required Hours</th>
                                        <th>Rendered Hours</th>
                                        <th>Progress</th>
                                        <th>Status</th>
                                        <th>Last Attendance</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($students): ?>
                                        <?php foreach ($students as $s): 
                                            $progress = $s['required_hours'] > 0 ? round(($s['total_hours'] / $s['required_hours']) * 100) : 0;
                                            $progressClass = $progress >= 100 ? 'bg-success' : ($progress >= 50 ? 'bg-primary' : 'bg-warning');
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
                                                    <div class="progress" style="height: 8px; width: 100px;">
                                                        <div class="progress-bar <?php echo $progressClass; ?>" style="width: <?php echo min(100, $progress); ?>%"></div>
                                                    </div>
                                                    <small class="text-muted"><?php echo $progress; ?>%</small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        if ($s['status'] === 'active') echo 'success';
                                                        elseif ($s['status'] === 'inactive') echo 'secondary';
                                                        elseif ($s['status'] === 'deleted') echo 'danger';
                                                        else echo 'warning'; 
                                                    ?>">
                                                        <?php echo ucfirst($s['status']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $s['last_attendance'] ? date('M d, Y', strtotime($s['last_attendance'])) : '<span class="text-muted">Never</span>'; ?></td>
                                                <td class="text-end">
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="?action=view&id=<?php echo $s['id']; ?>" class="btn btn-outline-primary" title="View">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                        <a href="?action=edit&id=<?php echo $s['id']; ?>" class="btn btn-outline-secondary" title="Edit">
                                                            <i class="bi bi-pencil"></i>
                                                        </a>
                                                        <button type="button" class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#resetPasswordModal" data-student-id="<?php echo $s['id']; ?>" data-student-name="<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>" title="Reset Password">
                                                            <i class="bi bi-key"></i>
                                                        </button>
                                                        <?php if ($s['status'] === 'deleted'): ?>
                                                            <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#restoreStudentModal" data-student-id="<?php echo $s['id']; ?>" data-student-name="<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>" title="Restore">
                                                                <i class="bi bi-arrow-counterclockwise"></i>
                                                            </button>
                                                            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#purgeStudentModal" data-student-id="<?php echo $s['id']; ?>" data-student-name="<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>" title="Permanent Delete">
                                                                <i class="bi bi-trash-fill"></i>
                                                            </button>
                                                        <?php elseif ($s['status'] === 'active' || $s['status'] === 'inactive'): ?>
                                                            <button type="button" class="btn btn-outline-<?php echo $s['status'] === 'active' ? 'danger' : 'success'; ?>" 
                                                                onclick="toggleStatus(<?php echo $s['id']; ?>, '<?php echo $s['status'] === 'active' ? 'inactive' : 'active'; ?>')"
                                                                title="<?php echo $s['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>">
                                                                <i class="bi bi-<?php echo $s['status'] === 'active' ? 'person-x' : 'person-check'; ?>"></i>
                                                            </button>
                                                            <?php if ($s['attendance_count'] == 0): ?>
                                                                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteStudentModal" data-student-id="<?php echo $s['id']; ?>" data-student-name="<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>" title="Delete">
                                                                    <i class="bi bi-trash"></i>
                                                                </button>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-5">
                                                <div class="empty-state">
                                                    <i class="bi bi-people"></i>
                                                    <h5>No students found</h5>
                                                    <p class="text-muted">Add your first student to get started.</p>
                                                    <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                                                        <i class="bi bi-person-plus me-1"></i>Add Student
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                            <nav aria-label="Students pagination" class="px-3 py-3">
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
                
            <?php elseif ($action === 'view' && $student): ?>
                <!-- View Student Details -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <a href="?action=list" class="btn btn-outline-secondary btn-sm mb-2"><i class="bi bi-arrow-left me-1"></i>Back to List</a>
                        <h1 class="h3 fw-bold mb-0">Student Details</h1>
                        <p class="text-muted mb-0"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?> (<?php echo htmlspecialchars($student['student_id']); ?>)</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="?action=edit&id=<?php echo $student['id']; ?>" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>Edit</a>
                    </div>
                </div>
                
                <div class="row g-4">
                    <!-- Student Info -->
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">Profile Information</div>
                            <div class="card-body">
                                <div class="text-center mb-4">
                                    <div class="user-avatar mx-auto" style="width: 80px; height: 80px; font-size: 2rem;">
                                        <?php echo strtoupper(substr($student['first_name'], 0, 1)); ?>
                                    </div>
                                    <h5 class="mt-3"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h5>
                                    <span class="badge bg-<?php echo $student['status'] === 'active' ? 'success' : 'secondary'; ?>"><?php echo ucfirst($student['status']); ?></span>
                                </div>
                                
                                <table class="table table-borderless mb-0">
                                    <tbody>
                                        <tr><th scope="row" class="text-muted">Student ID:</th><td><?php echo htmlspecialchars($student['student_id']); ?></td></tr>
                                        <tr><th scope="row" class="text-muted">Email:</th><td><?php echo htmlspecialchars($student['email'] ?? '—'); ?></td></tr>
                                        <tr><th scope="row" class="text-muted">Phone:</th><td><?php echo htmlspecialchars($student['phone'] ?? '—'); ?></td></tr>
                                        <tr><th scope="row" class="text-muted">Required Hours:</th><td><?php echo number_format($student['required_hours'], 1); ?> hrs</td></tr>
                                        <tr><th scope="row" class="text-muted">Registered:</th><td><?php echo date('M d, Y', strtotime($student['created_at'])); ?></td></tr>
                                        <tr><th scope="row" class="text-muted">Last Login:</th><td><?php echo $student['last_login'] ? date('M d, Y h:i A', strtotime($student['last_login'])) : 'Never'; ?></td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Attendance Stats -->
                    <div class="col-md-8">
                        <?php
                        $stats = getStudentStats($student['id']);
                        ?>
                        <div class="row g-3 mb-4">
                            <div class="col-md-3">
                                <div class="stat-card primary">
                                    <div class="stat-label">Total Rendered</div>
                                    <div class="stat-value"><?php echo number_format($stats['total_hours'], 1); ?> hrs</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card info">
                                    <div class="stat-label">Required Hours</div>
                                    <div class="stat-value"><?php echo number_format($stats['required_hours'], 1); ?> hrs</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card <?php echo $stats['remaining_hours'] <= 0 ? 'success' : 'warning'; ?>">
                                    <div class="stat-label">Remaining</div>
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
                        
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="bi bi-calendar-check me-2"></i>Attendance History</h5>
                                <a href="<?php echo BASE_URL; ?>modules/admin/attendance.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                            <div class="card-body p-0">
                                <?php
                                $stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? ORDER BY date DESC LIMIT 20");
                                $stmt->execute([$student['id']]);
                                $attendance = $stmt->fetchAll();
                                ?>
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
                                            <?php if ($attendance): ?>
                                                <?php foreach ($attendance as $record): ?>
                                                    <tr>
                                                        <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                                        <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '<span class="text-muted">—</span>'; ?></td>
                                                        <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '<span class="text-muted">—</span>'; ?></td>
                                                        <td><?php echo number_format($record['rendered_hours'], 2); ?> hrs</td>
                                                        <td><span class="badge badge-status-<?php echo $record['status']; ?>"><?php echo ucfirst(str_replace('_', ' ', $record['status'])); ?></span></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="text-center py-4 text-muted">No attendance records</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
            <?php elseif ($action === 'edit' && $student): ?>
                <!-- Edit Student -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <a href="?action=list" class="btn btn-outline-secondary btn-sm mb-2"><i class="bi bi-arrow-left me-1"></i>Back to List</a>
                        <h1 class="h3 fw-bold mb-0">Edit Student</h1>
                    </div>
                </div>
                
                <div class="row justify-content-center">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="form_action" value="edit_student">
                                    <input type="hidden" name="student_id_hidden" value="<?php echo $student['id']; ?>">
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Student ID <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['student_id']); ?>" disabled>
                                            <div class="form-text">Student ID cannot be changed.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Status</label>
                                            <select class="form-select" name="status">
                                                <option value="active" <?php echo $student['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                                                <option value="inactive" <?php echo $student['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                                <option value="pending" <?php echo $student['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">First Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="first_name" value="<?php echo htmlspecialchars($student['first_name']); ?>" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Last Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="last_name" value="<?php echo htmlspecialchars($student['last_name']); ?>" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Middle Name</label>
                                            <input type="text" class="form-control" name="middle_name" value="<?php echo htmlspecialchars($student['middle_name'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Email</label>
                                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($student['email'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Phone</label>
                                            <input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Required Hours</label>
                                            <input type="number" class="form-control" name="required_hours" value="<?php echo $student['required_hours']; ?>" min="0" step="0.5">
                                        </div>
                                    </div>
                                    
                                    <hr class="my-4">
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i>Save Changes</button>
                                        <a href="?action=view&id=<?php echo $student['id']; ?>" class="btn btn-outline-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                
            <?php elseif ($action === 'add'): ?>
                <!-- Add Student redirects to modal, but keep this for direct access -->
                <script>window.location.href = '?action=list';</script>
            <?php endif; ?>
        </div>
    </main>
    
    <!-- Add Student Modal -->
    <div class="modal fade" id="addStudentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="add_student">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i>Add New Student</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Student ID <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="student_id" value="<?php echo $nextStudentId; ?>" readonly>
                                <div class="form-text">Auto-generated based on latest student ID</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Required Hours</label>
                                <input type="number" class="form-control" name="required_hours" value="<?php echo getSetting('default_required_hours', 300); ?>" min="0" step="0.5">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">First Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="first_name" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Last Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="last_name" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Middle Name</label>
                                <input type="text" class="form-control" name="middle_name">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="email" placeholder="student@school.edu">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" name="phone" placeholder="09XXXXXXXXX">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Initial Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="password" id="initialPassword" required minlength="8">
                                    <button type="button" class="btn btn-outline-secondary toggle-password" data-target="initialPassword"><i class="bi bi-eye"></i></button>
                                </div>
                                <div class="form-text">Min 8 chars with uppercase, lowercase, number</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="confirm_password" id="confirmInitialPassword" required>
                                    <button type="button" class="btn btn-outline-secondary toggle-password" data-target="confirmInitialPassword"><i class="bi bi-eye"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Add Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Reset Password Modal -->
    <div class="modal fade" id="resetPasswordModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="reset_password">
                    <input type="hidden" name="reset_student_id" id="resetStudentId">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-key me-2"></i>Reset Password</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Reset password for <strong id="resetStudentName"></strong>?</p>
                        <p class="text-muted small">Student must change password on next login.</p>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">New Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="new_password" id="newResetPassword" required minlength="8">
                                    <button type="button" class="btn btn-outline-secondary toggle-password" data-target="newResetPassword"><i class="bi bi-eye"></i></button>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="confirm_password" id="confirmResetPassword" required>
                                    <button type="button" class="btn btn-outline-secondary toggle-password" data-target="confirmResetPassword"><i class="bi bi-eye"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning"><i class="bi bi-key me-1"></i>Reset Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete Student Modal -->
    <div class="modal fade" id="deleteStudentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="delete_student">
                    <input type="hidden" name="delete_id" id="deleteStudentId">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-trash me-2"></i>Delete Student</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Are you sure you want to delete <strong id="deleteStudentName"></strong>?</p>
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            This is a soft delete. The student will be marked as deleted and can be restored. 
                            Permanently removed after 90 days if not restored.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1"></i>Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Restore Student Modal -->
    <div class="modal fade" id="restoreStudentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="restore_student">
                    <input type="hidden" name="restore_id" id="restoreStudentId">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-arrow-counterclockwise me-2"></i>Restore Student</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Are you sure you want to restore <strong id="restoreStudentName"></strong>?</p>
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle me-2"></i>
                            The student will be set back to active status.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Purge Student Modal -->
    <div class="modal fade" id="purgeStudentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="purge_student">
                    <input type="hidden" name="purge_id" id="purgeStudentId">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-trash-fill me-2"></i>Permanent Delete (Purge)</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Are you sure you want to permanently delete <strong id="purgeStudentName"></strong>?</p>
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <strong>This cannot be undone.</strong> All attendance records for this student will remain but the student account will be permanently removed.
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Purge after (days)</label>
                            <input type="number" class="form-control" name="purge_days" value="90" min="1" max="365">
                            <div class="form-text">Students deleted more than this many days ago can be purged.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger"><i class="bi bi-trash-fill me-1"></i>Permanently Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <script>
    // Toggle status
    function toggleStatus(id, newStatus) {
        if (confirm(`Are you sure you want to ${newStatus === 'active' ? 'activate' : 'deactivate'} this student?`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                <input type="hidden" name="form_action" value="toggle_status">
                <input type="hidden" name="toggle_id" value="${id}">
                <input type="hidden" name="new_status" value="${newStatus}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    }
    
    // Populate reset password modal
    document.getElementById('resetPasswordModal').addEventListener('show.bs.modal', function(e) {
        const button = e.relatedTarget;
        document.getElementById('resetStudentId').value = button.dataset.studentId;
        document.getElementById('resetStudentName').textContent = button.dataset.studentName;
    });
    
    // Populate delete modal
    document.getElementById('deleteStudentModal').addEventListener('show.bs.modal', function(e) {
        const button = e.relatedTarget;
        document.getElementById('deleteStudentId').value = button.dataset.studentId;
        document.getElementById('deleteStudentName').textContent = button.dataset.studentName;
    });
    
    // Populate restore modal
    document.getElementById('restoreStudentModal').addEventListener('show.bs.modal', function(e) {
        const button = e.relatedTarget;
        document.getElementById('restoreStudentId').value = button.dataset.studentId;
        document.getElementById('restoreStudentName').textContent = button.dataset.studentName;
    });
    
    // Populate purge modal
    document.getElementById('purgeStudentModal').addEventListener('show.bs.modal', function(e) {
        const button = e.relatedTarget;
        document.getElementById('purgeStudentId').value = button.dataset.studentId;
        document.getElementById('purgeStudentName').textContent = button.dataset.studentName;
    });
    
    // Password match validation
    document.querySelectorAll('input[name="confirm_password"]').forEach(input => {
        input.addEventListener('input', function() {
            const passwordInput = this.form.querySelector('input[name="password"], input[name="new_password"]');
            if (passwordInput && this.value !== passwordInput.value) {
                this.setCustomValidity('Passwords do not match');
            } else {
                this.setCustomValidity('');
            }
        });
    });
    </script>
</body>
</html>
