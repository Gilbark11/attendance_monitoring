<?php
/**
 * Leave / Excuse Requests - Student
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('student');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Leave Requests';
$studentId = $_SESSION['user_id'];

$categories = [
    'sick' => 'Sick Leave',
    'vacation' => 'Vacation Leave',
    'official' => 'Official Business',
    'family' => 'Family Emergency',
    'other' => 'Other',
];

$message = '';
$error = '';

// Handle submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $postAction = $_POST['form_action'] ?? '';

        if ($postAction === 'submit_leave') {
            $dateFrom = sanitize($_POST['date_from'] ?? '');
            $dateTo = sanitize($_POST['date_to'] ?? '');
            $category = sanitize($_POST['category'] ?? 'other');
            $reason = sanitize($_POST['reason'] ?? '');

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $error = 'Please select valid dates.';
            } elseif (!isset($categories[$category])) {
                $error = 'Invalid leave category.';
            } elseif (strlen($reason) < 10) {
                $error = 'Please provide a brief reason (at least 10 characters).';
            } elseif ($dateTo < $dateFrom) {
                $error = 'End date must be on or after the start date.';
            } else {
                $days = (int)((strtotime($dateTo) - strtotime($dateFrom)) / 86400) + 1;
                if ($days > 31) {
                    $error = 'Leave requests may cover at most 31 days. Please file separate requests for longer periods.';
                } else {
                    // Overlap check against pending/approved/rejected requests
                    $stmt = $db->prepare("
                        SELECT id FROM leave_requests
                        WHERE student_id = ? AND status IN ('pending', 'approved', 'rejected')
                        AND date_from <= ? AND date_to >= ?
                        LIMIT 1
                    ");
                    $stmt->execute([$studentId, $dateTo, $dateFrom]);
                    if ($stmt->fetch()) {
                        $error = 'You already have a pending, approved, or rejected request overlapping these dates. Please cancel the existing request first if you want to submit a new one.';
                    } else {
                        // Optional proof upload
                        $proofPath = null;
                        $uploadError = '';
                        if (isset($_FILES['proof']) && ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            $fileError = $_FILES['proof']['error'] ?? UPLOAD_ERR_OK;
                            if ($fileError === UPLOAD_ERR_INI_SIZE || $fileError === UPLOAD_ERR_FORM_SIZE) {
                                $uploadError = 'Proof file is too large (max 2MB).';
                            } elseif ($fileError !== UPLOAD_ERR_OK) {
                                $uploadError = 'Proof upload failed. Please try again.';
                            } elseif (($_FILES['proof']['size'] ?? 0) > 2 * 1024 * 1024) {
                                $uploadError = 'Proof file is too large (max 2MB).';
                            } else {
                                $ext = strtolower(pathinfo($_FILES['proof']['name'], PATHINFO_EXTENSION));
                                $allowed = [
                                    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
                                    'png' => 'image/png', 'pdf' => 'application/pdf',
                                ];
                                $finfo = new finfo(FILEINFO_MIME_TYPE);
                                $mime = $finfo->file($_FILES['proof']['tmp_name']);
                                if (!isset($allowed[$ext]) || $allowed[$ext] !== $mime) {
                                    $uploadError = 'Proof must be a JPG, PNG, or PDF file.';
                                } else {
                                    $dir = __DIR__ . '/../../uploads/leaves/';
                                    if (!is_dir($dir)) {
                                        mkdir($dir, 0755, true);
                                    }
                                    $filename = $studentId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                                    if (move_uploaded_file($_FILES['proof']['tmp_name'], $dir . $filename)) {
                                        $proofPath = $filename;
                                    } else {
                                        $uploadError = 'Could not save the proof file. Please try again.';
                                    }
                                }
                            }
                        }

                        if ($uploadError) {
                            $error = $uploadError;
                        } else {
                            $stmt = $db->prepare("
                                INSERT INTO leave_requests (student_id, date_from, date_to, category, reason, proof_path)
                                VALUES (?, ?, ?, ?, ?, ?)
                            ");
                            if ($stmt->execute([$studentId, $dateFrom, $dateTo, $category, $reason, $proofPath])) {
                                logActivity('leave_requested', "Filed {$categories[$category]} from $dateFrom to $dateTo", $studentId);
                                $message = 'Leave request submitted successfully! The administrator will review it.';
                            } else {
                                $error = 'Failed to submit request. Please try again.';
                            }
                        }
                    }
                }
            }
        } elseif ($postAction === 'cancel_leave') {
            $requestId = intval($_POST['request_id'] ?? 0);
            $stmt = $db->prepare("SELECT id FROM leave_requests WHERE id = ? AND student_id = ? AND status = 'pending'");
            $stmt->execute([$requestId, $studentId]);
            if ($stmt->fetch()) {
                $db->prepare("DELETE FROM leave_requests WHERE id = ?")->execute([$requestId]);
                logActivity('leave_cancelled', "Cancelled leave request #$requestId", $studentId);
                $message = 'Pending request cancelled.';
            } else {
                $error = 'Only your pending requests can be cancelled.';
            }
        }
    }
}

// Own requests
$stmt = $db->prepare("
    SELECT lr.*, adm.first_name as reviewer_first, adm.last_name as reviewer_last
    FROM leave_requests lr
    LEFT JOIN users adm ON lr.reviewed_by = adm.id
    WHERE lr.student_id = ?
    ORDER BY lr.created_at DESC
");
$stmt->execute([$studentId]);
$myRequests = $stmt->fetchAll();

$csrfToken = generateCSRFToken();
$statusBadge = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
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
                <p class="text-muted mb-0">File a leave/excuse request. Approved days are marked “Excused” in your attendance.</p>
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

            <div class="row g-4">
                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-file-earmark-plus me-2"></i>File a Request</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="submit_leave">
                                <div class="mb-3">
                                    <label class="form-label">Category <span class="text-danger">*</span></label>
                                    <select class="form-select" name="category" required>
                                        <?php foreach ($categories as $slug => $label): ?>
                                            <option value="<?php echo $slug; ?>"><?php echo $label; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-6">
                                        <label class="form-label">From <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control" name="date_from" required max="<?php echo date('Y-m-d', strtotime('+1 year')); ?>">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">To <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control" name="date_to" required max="<?php echo date('Y-m-d', strtotime('+1 year')); ?>">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Reason <span class="text-danger">*</span></label>
                                    <textarea class="form-control" name="reason" rows="3" minlength="10" required placeholder="Briefly describe why you will be absent..."></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Proof (optional)</label>
                                    <input type="file" class="form-control" name="proof" accept=".jpg,.jpeg,.png,.pdf">
                                    <div class="form-text">Medical certificate, letter, etc. JPG, PNG, or PDF, max 2MB.</div>
                                </div>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-send me-1"></i>Submit Request
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>My Requests</h5>
                        </div>
                        <div class="card-body p-0">
                            <?php if ($myRequests): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Dates</th>
                                                <th>Category</th>
                                                <th>Reason</th>
                                                <th>Status</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($myRequests as $req): ?>
                                                <tr>
                                                    <td class="text-nowrap">
                                                        <?php echo date('M d, Y', strtotime($req['date_from'])); ?>
                                                        <?php if ($req['date_from'] !== $req['date_to']): ?>
                                                            – <?php echo date('M d, Y', strtotime($req['date_to'])); ?>
                                                        <?php endif; ?>
                                                        <br><small class="text-muted">
                                                            <?php echo (int)((strtotime($req['date_to']) - strtotime($req['date_from'])) / 86400) + 1; ?> day(s)
                                                        </small>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($categories[$req['category']] ?? ucfirst($req['category'])); ?></td>
                                                    <td>
                                                        <?php echo htmlspecialchars($req['reason']); ?>
                                                        <?php if ($req['proof_path']): ?>
                                                            <br><small class="text-muted"><i class="bi bi-paperclip me-1"></i>Proof attached</small>
                                                        <?php endif; ?>
                                                        <?php if ($req['review_note']): ?>
                                                            <br><small class="text-muted"><i class="bi bi-chat-left-text me-1"></i><?php echo htmlspecialchars($req['review_note']); ?></small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-<?php echo $statusBadge[$req['status']] ?? 'secondary'; ?>">
                                                            <?php echo ucfirst($req['status']); ?>
                                                        </span>
                                                        <?php if ($req['status'] !== 'pending' && $req['reviewer_first']): ?>
                                                            <br><small class="text-muted">by <?php echo htmlspecialchars($req['reviewer_first'] . ' ' . $req['reviewer_last']); ?></small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-end">
                                                        <?php if ($req['status'] === 'pending'): ?>
                                                            <form method="POST" class="d-inline" onsubmit="return confirm('Cancel this pending request?');">
                                                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                                                <input type="hidden" name="form_action" value="cancel_leave">
                                                                <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Cancel request">
                                                                    <i class="bi bi-x-circle"></i>
                                                                </button>
                                                            </form>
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
                                        <h5>No requests yet</h5>
                                        <p class="text-muted">File a request using the form if you need to be absent.</p>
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
</body>
</html>
