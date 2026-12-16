<?php
/**
 * Notifications (all)
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/config/app.php';
requireLogin();

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Notifications';
$userId = (int)$_SESSION['user_id'];

// Mark a single notification read, then follow its internal link if present
if (isset($_GET['read'])) {
    $id = intval($_GET['read']);
    $stmt = $db->prepare("SELECT link FROM notifications WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $userId]);
    $notification = $stmt->fetch();
    if ($notification) {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $link = $notification['link'] ?? '';
        if ($link && preg_match('#^modules/[\w/]+\.php$#', $link)) {
            redirect(BASE_URL . $link);
        }
    }
    redirect(BASE_URL . 'notifications.php');
}

// Mark all read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'mark_all') {
    if (validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
    }
    redirect(BASE_URL . 'notifications.php');
}

$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

$unreadCount = 0;
foreach ($notifications as $n) {
    if (!$n['is_read']) {
        $unreadCount++;
    }
}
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
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <main class="main-content" style="min-height: calc(100vh - 76px);">
        <div class="container-fluid py-4">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <div>
                    <h1 class="h3 fw-bold mb-1"><i class="bi bi-bell me-2"></i>Notifications</h1>
                    <p class="text-muted mb-0">
                        <?php echo $unreadCount; ?> unread of <?php echo count($notifications); ?> notification(s)
                    </p>
                </div>
                <?php if ($unreadCount > 0): ?>
                    <form method="POST" action="">
                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo generateCSRFToken(); ?>">
                        <input type="hidden" name="form_action" value="mark_all">
                        <button type="submit" class="btn btn-outline-primary"><i class="bi bi-check2-all me-1"></i>Mark All Read</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-body p-0">
                    <?php if ($notifications): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($notifications as $n): ?>
                                <?php
                                $itemClass = 'list-group-item notif-page-item' . ($n['is_read'] ? '' : ' unread');
                                $inner = '
                                    <div class="d-flex justify-content-between align-items-start gap-3">
                                        <div>
                                            <div class="fw-semibold">' . htmlspecialchars($n['title']) . '</div>
                                            <div>' . nl2br(htmlspecialchars($n['message'])) . '</div>
                                            <small class="text-muted">' . date('M d, Y h:i A', strtotime($n['created_at'])) . '</small>
                                        </div>
                                        ' . ($n['is_read'] ? '' : '<span class="badge bg-danger rounded-pill">New</span>') . '
                                    </div>';
                                ?>
                                <?php if ($n['is_read']): ?>
                                    <div class="<?php echo $itemClass; ?>"><?php echo $inner; ?></div>
                                <?php else: ?>
                                    <a href="<?php echo BASE_URL; ?>notifications.php?read=<?php echo (int)$n['id']; ?>" class="<?php echo $itemClass; ?> list-group-item-action"><?php echo $inner; ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="bi bi-bell-slash"></i>
                            <h5>No notifications yet</h5>
                            <p class="text-muted mb-0">Leave updates, announcements, and attendance alerts will appear here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
