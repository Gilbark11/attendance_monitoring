<?php
/**
 * API: In-app Notifications (bell)
 * OJT Attendance Monitoring System
 *
 * GET  ?action=unread_count
 * GET  ?action=list&limit=8
 * POST {"action":"mark_read","id":123}
 * POST {"action":"mark_all"}
 */

require_once __DIR__ . '/../../config/app.php';
requireLogin();

header('Content-Type: application/json');

$db = getDB();
$userId = (int)$_SESSION['user_id'];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? '';
        if ($action === 'unread_count') {
            $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'unread' => (int)$stmt->fetchColumn()]);
            exit;
        }
        if ($action === 'list') {
            $limit = max(1, min(50, intval($_GET['limit'] ?? 8)));
            $stmt = $db->prepare("SELECT id, type, title, message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT $limit");
            $stmt->execute([$userId]);
            $items = $stmt->fetchAll();
            foreach ($items as &$item) {
                $item['is_read'] = (bool)$item['is_read'];
                $item['id'] = (int)$item['id'];
            }
            echo json_encode(['success' => true, 'notifications' => $items]);
            exit;
        }
        echo json_encode(['success' => false, 'message' => 'Unknown action']);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $action = $input['action'] ?? '';

        if ($action === 'mark_read') {
            $id = intval($input['id'] ?? 0);
            $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);
            echo json_encode(['success' => true]);
            exit;
        }

        if ($action === 'mark_all') {
            $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'updated' => $stmt->rowCount()]);
            exit;
        }

        echo json_encode(['success' => false, 'message' => 'Unknown action']);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
