<?php
/**
 * QR Codes Management - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'QR Codes Management';

$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $postAction = $_POST['form_action'] ?? '';
        
        if ($postAction === 'generate_qr') {
            $type = $_POST['qr_type'] ?? 'time_in';
            $expiryHours = intval($_POST['expiry_hours'] ?? QR_CODE_EXPIRY_HOURS);
            $count = intval($_POST['qr_count'] ?? 1);
            
            $codes = [];
            for ($i = 0; $i < $count; $i++) {
                $code = generateQRCode();
                $expiresAt = date('Y-m-d H:i:s', strtotime("+$expiryHours hours"));
                
                $stmt = $db->prepare("INSERT INTO qr_codes (code, type, expires_at, created_by) VALUES (?, ?, ?, ?)");
                if ($stmt->execute([$code, $type, $expiresAt, $_SESSION['user_id']])) {
                    $codes[] = $code;
                }
            }
            
            if ($codes) {
                logActivity('qr_generated', "Generated $count $type QR code(s)");
                $message = "Successfully generated " . count($codes) . " QR code(s) for $type.";
            } else {
                $error = 'Failed to generate QR codes.';
            }
        } elseif ($postAction === 'toggle_qr') {
            $qrId = intval($_POST['qr_id'] ?? 0);
            $newStatus = $_POST['new_status'] ?? 0;
            
            if ($qrId > 0) {
                $stmt = $db->prepare("UPDATE qr_codes SET is_active = ? WHERE id = ?");
                if ($stmt->execute([$newStatus, $qrId])) {
                    logActivity('qr_toggled', "QR code $qrId status changed to " . ($newStatus ? 'active' : 'inactive'));
                    $message = 'QR code status updated!';
                } else {
                    $error = 'Failed to update QR code.';
                }
            }
        } elseif ($postAction === 'delete_qr') {
            $qrId = intval($_POST['qr_id'] ?? 0);
            
            if ($qrId > 0) {
                $stmt = $db->prepare("DELETE FROM qr_codes WHERE id = ?");
                if ($stmt->execute([$qrId])) {
                    logActivity('qr_deleted', "Deleted QR code ID: $qrId");
                    $message = 'QR code deleted!';
                } else {
                    $error = 'Failed to delete QR code.';
                }
            }
        }
    }
}

// Get QR codes
$typeFilter = $_GET['type'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = DEFAULT_PAGE_SIZE;
$offset = ($page - 1) * $perPage;

$whereConditions = ["1=1"];
$params = [];

if ($typeFilter && in_array($typeFilter, ['time_in', 'time_out'])) {
    $whereConditions[] = "type = ?";
    $params[] = $typeFilter;
}

if ($statusFilter !== '' && in_array($statusFilter, ['0', '1'])) {
    $whereConditions[] = "is_active = ?";
    $params[] = $statusFilter;
}

$whereClause = implode(' AND ', $whereConditions);

// Total count
$stmt = $db->prepare("SELECT COUNT(*) as total FROM qr_codes WHERE $whereClause");
$stmt->execute($params);
$totalCodes = $stmt->fetch()['total'];
$totalPages = ceil($totalCodes / $perPage);

// Get QR codes
$stmt = $db->prepare("
    SELECT q.*, u.first_name, u.last_name 
    FROM qr_codes q
    LEFT JOIN users u ON q.created_by = u.id
    WHERE $whereClause
    ORDER BY q.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$qrCodes = $stmt->fetchAll();

// Stats
$stmt = $db->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN type = 'time_in' THEN 1 ELSE 0 END) as time_in_count,
        SUM(CASE WHEN type = 'time_out' THEN 1 ELSE 0 END) as time_out_count,
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count
    FROM qr_codes
");
$stats = $stmt->fetch();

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
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
</head>
<body>
    <?php include __DIR__ . '/../../includes/navbar.php'; ?>
    
    <main class="main-content" style="min-height: calc(100vh - 76px);">
        <div class="container-fluid py-4">
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">QR Codes Management</h1>
                    <p class="text-muted mb-0">Generate and manage QR codes for attendance scanning</p>
                </div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#generateQRModal">
                    <i class="bi bi-plus-circle me-1"></i>Generate QR Codes
                </button>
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
            
            <!-- Stats Cards -->
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="stat-card primary">
                        <div class="stat-label">Total QR Codes</div>
                        <div class="stat-value"><?php echo $stats['total']; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card info">
                        <div class="stat-label">Time In Codes</div>
                        <div class="stat-value"><?php echo $stats['time_in_count']; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card success">
                        <div class="stat-label">Time Out Codes</div>
                        <div class="stat-value"><?php echo $stats['time_out_count']; ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card warning">
                        <div class="stat-label">Active Codes</div>
                        <div class="stat-value"><?php echo $stats['active_count']; ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <select class="form-select" name="type">
                                <option value="">All Types</option>
                                <option value="time_in" <?php echo $typeFilter === 'time_in' ? 'selected' : ''; ?>>Time In</option>
                                <option value="time_out" <?php echo $typeFilter === 'time_out' ? 'selected' : ''; ?>>Time Out</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" name="status">
                                <option value="">All Status</option>
                                <option value="1" <?php echo $statusFilter === '1' ? 'selected' : ''; ?>>Active</option>
                                <option value="0" <?php echo $statusFilter === '0' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel me-1"></i>Filter</button>
                        </div>
                        <div class="col-md-3 text-md-end">
                            <a href="?" class="btn btn-outline-secondary"><i class="bi bi-x-circle me-1"></i>Clear</a>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- QR Codes Table -->
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>QR Code</th>
                                    <th>Type</th>
                                    <th>Code Preview</th>
                                    <th>Status</th>
                                    <th>Expires</th>
                                    <th>Created By</th>
                                    <th>Created</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($qrCodes): ?>
                                    <?php foreach ($qrCodes as $qr): ?>
                                        <tr>
                                            <td>
                                                <code class="small"><?php echo substr($qr['code'], 0, 16); ?>...</code>
                                                <button class="btn btn-sm btn-outline-secondary ms-2 copy-code" data-code="<?php echo $qr['code']; ?>" title="Copy Code">
                                                    <i class="bi bi-clipboard"></i>
                                                </button>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $qr['type'] === 'time_in' ? 'primary' : 'success'; ?>">
                                                    <i class="bi bi-<?php echo $qr['type'] === 'time_in' ? 'box-arrow-in-right' : 'box-arrow-right'; ?> me-1"></i>
                                                    <?php echo ucfirst(str_replace('_', ' ', $qr['type'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div id="qr-preview-<?php echo $qr['id']; ?>" class="d-inline-block"></div>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $qr['is_active'] ? 'success' : 'secondary'; ?>">
                                                    <?php echo $qr['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($qr['expires_at']): ?>
                                                    <small><?php echo date('M d, Y H:i', strtotime($qr['expires_at'])); ?></small>
                                                    <?php if (new DateTime($qr['expires_at']) < new DateTime()): ?>
                                                        <span class="badge bg-danger ms-1">Expired</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">Never</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars(($qr['first_name'] ?? '') . ' ' . ($qr['last_name'] ?? '')); ?></small>
                                            </td>
                                            <td><small><?php echo date('M d, Y H:i', strtotime($qr['created_at'])); ?></small></td>
                                            <td class="text-end">
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-primary show-qr-modal" 
                                                            data-qr-code="<?php echo $qr['code']; ?>"
                                                            data-qr-type="<?php echo $qr['type']; ?>"
                                                            data-qr-id="<?php echo $qr['id']; ?>"
                                                            title="View Full QR">
                                                        <i class="bi bi-qr-code"></i>
                                                    </button>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Toggle QR code status?');">
                                                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                                        <input type="hidden" name="form_action" value="toggle_qr">
                                                        <input type="hidden" name="qr_id" value="<?php echo $qr['id']; ?>">
                                                        <input type="hidden" name="new_status" value="<?php echo $qr['is_active'] ? 0 : 1; ?>">
                                                        <button type="submit" class="btn btn-outline-<?php echo $qr['is_active'] ? 'warning' : 'success'; ?>" title="<?php echo $qr['is_active'] ? 'Deactivate' : 'Activate'; ?>">
                                                            <i class="bi bi-<?php echo $qr['is_active'] ? 'toggle-off' : 'toggle-on'; ?>"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this QR code?');">
                                                        <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                                        <input type="hidden" name="form_action" value="delete_qr">
                                                        <input type="hidden" name="qr_id" value="<?php echo $qr['id']; ?>">
                                                        <button type="submit" class="btn btn-outline-danger" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-5">
                                            <div class="empty-state">
                                                <i class="bi bi-qr-code"></i>
                                                <h5>No QR codes found</h5>
                                                <p class="text-muted">Generate your first QR code to get started.</p>
                                                <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#generateQRModal">
                                                    <i class="bi bi-plus-circle me-1"></i>Generate QR Codes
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
                        <nav aria-label="QR codes pagination" class="px-3 py-3">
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
    
    <!-- Generate QR Modal -->
    <div class="modal fade" id="generateQRModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                    <input type="hidden" name="form_action" value="generate_qr">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i>Generate QR Codes</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">QR Code Type <span class="text-danger">*</span></label>
                            <select class="form-select" name="qr_type" required>
                                <option value="time_in">Time In</option>
                                <option value="time_out">Time Out</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Number of Codes</label>
                            <input type="number" class="form-control" name="qr_count" value="1" min="1" max="50">
                            <div class="form-text">Generate multiple unique codes at once (max 50)</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Expiry (Hours)</label>
                            <input type="number" class="form-control" name="expiry_hours" value="<?php echo QR_CODE_EXPIRY_HOURS; ?>" min="1" max="168">
                            <div class="form-text">Leave empty or set to 0 for no expiry</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-qr-code me-1"></i>Generate</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- View QR Modal -->
    <div class="modal fade" id="viewQRModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-qr-code me-2"></i>QR Code Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <div id="qrModalCode" class="mb-3"></div>
                    <div class="text-muted small">
                        Type: <span id="qrModalType"></span><br>
                        Code: <code id="qrModalCodeText"></code>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" onclick="printQR()">
                        <i class="bi bi-printer me-1"></i>Print
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <script>
    // Generate QR code previews
    document.addEventListener('DOMContentLoaded', function() {
        // Small previews in table
        document.querySelectorAll('[id^="qr-preview-"]').forEach(el => {
            const qrId = el.id.replace('qr-preview-', '');
            const row = el.closest('tr');
            const code = row.querySelector('code').textContent.replace('...', '');
            // We need the full code - get from copy button
            const copyBtn = row.querySelector('.copy-code');
            if (copyBtn) {
                new QRCode(el, {
                    text: copyBtn.dataset.code,
                    width: 60,
                    height: 60,
                    colorDark: '#2563eb',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.L
                });
            }
        });
        
        // Copy code to clipboard
        document.querySelectorAll('.copy-code').forEach(btn => {
            btn.addEventListener('click', function() {
                navigator.clipboard.writeText(this.dataset.code).then(() => {
                    APP.toast('QR code copied to clipboard!', 'success');
                });
            });
        });
        
        // Show QR modal
        document.querySelectorAll('.show-qr-modal').forEach(btn => {
            btn.addEventListener('click', function() {
                const code = this.dataset.qrCode;
                const type = this.dataset.qrType;
                const qrId = this.dataset.qrId;
                
                document.getElementById('qrModalType').textContent = type === 'time_in' ? 'Time In' : 'Time Out';
                document.getElementById('qrModalCodeText').textContent = code;
                
                // Generate large QR
                const container = document.getElementById('qrModalCode');
                container.innerHTML = '';
                new QRCode(container, {
                    text: code,
                    width: 256,
                    height: 256,
                    colorDark: '#2563eb',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
                
                new bootstrap.Modal(document.getElementById('viewQRModal')).show();
            });
        });
    });
    
    function printQR() {
        const printWindow = window.open('', '_blank');
        const qrContainer = document.getElementById('qrModalCode').innerHTML;
        const type = document.getElementById('qrModalType').textContent;
        const code = document.getElementById('qrModalCodeText').textContent;
        
        printWindow.document.write(`
            <html>
            <head>
                <title>QR Code - ${type}</title>
                <style>
                    body { font-family: Arial, sans-serif; text-align: center; padding: 20px; }
                    .qr-container { margin: 20px auto; }
                    code { background: #f4f4f4; padding: 5px 10px; border-radius: 4px; }
                    @media print { .no-print { display: none; } }
                </style>
            </head>
            <body>
                <h2>${type} QR Code</h2>
                <div class="qr-container">${qrContainer}</div>
                <p><strong>Code:</strong> <code>${code}</code></p>
                <button class="no-print" onclick="window.print()">Print</button>
                <script>window.onload = function() { window.print(); }</script>
            </body>
            </html>
        `);
        printWindow.document.close();
    }
    </script>
</body>
</html>
