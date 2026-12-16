<?php
/**
 * Announcements - Admin
 * OJT Attendance Monitoring System
 *
 * Broadcasts an announcement to all active students as an in-app
 * notification (bell in the sidebar).
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Announcements';
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $title = trim(sanitize($_POST['title'] ?? ''));
        $message = trim(sanitize($_POST['message'] ?? ''));

        if (strlen($title) < 3) {
            $error = 'Please enter an announcement title.';
        } elseif (strlen($message) < 10) {
            $error = 'Please write a longer announcement message.';
        } else {
            $stmt = $db->prepare("INSERT INTO announcements (title, message, created_by) VALUES (?, ?, ?)");
            $stmt->execute([$title, $message, $_SESSION['user_id']]);

            $studentIds = $db->query("SELECT id FROM users WHERE role = 'student' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
            $sent = 0;
            foreach ($studentIds as $studentId) {
                if (createNotification((int)$studentId, 'announcement', $title, $message)) {
                    $sent++;
                }
            }

            logActivity('announcement_sent', "Announcement \"$title\" sent to $sent student(s)");
            $success = "Announcement sent to $sent student(s). It appears in their notification bell.";
        }
    }
}

$stmt = $db->query("SELECT a.*, u.first_name, u.last_name FROM announcements a LEFT JOIN users u ON u.id = a.created_by ORDER BY a.created_at DESC LIMIT 20");
$announcements = $stmt->fetchAll();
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
                <h1 class="h3 fw-bold mb-1"><i class="bi bi-megaphone me-2"></i>Announcements</h1>
                <p class="text-muted mb-0">Send an announcement to all active students. It appears in their notification bell.</p>
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="card mb-4">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-send me-2"></i>New Announcement</h5></div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo generateCSRFToken(); ?>">
                        <div class="mb-3">
                            <label for="title" class="form-label">Title</label>
                            <input type="text" class="form-control" id="title" name="title" required maxlength="150" placeholder="e.g. No OJT tomorrow — campus closed">
                        </div>
                        <div class="mb-3">
                            <label for="message" class="form-label">Message</label>
                            <textarea class="form-control" id="message" name="message" rows="4" required placeholder="Write the announcement details..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-megaphone me-2"></i>Send to All Students</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent Announcements</h5></div>
                <div class="card-body p-0">
                    <?php if ($announcements): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($announcements as $announcement): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start gap-3">
                                        <div>
                                            <div class="fw-semibold"><?php echo htmlspecialchars($announcement['title']); ?></div>
                                            <div class="text-break"><?php echo nl2br(htmlspecialchars($announcement['message'])); ?></div>
                                        </div>
                                        <small class="text-muted text-nowrap"><?php echo date('M d, Y h:i A', strtotime($announcement['created_at'])); ?></small>
                                    </div>
                                    <small class="text-muted">by <?php echo htmlspecialchars(trim(($announcement['first_name'] ?? '') . ' ' . ($announcement['last_name'] ?? '')) ?: 'Admin'); ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="bi bi-megaphone"></i>
                            <h5>No announcements yet</h5>
                            <p class="text-muted mb-0">Announcements you send will be listed here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
