<?php
/**
 * Leave / Excuse Requests - Admin Review
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Leave Requests';

$categories = [
    'sick' => 'Sick Leave',
    'vacation' => 'Vacation Leave',
    'official' => 'Official Business',
    'family' => 'Family Emergency',
    'other' => 'Other',
];

$message = '';
$error = '';

// Handle review actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $postAction = $_POST['form_action'] ?? '';
        $requestId = intval($_POST['request_id'] ?? 0);
        $reviewNote = sanitize($_POST['review_note'] ?? '');

        if (in_array($postAction, ['approve_leave', 'reject_leave']) && $requestId > 0) {
            try {
                $db->beginTransaction();
                $stmt = $db->prepare("SELECT * FROM leave_requests WHERE id = ? FOR UPDATE");
                $stmt->execute([$requestId]);
                $req = $stmt->fetch();

                if (!$req) {
                    throw new Exception('Request not found.');
                }
                if ($req['status'] !== 'pending') {
                    throw new Exception('This request has already been reviewed.');
                }

                if ($postAction === 'approve_leave') {
                    // Mark approved days as "Excused" in attendance (skip days already attended)
                    $created = 0;
                    $updated = 0;
                    $skipped = 0;
                    $note = 'Excused: ' . ($categories[$req['category']] ?? $req['category']) . " (Leave #$requestId)";
                    $sel = $db->prepare("SELECT id, time_in FROM attendance WHERE student_id = ? AND date = ?");
                    $ins = $db->prepare("INSERT INTO attendance (student_id, date, status, notes, rendered_hours) VALUES (?, ?, 'excused', ?, 0)");
                    $upd = $db->prepare("UPDATE attendance SET status = 'excused', notes = ? WHERE id = ?");

                    $day = new DateTime($req['date_from']);
                    $end = new DateTime($req['date_to']);
                    while ($day <= $end) {
                        $dateStr = $day->format('Y-m-d');
                        $sel->execute([$req['student_id'], $dateStr]);
                        $existing = $sel->fetch();
                        if (!$existing) {
                            $ins->execute([$req['student_id'], $dateStr, $note]);
                            $created++;
                        } elseif ($existing['time_in'] === null) {
                            $upd->execute([$note, $existing['id']]);
                            $updated++;
                        } else {
                            $skipped++; // Student actually attended this day; keep real record
                        }
                        $day->modify('+1 day');
                    }

                    $db->prepare("UPDATE leave_requests SET status = 'approved', reviewed_by = ?, review_note = ? WHERE id = ?")
                       ->execute([$_SESSION['user_id'], $reviewNote ?: null, $requestId]);
                    $db->commit();

                    logActivity('leave_approved', "Approved leave request #$requestId ($created excused day(s) created, $updated updated, $skipped attended)", $req['student_id']);
                    createNotification(
                        (int)$req['student_id'],
                        'leave_approved',
                        'Leave approved',
                        'Your leave request for ' . date('M d, Y', strtotime($req['date_from'])) . ' to ' . date('M d, Y', strtotime($req['date_to'])) . ' was approved.' . ($reviewNote !== '' ? ' Note: ' . $reviewNote : ''),
                        'modules/student/leave.php'
                    );
                    $message = "Request approved. $created day(s) marked Excused"
                        . ($updated ? ", $updated updated" : "")
                        . ($skipped ? ", $skipped day(s) kept as attended" : "") . ".";
                } else {
                    $reviewNote = trim($reviewNote);
                    if ($reviewNote === '') {
                        throw new Exception('Rejection note is required.');
                    }
                    $db->prepare("UPDATE leave_requests SET status = 'rejected', reviewed_by = ?, review_note = ? WHERE id = ?")
                       ->execute([$_SESSION['user_id'], $reviewNote, $requestId]);
                    $db->commit();

                    logActivity('leave_rejected', "Rejected leave request #$requestId", $req['student_id']);
                    createNotification(
                        (int)$req['student_id'],
                        'leave_rejected',
                        'Leave request rejected',
                        'Your leave request for ' . date('M d, Y', strtotime($req['date_from'])) . ' to ' . date('M d, Y', strtotime($req['date_to'])) . ' was rejected.' . ($reviewNote !== '' ? ' Note: ' . $reviewNote : ''),
                        'modules/student/leave.php'
                    );
                    $message = 'Request rejected.';
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    }
}

// Status counts for tabs
$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($db->query("SELECT status, COUNT(*) c FROM leave_requests GROUP BY status")->fetchAll() as $c) {
    $counts[$c['status']] = (int)$c['c'];
}

// Filters
$statusFilter = sanitize($_GET['status'] ?? 'pending');
if (!in_array($statusFilter, ['pending', 'approved', 'rejected', 'all'])) {
    $statusFilter = 'pending';
}
$search = sanitize($_GET['search'] ?? '');

$whereConditions = [];
$params = [];
if ($statusFilter !== 'all') {
    $whereConditions[] = "lr.status = ?";
    $params[] = $statusFilter;
}
if ($search !== '') {
    $whereConditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.student_id LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$whereClause = $whereConditions ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

$stmt = $db->prepare("
    SELECT lr.*, u.first_name, u.last_name, u.student_id as sid,
           adm.first_name as reviewer_first, adm.last_name as reviewer_last
    FROM leave_requests lr
    JOIN users u ON lr.student_id = u.id
    LEFT JOIN users adm ON lr.reviewed_by = adm.id
    $whereClause
    ORDER BY CASE WHEN lr.status = 'pending' THEN 0 ELSE 1 END, lr.created_at DESC
");
$stmt->execute($params);
$requests = $stmt->fetchAll();

$csrfToken = generateCSRFToken();
$statusBadge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
$tabs = [
    'pending' => 'Pending',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
    'all' => 'All',
];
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
                <h1 class="h3 fw-bold mb-0">Leave Requests</h1>
                <p class="text-muted mb-0">Review student leave/excuse requests. Approved days become “Excused” in attendance.</p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <ul class="nav nav-tabs mb-3">
                <?php foreach ($tabs as $key => $label): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $statusFilter === $key ? 'active' : ''; ?>"
                           href="?status=<?php echo $key; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>">
                            <?php echo $label; ?>
                            <?php if ($key !== 'all'): ?>
                                <span class="badge bg-<?php echo $statusBadge[$key]; ?> ms-1"><?php echo $counts[$key]; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="card mb-4">
                <div class="card-body py-3">
                    <form method="GET" class="row g-2 align-items-center">
                        <input type="hidden" name="status" value="<?php echo htmlspecialchars($statusFilter); ?>">
                        <div class="col-md-4">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="search" placeholder="Search student name or ID..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Search</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body p-0">
                    <?php if ($requests): ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Dates</th>
                                        <th>Category / Reason</th>
                                        <th>Proof</th>
                                        <th>Status</th>
                                        <th style="min-width: 240px;">Review</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($requests as $req): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($req['first_name'] . ' ' . $req['last_name']); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($req['sid']); ?></small>
                                            </td>
                                            <td class="text-nowrap">
                                                <?php echo date('M d, Y', strtotime($req['date_from'])); ?>
                                                <?php if ($req['date_from'] !== $req['date_to']): ?>
                                                    – <?php echo date('M d, Y', strtotime($req['date_to'])); ?>
                                                <?php endif; ?>
                                                <br><small class="text-muted">
                                                    <?php echo (int)((strtotime($req['date_to']) - strtotime($req['date_from'])) / 86400) + 1; ?> day(s) · filed <?php echo date('M d', strtotime($req['created_at'])); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($categories[$req['category']] ?? ucfirst($req['category'])); ?></strong>
                                                <br><small><?php echo htmlspecialchars($req['reason']); ?></small>
                                            </td>
                                            <td>
                                                <?php if ($req['proof_path']): ?>
                                                    <a href="<?php echo BASE_URL; ?>modules/admin/download_proof.php?request_id=<?php echo $req['id']; ?>" target="_blank" class="btn btn-sm btn-outline-info">
                                                        <i class="bi bi-paperclip me-1"></i>View Proof
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted small">None</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $statusBadge[$req['status']] ?? 'secondary'; ?>">
                                                    <?php echo ucfirst($req['status']); ?>
                                                </span>
                                                <?php if ($req['status'] !== 'pending'): ?>
                                                    <br><small class="text-muted">by <?php echo htmlspecialchars($req['reviewer_first'] . ' ' . $req['reviewer_last']); ?></small>
                                                    <?php if ($req['review_note']): ?>
                                                        <br><small class="text-muted"><i class="bi bi-chat-left-text me-1"></i><?php echo htmlspecialchars($req['review_note']); ?></small>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($req['status'] === 'pending'): ?>
                                                    <form method="POST" class="d-flex gap-1">
                                                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                                        <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                                                        <button type="submit" name="form_action" value="approve_leave" class="btn btn-sm btn-success text-nowrap"
                                                                onclick="return confirm('Approve this request? Matching days will be marked Excused.');">
                                                            <i class="bi bi-check-lg"></i> Approve
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-outline-danger text-nowrap" data-bs-toggle="modal" data-bs-target="#rejectModal<?php echo $req['id']; ?>">
                                                            <i class="bi bi-x-lg"></i> Reject
                                                        </button>
                                                    </form>

                                                    <!-- Reject Modal -->
                                                    <div class="modal fade" id="rejectModal<?php echo $req['id']; ?>" tabindex="-1" aria-hidden="true">
                                                        <div class="modal-dialog modal-dialog-centered">
                                                            <div class="modal-content">
                                                                <form method="POST">
                                                                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                                                    <input type="hidden" name="form_action" value="reject_leave">
                                                                    <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                                                                    <div class="modal-header bg-danger text-white">
                                                                        <h5 class="modal-title"><i class="bi bi-x-circle me-2"></i>Reject Leave Request</h5>
                                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                                    </div>
                                                                    <div class="modal-body">
                                                                        <p class="mb-3">Reject request for <strong><?php echo htmlspecialchars($req['first_name'] . ' ' . $req['last_name']); ?></strong> (<?php echo htmlspecialchars($req['sid']); ?>)?</p>
                                                                        <p class="text-muted small mb-3"><?php echo date('M d, Y', strtotime($req['date_from'])); ?> – <?php echo date('M d, Y', strtotime($req['date_to'])); ?> · <?php echo htmlspecialchars($categories[$req['category']] ?? $req['category']); ?></p>
                                                                        <div class="mb-3">
                                                                            <label class="form-label">Rejection Note <span class="text-danger">*</span></label>
                                                                            <textarea class="form-control" name="review_note" rows="3" required maxlength="250" placeholder="Enter reason for rejection..."></textarea>
                                                                            <div class="form-text">Required. This will be sent to the student.</div>
                                                                        </div>
                                                                    </div>
                                                                    <div class="modal-footer">
                                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                        <button type="submit" class="btn btn-danger"><i class="bi bi-x-lg me-1"></i>Confirm Reject</button>
                                                                    </div>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted small">Reviewed</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="empty-state">
                                <i class="bi bi-file-earmark-text"></i>
                                <h5>No <?php echo $statusFilter === 'all' ? '' : $statusFilter . ' '; ?>requests</h5>
                                <p class="text-muted">Nothing to show for this filter.</p>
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
