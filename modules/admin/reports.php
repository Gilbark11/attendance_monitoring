<?php
/**
 * Reports - Admin
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('admin');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Reports';

$reportType = $_GET['type'] ?? 'summary';
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo = $_GET['date_to'] ?? date('Y-m-t');
$studentId = intval($_GET['student_id'] ?? 0);
$export = isset($_GET['export']);
$exportFormat = $_GET['format'] ?? 'csv';

// Get students for filter
$stmt = $db->query("SELECT id, student_id, first_name, last_name FROM users WHERE role = 'student' AND status = 'active' ORDER BY first_name");
$students = $stmt->fetchAll();

$reportData = [];
$reportTitle = '';

// Generate report based on type
switch ($reportType) {
    case 'summary':
        $reportTitle = 'Attendance Summary Report';
        
        $whereConditions = ["a.date BETWEEN ? AND ?"];
        $params = [$dateFrom, $dateTo];
        
        if ($studentId > 0) {
            $whereConditions[] = "a.student_id = ?";
            $params[] = $studentId;
        }
        
        $whereClause = implode(' AND ', $whereConditions);
        
        $stmt = $db->prepare("
            SELECT 
                `u`.`id`, `u`.`student_id`, `u`.`first_name`, `u`.`last_name`, `u`.`required_hours`,
                COUNT(`a`.`id`) as `total_days`,
                SUM(CASE WHEN `a`.`time_in` IS NOT NULL AND `a`.`time_out` IS NOT NULL THEN 1 ELSE 0 END) as `completed_days`,
                SUM(CASE WHEN `a`.`time_in` IS NOT NULL AND `a`.`time_out` IS NULL THEN 1 ELSE 0 END) as `incomplete_days`,
                SUM(CASE WHEN `a`.`time_in` IS NULL AND `a`.`time_out` IS NULL AND COALESCE(`a`.`status`, '') <> 'excused' THEN 1 ELSE 0 END) as `absent_days`,
                SUM(CASE WHEN `a`.`status` = 'excused' THEN 1 ELSE 0 END) as `excused_days`,
                SUM(CASE WHEN `a`.`status` = 'late' THEN 1 ELSE 0 END) as `late_days`,
                SUM(CASE WHEN `a`.`status` = 'early_leave' THEN 1 ELSE 0 END) as `early_leave_days`,
                COALESCE(SUM(`a`.`rendered_hours`), 0) as `total_hours`
            FROM `users` `u`
            LEFT JOIN `attendance` `a` ON `a`.`student_id` = `u`.`id` AND `a`.`date` BETWEEN ? AND ?
            WHERE `u`.`role` = 'student' AND `u`.`status` = 'active'
            " . ($studentId > 0 ? "AND `u`.`id` = ?" : "") . "
            GROUP BY `u`.`id`
            ORDER BY `u`.`last_name`, `u`.`first_name`
        ");
        
        $execParams = [$dateFrom, $dateTo];
        if ($studentId > 0) $execParams[] = $studentId;
        $stmt->execute($execParams);
        $reportData = $stmt->fetchAll();
        break;
        
    case 'daily':
        $reportTitle = 'Daily Attendance Report';
        
        $stmt = $db->prepare("
            SELECT 
                `a`.`date` as `date`,
                COUNT(*) as `total_records`,
                SUM(CASE WHEN `a`.`time_in` IS NOT NULL AND `a`.`time_out` IS NOT NULL THEN 1 ELSE 0 END) as `completed`,
                SUM(CASE WHEN `a`.`time_in` IS NOT NULL AND `a`.`time_out` IS NULL THEN 1 ELSE 0 END) as `incomplete`,
                SUM(CASE WHEN `a`.`time_in` IS NULL AND `a`.`time_out` IS NULL AND COALESCE(`a`.`status`, '') <> 'excused' THEN 1 ELSE 0 END) as `absent`,
                SUM(CASE WHEN `a`.`status` = 'excused' THEN 1 ELSE 0 END) as `excused`,
                SUM(CASE WHEN `a`.`status` = 'late' THEN 1 ELSE 0 END) as `late`,
                SUM(CASE WHEN `a`.`status` = 'early_leave' THEN 1 ELSE 0 END) as `early_leave`,
                COALESCE(SUM(`a`.`rendered_hours`), 0) as `total_hours`
            FROM `attendance` `a`
            JOIN `users` `u` ON `a`.`student_id` = `u`.`id`
            WHERE `a`.`date` BETWEEN ? AND ? AND `u`.`role` = 'student' AND `u`.`status` = 'active'
            GROUP BY `a`.`date`
            ORDER BY `a`.`date` DESC
        ");
        $stmt->execute([$dateFrom, $dateTo]);
        $reportData = $stmt->fetchAll();
        break;
        
    case 'student':
        $reportTitle = 'Individual Student Report';
        
        if ($studentId > 0) {
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND role = 'student'");
            $stmt->execute([$studentId]);
            $student = $stmt->fetch();
            
            if ($student) {
                $stmt = $db->prepare("
                    SELECT * FROM `attendance` 
                    WHERE `student_id` = ? AND `date` BETWEEN ? AND ?
                    ORDER BY `date` DESC
                ");
                $stmt->execute([$studentId, $dateFrom, $dateTo]);
                $reportData = ['student' => $student, 'attendance' => $stmt->fetchAll()];
            }
        }
        break;
        
    case 'hours':
        $reportTitle = 'Hours Rendered Report';
        
        $stmt = $db->prepare("
            SELECT 
                `u`.`id`, `u`.`student_id`, `u`.`first_name`, `u`.`last_name`, `u`.`required_hours`,
                COALESCE(SUM(`a`.`rendered_hours`), 0) as `total_hours`,
                COUNT(CASE WHEN `a`.`time_in` IS NOT NULL AND `a`.`time_out` IS NOT NULL THEN 1 END) as `completed_sessions`,
                COUNT(CASE WHEN `a`.`time_in` IS NOT NULL AND `a`.`time_out` IS NULL THEN 1 END) as `incomplete_sessions`
            FROM `users` `u`
            LEFT JOIN `attendance` `a` ON `a`.`student_id` = `u`.`id` AND `a`.`date` BETWEEN ? AND ?
            WHERE `u`.`role` = 'student' AND `u`.`status` = 'active'
            " . ($studentId > 0 ? "AND `u`.`id` = ?" : "") . "
            GROUP BY `u`.`id`
            ORDER BY `total_hours` DESC
        ");
        
        $execParams = [$dateFrom, $dateTo];
        if ($studentId > 0) $execParams[] = $studentId;
        $stmt->execute($execParams);
        $reportData = $stmt->fetchAll();
        break;
}

// Handle CSV export
if ($export) {
    if ($exportFormat === 'pdf') {
        // PDF Export using TCPDF or similar - for now generate HTML that can be printed to PDF
        header('Content-Type: text/html; charset=utf-8');
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . htmlspecialchars($reportTitle) . '</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            h1 { color: #4f46e5; border-bottom: 2px solid #4f46e5; padding-bottom: 10px; }
            .meta { color: #666; margin-bottom: 20px; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; font-size: 11px; }
            th { background: #4f46e5; color: white; }
            tr:nth-child(even) { background: #f9f9f9; }
            .badge { padding: 2px 6px; border-radius: 3px; font-size: 10px; }
            .bg-success { background: #059669; color: white; }
            .bg-danger { background: #dc2626; color: white; }
            .bg-warning { background: #d97706; color: white; }
            .bg-info { background: #0284c7; color: white; }
            .bg-secondary { background: #64748b; color: white; }
            .badge-status-excused { background: #7c3aed; color: white; }
            .progress { height: 6px; background: #e2e8f0; border-radius: 3px; overflow: hidden; }
            .progress-bar { height: 100%; }
            @media print { body { margin: 0; } .no-print { display: none; } }
        </style></head><body>
        <div class="no-print" style="text-align:center; margin-bottom:20px; padding:10px; background:#f1f5f9; border-radius:4px;">
            <button onclick="window.print()" style="padding:10px 20px; background:#4f46e5; color:white; border:none; border-radius:4px; cursor:pointer;">Print / Save as PDF</button>
        </div>
        <h1>' . htmlspecialchars($reportTitle) . '</h1>
        <div class="meta">Generated: ' . date('M d, Y h:i A') . ' | Period: ' . date('M d, Y', strtotime($dateFrom)) . ' - ' . date('M d, Y', strtotime($dateTo)) . ($studentId > 0 ? ' | Student Filter Applied' : '') . '</div>';
        
        if ($reportType === 'summary') {
            $html .= '<table><thead><tr><th>Student ID</th><th>Name</th><th>Required Hrs</th><th>Total Days</th><th>Completed</th><th>Incomplete</th><th>Absent</th><th>Excused</th><th>Late</th><th>Early Leave</th><th>Total Hours</th><th>Progress</th></tr></thead><tbody>';
            foreach ($reportData as $row) {
                $progress = $row['required_hours'] > 0 ? round(($row['total_hours'] / $row['required_hours']) * 100, 1) : 0;
                $progressClass = $progress >= 100 ? 'bg-success' : ($progress >= 75 ? 'bg-primary' : ($progress >= 50 ? 'bg-warning' : 'bg-danger'));
                $html .= '<tr><td>' . htmlspecialchars($row['student_id']) . '</td><td>' . htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) . '</td><td>' . number_format($row['required_hours'], 1) . '</td><td>' . $row['total_days'] . '</td><td><span class="badge bg-success">' . $row['completed_days'] . '</span></td><td><span class="badge bg-warning">' . $row['incomplete_days'] . '</span></td><td><span class="badge bg-danger">' . $row['absent_days'] . '</span></td><td><span class="badge badge-status-excused">' . $row['excused_days'] . '</span></td><td><span class="badge bg-info">' . $row['late_days'] . '</span></td><td><span class="badge bg-secondary">' . $row['early_leave_days'] . '</span></td><td>' . number_format($row['total_hours'], 1) . '</td><td><div class="progress"><div class="progress-bar ' . $progressClass . '" style="width: ' . min(100, $progress) . '%"></div></div> ' . $progress . '%</td></tr>';
            }
            $html .= '</tbody></table>';
        } elseif ($reportType === 'daily') {
            $html .= '<table><thead><tr><th>Date</th><th>Total Records</th><th>Completed</th><th>Incomplete</th><th>Absent</th><th>Excused</th><th>Late</th><th>Early Leave</th><th>Total Hours</th></tr></thead><tbody>';
            foreach ($reportData as $row) {
                $html .= '<tr><td>' . date('M d, Y', strtotime($row['date'])) . '</td><td>' . $row['total_records'] . '</td><td><span class="badge bg-success">' . $row['completed'] . '</span></td><td><span class="badge bg-warning">' . $row['incomplete'] . '</span></td><td><span class="badge bg-danger">' . $row['absent'] . '</span></td><td><span class="badge badge-status-excused">' . $row['excused'] . '</span></td><td><span class="badge bg-info">' . $row['late'] . '</span></td><td><span class="badge bg-secondary">' . $row['early_leave'] . '</span></td><td>' . number_format($row['total_hours'], 1) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } elseif ($reportType === 'hours') {
            $html .= '<table><thead><tr><th>Student ID</th><th>Name</th><th>Required Hrs</th><th>Total Hrs</th><th>Remaining Hrs</th><th>Progress</th><th>Completed Sessions</th><th>Incomplete Sessions</th></tr></thead><tbody>';
            foreach ($reportData as $row) {
                $remaining = max(0, $row['required_hours'] - $row['total_hours']);
                $progress = $row['required_hours'] > 0 ? round(($row['total_hours'] / $row['required_hours']) * 100, 1) : 0;
                $progressClass = $progress >= 100 ? 'bg-success' : ($progress >= 75 ? 'bg-primary' : ($progress >= 50 ? 'bg-warning' : 'bg-danger'));
                $html .= '<tr><td>' . htmlspecialchars($row['student_id']) . '</td><td>' . htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) . '</td><td>' . number_format($row['required_hours'], 1) . '</td><td>' . number_format($row['total_hours'], 1) . '</td><td class="' . ($remaining <= 0 ? 'text-success' : 'text-danger') . '">' . number_format($remaining, 1) . '</td><td><div class="progress"><div class="progress-bar ' . $progressClass . '" style="width: ' . min(100, $progress) . '%"></div></div> ' . $progress . '%</td><td>' . $row['completed_sessions'] . '</td><td>' . $row['incomplete_sessions'] . '</td></tr>';
            }
            $html .= '</tbody></table>';
        }
        
        $html .= '</body></html>';
        echo $html;
        exit;
    }
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $reportType . '_report_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    if ($reportType === 'summary') {
        fputcsv($output, ['Student ID', 'Name', 'Required Hours', 'Total Days', 'Completed', 'Incomplete', 'Absent', 'Excused', 'Late', 'Early Leave', 'Total Hours', 'Progress %']);
        foreach ($reportData as $row) {
            $progress = $row['required_hours'] > 0 ? round(($row['total_hours'] / $row['required_hours']) * 100, 1) : 0;
            fputcsv($output, [
                $row['student_id'],
                $row['first_name'] . ' ' . $row['last_name'],
                $row['required_hours'],
                $row['total_days'],
                $row['completed_days'],
                $row['incomplete_days'],
                $row['absent_days'],
                $row['excused_days'],
                $row['late_days'],
                $row['early_leave_days'],
                $row['total_hours'],
                $progress . '%'
            ]);
        }
        } elseif ($reportType === 'daily') {
        fputcsv($output, ['Date', 'Total Records', 'Completed', 'Incomplete', 'Absent', 'Excused', 'Late', 'Early Leave', 'Total Hours']);
        foreach ($reportData as $row) {
            fputcsv($output, [
                $row['date'],
                $row['total_records'],
                $row['completed'],
                $row['incomplete'],
                $row['absent'],
                $row['excused'],
                $row['late'],
                $row['early_leave'],
                $row['total_hours']
            ]);
        }
    } elseif ($reportType === 'hours') {
        fputcsv($output, ['Student ID', 'Name', 'Required Hours', 'Total Hours', 'Remaining Hours', 'Progress %', 'Completed Sessions', 'Incomplete Sessions']);
        foreach ($reportData as $row) {
            $remaining = max(0, $row['required_hours'] - $row['total_hours']);
            $progress = $row['required_hours'] > 0 ? round(($row['total_hours'] / $row['required_hours']) * 100, 1) : 0;
            fputcsv($output, [
                $row['student_id'],
                $row['first_name'] . ' ' . $row['last_name'],
                $row['required_hours'],
                $row['total_hours'],
                $remaining,
                $progress . '%',
                $row['completed_sessions'],
                $row['incomplete_sessions']
            ]);
        }
    }
    
    fclose($output);
    exit;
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
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-0">Reports</h1>
                    <p class="text-muted mb-0">Generate and export attendance reports</p>
                </div>
            </div>
            
            <!-- Report Type Tabs -->
            <ul class="nav nav-tabs mb-4" id="reportTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $reportType === 'summary' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#summary" type="button">
                        <i class="bi bi-bar-chart me-1"></i>Summary
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $reportType === 'daily' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#daily" type="button">
                        <i class="bi bi-calendar-day me-1"></i>Daily
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $reportType === 'hours' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#hours" type="button">
                        <i class="bi bi-clock-history me-1"></i>Hours
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $reportType === 'student' ? 'active' : ''; ?>" data-bs-toggle="tab" data-bs-target="#student" type="button">
                        <i class="bi bi-person me-1"></i>Individual
                    </button>
                </li>
            </ul>
            
            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <input type="hidden" name="type" value="<?php echo $reportType; ?>">
                        <div class="col-md-3">
                            <label class="form-label">Date From</label>
                            <input type="date" class="form-control" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Date To</label>
                            <input type="date" class="form-control" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Student</label>
                            <select class="form-select" name="student_id">
                                <option value="">All Students</option>
                                <?php foreach ($students as $s): ?>
                                    <option value="<?php echo $s['id']; ?>" <?php echo $studentId === $s['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($s['student_id'] . ' - ' . $s['first_name'] . ' ' . $s['last_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i>Generate</button>
                                <div class="btn-group">
                                    <a href="?type=<?php echo $reportType; ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?><?php echo $studentId ? '&student_id=' . $studentId : ''; ?>&export=1&format=csv" class="btn btn-success" title="Download CSV">
                                        <i class="bi bi-file-earmark-spreadsheet"></i>
                                    </a>
                                    <a href="?type=<?php echo $reportType; ?>&date_from=<?php echo $dateFrom; ?>&date_to=<?php echo $dateTo; ?><?php echo $studentId ? '&student_id=' . $studentId : ''; ?>&export=1&format=pdf" class="btn btn-outline-success" title="Open Printable PDF">
                                        <i class="bi bi-file-earmark-pdf"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Report Content -->
            <div class="tab-content">
                <!-- Summary Report -->
                <div class="tab-pane fade <?php echo $reportType === 'summary' ? 'show active' : ''; ?>" id="summary" role="tabpanel">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-bar-chart me-2"></i><?php echo $reportTitle; ?></h5>
                            <small class="text-muted"><?php echo date('M d, Y', strtotime($dateFrom)); ?> - <?php echo date('M d, Y', strtotime($dateTo)); ?></small>
                        </div>
                        <div class="card-body p-0">
                            <?php if ($reportData && $reportType === 'summary'): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Student</th>
                                                <th>Required Hrs</th>
                                                <th>Total Days</th>
                                                <th>Present</th>
                                                <th>Incomplete</th>
                                                <th>Absent</th>
                                                <th>Excused</th>
                                                <th>Late</th>
                                                <th>Early Leave</th>
                                                <th>Total Hours</th>
                                                <th>Progress</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reportData as $row): 
                                                $progress = $row['required_hours'] > 0 ? round(($row['total_hours'] / $row['required_hours']) * 100) : 0;
                                                $progressClass = $progress >= 100 ? 'bg-success' : ($progress >= 75 ? 'bg-primary' : ($progress >= 50 ? 'bg-warning' : 'bg-danger'));
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($row['student_id']); ?></small>
                                                    </td>
                                                    <td><?php echo number_format($row['required_hours'], 1); ?></td>
                                                    <td><?php echo $row['total_days']; ?></td>
                                                    <td><span class="badge bg-success"><?php echo $row['completed_days']; ?></span></td>
                                                    <td><span class="badge bg-warning"><?php echo $row['incomplete_days']; ?></span></td>
                                                    <td><span class="badge bg-danger"><?php echo $row['absent_days']; ?></span></td>
                                                    <td><span class="badge badge-status-excused"><?php echo $row['excused_days']; ?></span></td>
                                                    <td><span class="badge bg-info"><?php echo $row['late_days']; ?></span></td>
                                                    <td><span class="badge bg-secondary"><?php echo $row['early_leave_days']; ?></span></td>
                                                    <td><?php echo number_format($row['total_hours'], 1); ?></td>
                                                    <td>
                                                        <div class="progress" style="height: 8px; width: 100px;">
                                                            <div class="progress-bar <?php echo $progressClass; ?>" style="width: <?php echo min(100, $progress); ?>%"></div>
                                                        </div>
                                                        <small><?php echo $progress; ?>%</small>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="empty-state">
                                        <i class="bi bi-bar-chart"></i>
                                        <h5>No data available</h5>
                                        <p class="text-muted">Adjust your filters to generate a report.</p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Daily Report -->
                <div class="tab-pane fade <?php echo $reportType === 'daily' ? 'show active' : ''; ?>" id="daily" role="tabpanel">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-calendar-day me-2"></i><?php echo $reportTitle; ?></h5>
                            <small class="text-muted"><?php echo date('M d, Y', strtotime($dateFrom)); ?> - <?php echo date('M d, Y', strtotime($dateTo)); ?></small>
                        </div>
                        <div class="card-body p-0">
                            <?php if ($reportData && $reportType === 'daily'): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                             <tr>
                                                 <th>Date</th>
                                                 <th>Total Records</th>
                                                 <th>Completed</th>
                                                 <th>Incomplete</th>
                                                 <th>Absent</th>
                                                 <th>Excused</th>
                                                 <th>Late</th>
                                                 <th>Early Leave</th>
                                                 <th>Total Hours</th>
                                             </tr>
                                         </thead>
                                         <tbody>
                                             <?php foreach ($reportData as $row): ?>
                                                 <tr>
                                                     <td><?php echo date('M d, Y', strtotime($row['date'])); ?></td>
                                                     <td><?php echo $row['total_records']; ?></td>
                                                     <td><span class="badge bg-success"><?php echo $row['completed']; ?></span></td>
                                                     <td><span class="badge bg-warning"><?php echo $row['incomplete']; ?></span></td>
                                                     <td><span class="badge bg-danger"><?php echo $row['absent']; ?></span></td>
                                                     <td><span class="badge badge-status-excused"><?php echo $row['excused']; ?></span></td>
                                                     <td><span class="badge bg-info"><?php echo $row['late']; ?></span></td>
                                                     <td><span class="badge bg-secondary"><?php echo $row['early_leave']; ?></span></td>
                                                     <td><?php echo number_format($row['total_hours'], 1); ?></td>
                                                 </tr>
                                             <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="empty-state">
                                        <i class="bi bi-calendar-day"></i>
                                        <h5>No daily records</h5>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Hours Report -->
                <div class="tab-pane fade <?php echo $reportType === 'hours' ? 'show active' : ''; ?>" id="hours" role="tabpanel">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i><?php echo $reportTitle; ?></h5>
                            <small class="text-muted"><?php echo date('M d, Y', strtotime($dateFrom)); ?> - <?php echo date('M d, Y', strtotime($dateTo)); ?></small>
                        </div>
                        <div class="card-body p-0">
                            <?php if ($reportData && $reportType === 'hours'): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Student</th>
                                                <th>Required Hrs</th>
                                                <th>Rendered Hrs</th>
                                                <th>Remaining Hrs</th>
                                                <th>Progress</th>
                                                <th>Completed</th>
                                                <th>Incomplete</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reportData as $row): 
                                                $remaining = max(0, $row['required_hours'] - $row['total_hours']);
                                                $progress = $row['required_hours'] > 0 ? round(($row['total_hours'] / $row['required_hours']) * 100) : 0;
                                                $progressClass = $progress >= 100 ? 'bg-success' : ($progress >= 75 ? 'bg-primary' : ($progress >= 50 ? 'bg-warning' : 'bg-danger'));
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($row['student_id']); ?></small>
                                                    </td>
                                                    <td><?php echo number_format($row['required_hours'], 1); ?></td>
                                                    <td><?php echo number_format($row['total_hours'], 1); ?></td>
                                                    <td class="<?php echo $remaining <= 0 ? 'text-success fw-bold' : 'text-danger'; ?>">
                                                        <?php echo number_format($remaining, 1); ?>
                                                    </td>
                                                    <td>
                                                        <div class="progress" style="height: 8px; width: 100px;">
                                                            <div class="progress-bar <?php echo $progressClass; ?>" style="width: <?php echo min(100, $progress); ?>%"></div>
                                                        </div>
                                                        <small><?php echo $progress; ?>%</small>
                                                    </td>
                                                    <td><?php echo $row['completed_sessions']; ?></td>
                                                    <td><?php echo $row['incomplete_sessions']; ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <div class="empty-state">
                                        <i class="bi bi-clock-history"></i>
                                        <h5>No hours data</h5>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Individual Student Report -->
                <div class="tab-pane fade <?php echo $reportType === 'student' ? 'show active' : ''; ?>" id="student" role="tabpanel">
                    <?php if (isset($reportData['student'])): 
                        $student = $reportData['student'];
                        $attendance = $reportData['attendance'];
                        $stats = getStudentStats($student['id']);
                    ?>
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-person me-2"></i><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?> - <?php echo htmlspecialchars($student['student_id']); ?></h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <div class="stat-card primary">
                                            <div class="stat-label">Required Hours</div>
                                            <div class="stat-value"><?php echo number_format($stats['required_hours'], 1); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="stat-card info">
                                            <div class="stat-label">Rendered Hours</div>
                                            <div class="stat-value"><?php echo number_format($stats['total_hours'], 1); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="stat-card <?php echo $stats['remaining_hours'] <= 0 ? 'success' : 'warning'; ?>">
                                            <div class="stat-label">Remaining</div>
                                            <div class="stat-value"><?php echo number_format($stats['remaining_hours'], 1); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="stat-card success">
                                            <div class="stat-label">Progress</div>
                                            <div class="stat-value"><?php echo $stats['progress_percent']; ?>%</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="bi bi-calendar-check me-2"></i>Attendance Records</h5>
                                <small class="text-muted"><?php echo date('M d, Y', strtotime($dateFrom)); ?> - <?php echo date('M d, Y', strtotime($dateTo)); ?></small>
                            </div>
                            <div class="card-body p-0">
                                <?php if ($attendance): ?>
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
                                                <?php foreach ($attendance as $record): ?>
                                                    <tr>
                                                        <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                                        <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '<span class="text-muted">—</span>'; ?></td>
                                                        <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '<span class="text-muted">—</span>'; ?></td>
                                                        <td><?php echo number_format($record['rendered_hours'], 2); ?> hrs</td>
                                                        <td><span class="badge badge-status-<?php echo $record['status']; ?>"><?php echo ucfirst(str_replace('_', ' ', $record['status'])); ?></span></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <div class="empty-state">
                                            <i class="bi bi-calendar-x"></i>
                                            <h5>No attendance records</h5>
                                            <p class="text-muted">No records found for the selected date range.</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card">
                            <div class="card-body text-center py-5">
                                <div class="empty-state">
                                    <i class="bi bi-person"></i>
                                    <h5>Select a Student</h5>
                                    <p class="text-muted">Choose a student from the filter dropdown to view their individual report.</p>
                                </div>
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
