<?php
/**
 * Bulk Student Import (CSV) - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Bulk Student Import';

$message = '';
$error = '';
$imported = 0;
$skipped = 0;
$rowErrors = [];

// Sample CSV download
if (($_GET['download'] ?? '') === 'sample') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="students_import_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['student_id', 'first_name', 'last_name', 'middle_name', 'email', 'phone', 'required_hours']);
    fputcsv($out, ['2023-0006', 'Jose', 'Rizal', 'Mercado', 'jose.rizal@student.edu', '09612345678', '300']);
    fputcsv($out, ['2023-0007', 'Maria', 'Clara', '', 'maria.clara@student.edu', '', '300']);
    fclose($out);
    exit;
}

// Handle import
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } elseif (($_POST['form_action'] ?? '') === 'import_csv') {
        $defaultPassword = $_POST['default_password'] ?? 'student123';
        $defaultHours = floatval($_POST['default_hours'] ?? getSetting('default_required_hours', 300));

        if (strlen($defaultPassword) < 8) {
            $error = 'Default password must be at least 8 characters.';
        } elseif (!isset($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = 'Please choose a valid CSV file to upload.';
        } elseif (strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $error = 'Only .csv files are allowed.';
        } elseif (($_FILES['csv_file']['size'] ?? 0) > 2 * 1024 * 1024) {
            $error = 'File is too large (max 2MB).';
        } else {
            $fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
            if ($fh === false) {
                $error = 'Could not read the uploaded file.';
            } else {
                $header = fgetcsv($fh);
                $header = $header ? array_map(fn($h) => strtolower(trim($h)), $header) : [];
                $required = ['student_id', 'first_name', 'last_name'];
                $missing = array_diff($required, $header);
                $col = array_flip($header);

                if ($missing) {
                    $error = 'CSV header is missing required column(s): ' . implode(', ', $missing) . '.';
                } else {
                    $hashed = password_hash($defaultPassword, PASSWORD_HASH_ALGO, ['cost' => PASSWORD_HASH_COST]);
                    $checkStmt = $db->prepare("SELECT id FROM users WHERE student_id = ?");
                    $insStmt = $db->prepare("INSERT INTO users (student_id, password, first_name, last_name, middle_name, email, phone, role, status, required_hours, password_changed) VALUES (?, ?, ?, ?, ?, ?, ?, 'student', 'active', ?, 0)");

                    $line = 1;
                    while (($row = fgetcsv($fh)) !== false) {
                        $line++;
                        if (count(array_filter($row)) === 0) {
                            continue; // blank line
                        }
                        $get = fn($key) => sanitize(trim($row[$col[$key]] ?? ''));
                        $sid = $get('student_id');
                        $fn = $get('first_name');
                        $ln = $get('last_name');
                        $mn = isset($col['middle_name']) ? $get('middle_name') : '';
                        $email = isset($col['email']) ? $get('email') : '';
                        $phone = isset($col['phone']) ? $get('phone') : '';
                        $hours = isset($col['required_hours']) && trim($row[$col['required_hours']] ?? '') !== ''
                            ? floatval($row[$col['required_hours']]) : $defaultHours;

                        if (!$sid || !$fn || !$ln) {
                            $rowErrors[] = "Line $line: student_id, first_name, and last_name are required.";
                            $skipped++;
                            continue;
                        }
                        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $rowErrors[] = "Line $line ($sid): invalid email '$email'.";
                            $skipped++;
                            continue;
                        }
                        $checkStmt->execute([$sid]);
                        if ($checkStmt->fetch()) {
                            $rowErrors[] = "Line $line ($sid): student ID already exists.";
                            $skipped++;
                            continue;
                        }
                        if ($insStmt->execute([$sid, $hashed, $fn, $ln, $mn, $email, $phone, $hours])) {
                            $imported++;
                            logActivity('student_imported', "Bulk imported student: $sid", $db->lastInsertId());
                        } else {
                            $rowErrors[] = "Line $line ($sid): database insert failed.";
                            $skipped++;
                        }
                    }
                    $message = "Import complete: $imported student(s) added, $skipped skipped.";
                }
                fclose($fh);
            }
        }
    }
}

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
                    <h1 class="h3 fw-bold mb-0">Bulk Student Import</h1>
                    <p class="text-muted mb-0">Import multiple student accounts from a CSV file</p>
                </div>
                <a href="<?php echo BASE_URL; ?>modules/admin/students.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Back to Students
                </a>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($rowErrors): ?>
                <div class="alert alert-warning">
                    <strong><i class="bi bi-exclamation-circle me-1"></i>Skipped rows:</strong>
                    <ul class="mb-0 mt-2">
                        <?php foreach ($rowErrors as $re): ?>
                            <li><?php echo htmlspecialchars($re); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="row g-4">
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-upload me-2"></i>Upload CSV</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="form_action" value="import_csv">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label">CSV File <span class="text-danger">*</span></label>
                                        <input type="file" class="form-control" name="csv_file" accept=".csv" required>
                                        <div class="form-text">Max 2MB. First row must be the header.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Default Password <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="default_password" value="student123" minlength="8" required>
                                        <div class="form-text">Students must change this on first login.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Default Required Hours</label>
                                        <input type="number" class="form-control" name="default_hours" value="<?php echo htmlspecialchars(getSetting('default_required_hours', 300)); ?>" min="1" step="0.5">
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-3">
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-1"></i>Import Students</button>
                                    <a href="?download=sample" class="btn btn-outline-info"><i class="bi bi-download me-1"></i>Download Sample CSV</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>CSV Format</h5>
                        </div>
                        <div class="card-body">
                            <p class="mb-2">Required header columns:</p>
                            <code class="d-block mb-3">student_id, first_name, last_name</code>
                            <p class="mb-2">Optional columns:</p>
                            <code class="d-block mb-3">middle_name, email, phone, required_hours</code>
                            <ul class="mb-0 small text-muted">
                                <li>Duplicate student IDs are skipped and reported.</li>
                                <li>Invalid emails are skipped and reported.</li>
                                <li>Blank lines are ignored.</li>
                            </ul>
                            <pre class="bg-light p-2 mt-3 mb-0 small">student_id,first_name,last_name,middle_name,email,phone,required_hours
2023-0006,Jose,Rizal,Mercado,jose@student.edu,09612345678,300</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
