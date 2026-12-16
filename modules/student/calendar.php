<?php
/**
 * Student Attendance Calendar
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/../../config/app.php';
requireRole('student');

$db = getDB();
$currentUser = getCurrentUser();
$pageTitle = 'Attendance Calendar';

$studentId = $_SESSION['user_id'];

// Get selected month/year
$month = isset($_GET['month']) ? intval($_GET['month']) : date('n');
$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');

if ($month < 1) { $month = 12; $year--; }
if ($month > 12) { $month = 1; $year++; }

$firstDay = strtotime("$year-$month-01");
$daysInMonth = date('t', $firstDay);
$startDayOfWeek = date('w', $firstDay); // 0 = Sunday
$today = date('Y-m-d');

// Get attendance for this month
$startDate = date('Y-m-01', $firstDay);
$endDate = date('Y-m-t', $firstDay);

$stmt = $db->prepare("SELECT * FROM attendance WHERE student_id = ? AND date BETWEEN ? AND ? ORDER BY date");
$stmt->execute([$studentId, $startDate, $endDate]);
$attendanceData = [];
foreach ($stmt->fetchAll() as $record) {
    $attendanceData[date('j', strtotime($record['date']))] = $record;
}

// Get holidays for this month
$stmt = $db->prepare("SELECT holiday_date, name FROM holidays WHERE holiday_date BETWEEN ? AND ?");
$stmt->execute([$startDate, $endDate]);
$holidaysByDay = [];
foreach ($stmt->fetchAll() as $holidayRow) {
    $holidaysByDay[date('j', strtotime($holidayRow['holiday_date']))] = $holidayRow['name'];
}

// Get stats for this month
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
        SUM(CASE WHEN status = 'incomplete' THEN 1 ELSE 0 END) as incomplete,
        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
        SUM(CASE WHEN status = 'early_leave' THEN 1 ELSE 0 END) as early_leave,
        SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused,
        COALESCE(SUM(rendered_hours), 0) as total_hours
    FROM attendance 
    WHERE student_id = ? AND date BETWEEN ? AND ?
");
$stmt->execute([$studentId, $startDate, $endDate]);
$monthStats = $stmt->fetch();

$prevMonth = $month - 1;
$prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }

$nextMonth = $month + 1;
$nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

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
                    <h1 class="h3 fw-bold mb-0">Attendance Calendar</h1>
                    <p class="text-muted mb-0">View your attendance history by month</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="?month=<?php echo date('n'); ?>&year=<?php echo date('Y'); ?>" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-calendar-today me-1"></i>This Month
                    </a>
                </div>
            </div>
            
            <!-- Month Stats -->
            <div class="row g-3 mb-4">
                <div class="col-md-2">
                    <div class="stat-card primary">
                        <div class="stat-label">Total Days</div>
                        <div class="stat-value"><?php echo $monthStats['total_days']; ?></div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card success">
                        <div class="stat-label">Present</div>
                        <div class="stat-value"><?php echo $monthStats['present']; ?></div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card warning">
                        <div class="stat-label">Incomplete</div>
                        <div class="stat-value"><?php echo $monthStats['incomplete']; ?></div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card danger">
                        <div class="stat-label">Absent</div>
                        <div class="stat-value"><?php echo $monthStats['absent']; ?></div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card excused">
                        <div class="stat-label">Excused</div>
                        <div class="stat-value"><?php echo $monthStats['excused'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="stat-card info">
                        <div class="stat-label">Hours</div>
                        <div class="stat-value"><?php echo number_format($monthStats['total_hours'], 1); ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Calendar -->
            <div class="card">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center gap-3">
                            <a href="?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-chevron-left"></i>
                            </a>
                            <h5 class="mb-0"><?php echo date('F Y', $firstDay); ?></h5>
                            <a href="?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-chevron-right"></i>
                            </a>
                        </div>
                        <form method="GET" class="d-flex gap-2">
                            <select class="form-select form-select-sm" name="month" style="width: auto;" onchange="this.form.submit()">
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?php echo $m; ?>" <?php echo $month == $m ? 'selected' : ''; ?>>
                                        <?php echo date('F', strtotime("2024-$m-01")); ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                            <select class="form-select form-select-sm" name="year" style="width: auto;" onchange="this.form.submit()">
                                <?php for ($y = date('Y') - 2; $y <= date('Y') + 1; $y++): ?>
                                    <option value="<?php echo $y; ?>" <?php echo $year == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                                <?php endfor; ?>
                            </select>
                        </form>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="calendar-container">
                        <div class="calendar-grid">
                            <!-- Day Headers -->
                            <?php $dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']; ?>
                            <?php foreach ($dayNames as $day): ?>
                                <div class="calendar-day-header"><?php echo $day; ?></div>
                            <?php endforeach; ?>
                            
                            <!-- Empty cells before month start -->
                            <?php for ($i = 0; $i < $startDayOfWeek; $i++): ?>
                                <div class="calendar-day other-month"></div>
                            <?php endfor; ?>
                            
                            <!-- Days of month -->
                            <?php for ($day = 1; $day <= $daysInMonth; $day++): 
                                $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
                                $isToday = $dateStr === $today;
                                $record = $attendanceData[$day] ?? null;
                                $hasRecord = $record !== null;
                                $isFuture = $dateStr > $today;
                                $holidayName = $holidaysByDay[$day] ?? null;
                                
                                $dayClass = 'calendar-day';
                                $statusClass = '';
                                $statusText = '';
                                $timeInfo = '';
                                
                                if ($hasRecord) {
                                    $dayClass .= ' ' . $record['status'];
                                    $statusText = ucfirst(str_replace('_', ' ', $record['status']));
                                    $timeParts = [];
                                    if ($record['time_in']) $timeParts[] = 'In: ' . date('h:i A', strtotime($record['time_in']));
                                    if ($record['time_out']) $timeParts[] = 'Out: ' . date('h:i A', strtotime($record['time_out']));
                                    $timeInfo = implode(' | ', $timeParts);
                                } elseif ($holidayName) {
                                    $dayClass .= ' holiday';
                                    $statusText = 'Holiday';
                                } elseif ($isFuture) {
                                    $dayClass .= ' future-day';
                                } elseif (!$isToday && $day < date('j')) {
                                    // Past weekday with no record = absent
                                    $dayClass .= ' absent';
                                    $statusText = 'Absent';
                                }
                            ?>
                                <div class="<?php echo $dayClass; ?>" 
                                     data-date="<?php echo $dateStr; ?>"
                                     data-bs-toggle="tooltip" 
                                     data-bs-placement="top"
                                     title="<?php echo $hasRecord ? htmlspecialchars($timeInfo . ' | ' . $statusText) : ($holidayName ? htmlspecialchars($holidayName) : ($isFuture ? 'Future date' : ($isToday ? 'Today' : 'No record (Absent)'))); ?>">
                                    <div class="day-number"><?php echo $day; ?></div>
                                    <?php if ($isToday): ?>
                                        <div class="day-status"><span class="badge bg-primary">Today</span></div>
                                    <?php endif; ?>
                                    <?php if (!$hasRecord && $holidayName): ?>
                                        <div class="day-status"><span class="badge badge-status-holiday">Holiday</span></div>
                                    <?php endif; ?>
                                    <?php if ($hasRecord): ?>
                                        <div class="day-status badge badge-status-<?php echo $record['status']; ?>"><?php echo $statusText; ?></div>
                                        <?php if ($timeInfo): ?>
                                            <div class="time-info"><?php echo htmlspecialchars($timeInfo); ?></div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            <?php endfor; ?>
                            
                            <!-- Empty cells after month end -->
                            <?php 
                            $totalCells = $startDayOfWeek + $daysInMonth;
                            $remainingCells = (7 - ($totalCells % 7)) % 7;
                            for ($i = 0; $i < $remainingCells; $i++): ?>
                                <div class="calendar-day other-month"></div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Legend -->
            <div class="card mt-4">
                <div class="card-body">
                    <h6 class="mb-3">Legend</h6>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="badge badge-status-present"><i class="bi bi-circle-fill me-1"></i>Present</span>
                        <span class="badge badge-status-incomplete"><i class="bi bi-circle-fill me-1"></i>Incomplete</span>
                        <span class="badge badge-status-absent"><i class="bi bi-circle-fill me-1"></i>Absent</span>
                        <span class="badge badge-status-late"><i class="bi bi-circle-fill me-1"></i>Late</span>
                        <span class="badge badge-status-early_leave"><i class="bi bi-circle-fill me-1"></i>Early Leave</span>
                        <span class="badge badge-status-excused"><i class="bi bi-circle-fill me-1"></i>Excused</span>
                        <span class="badge badge-status-holiday"><i class="bi bi-circle-fill me-1"></i>Holiday</span>
                        <span class="badge bg-primary"><i class="bi bi-circle-fill me-1"></i>Today</span>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
