<?php
/**
 * Navigation Bar
 * OJT Attendance Monitoring System
 */

$currentUser = getCurrentUser();
$isAdmin = hasRole('admin');
$isStudent = hasRole('student');
$currentPage = basename($_SERVER['PHP_SELF']);

// Pending leave requests badge (admin only)
$pendingLeaveCount = 0;
if ($isAdmin) {
    try {
        $pendingLeaveCount = (int)getDB()->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'")->fetchColumn();
    } catch (Exception $e) {
        $pendingLeaveCount = 0;
    }
}
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?php echo $isAdmin ? BASE_URL . 'modules/admin/dashboard.php' : BASE_URL . 'modules/student/dashboard.php'; ?>">
            <i class="bi bi-qr-code-scan me-2"></i><?php echo APP_NAME; ?>
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
                aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto">
                <?php if ($isAdmin): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'dashboard.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/admin/dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'students.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/admin/students.php">
                            <i class="bi bi-people me-1"></i>Students
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'attendance.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/admin/attendance.php">
                            <i class="bi bi-calendar-check me-1"></i>Attendance
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'leave_requests.php' ? 'active' : ''; ?>"
                           href="<?php echo BASE_URL; ?>modules/admin/leave_requests.php">
                            <i class="bi bi-calendar-x me-1"></i>Leave Requests
                            <?php if ($pendingLeaveCount > 0): ?>
                                <span class="badge bg-danger rounded-pill"><?php echo $pendingLeaveCount; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'qr_codes.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/admin/qr_codes.php">
                            <i class="bi bi-qr-code me-1"></i>QR Codes
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'reports.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/admin/reports.php">
                            <i class="bi bi-graph-up me-1"></i>Reports
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'activity_logs.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/admin/activity_logs.php">
                            <i class="bi bi-journal-text me-1"></i>Activity Logs
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'settings.php' ? 'active' : ''; ?>"
                           href="<?php echo BASE_URL; ?>modules/admin/settings.php">
                            <i class="bi bi-gear me-1"></i>Settings
                        </a>
                    </li>
                <?php elseif ($isStudent): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'dashboard.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/student/dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'attendance.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/student/attendance.php">
                            <i class="bi bi-qr-code-scan me-1"></i>Scan QR Code
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'calendar.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/student/calendar.php">
                            <i class="bi bi-calendar-month me-1"></i>Calendar
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'hours.php' ? 'active' : ''; ?>" 
                           href="<?php echo BASE_URL; ?>modules/student/hours.php">
                            <i class="bi bi-clock-history me-1"></i>My Hours
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $currentPage === 'leave.php' ? 'active' : ''; ?>"
                           href="<?php echo BASE_URL; ?>modules/student/leave.php">
                            <i class="bi bi-calendar-x me-1"></i>Leave Requests
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
            
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" 
                       id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <div class="user-avatar me-2">
                            <?php echo strtoupper(substr($currentUser['first_name'] ?? 'U', 0, 1)); ?>
                        </div>
                        <span class="d-none d-md-inline"><?php echo $currentUser['first_name'] ?? 'User'; ?></span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                        <li><h6 class="dropdown-header"><?php echo $currentUser['student_id'] ?? ''; ?></h6></li>
                        <li><span class="dropdown-item-text">
                            <span class="badge bg-<?php echo $isAdmin ? 'warning' : 'info'; ?>">
                                <?php echo ucfirst($_SESSION['role'] ?? ''); ?>
                            </span>
                        </span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Theme</h6></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="blue"><i class="bi bi-circle-fill text-primary me-2"></i>Blue (Default)</a></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="green"><i class="bi bi-circle-fill text-success me-2"></i>Green</a></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="purple"><i class="bi bi-circle-fill" style="color:#7c3aed" class="me-2"></i>Purple</a></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="red"><i class="bi bi-circle-fill text-danger me-2"></i>Red</a></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="orange"><i class="bi bi-circle-fill text-warning me-2"></i>Orange</a></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="teal"><i class="bi bi-circle-fill text-info me-2"></i>Teal</a></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="indigo"><i class="bi bi-circle-fill" style="color:#4f46e5" class="me-2"></i>Indigo</a></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="pink"><i class="bi bi-circle-fill" style="color:#db2777" class="me-2"></i>Pink</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item theme-option" href="#" data-theme="dark"><i class="bi bi-moon-fill text-secondary me-2"></i>Dark Mode</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="<?php echo BASE_URL; ?>change_password.php">
                                <i class="bi bi-key me-2"></i>Change Password
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?php echo BASE_URL; ?>logout.php">
                                <i class="bi bi-box-arrow-right me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<style>
/* Fallback dropdown visibility */
.dropdown-menu.show {
    display: block !important;
    position: absolute;
    right: 0;
    top: 100%;
    z-index: 1000;
    min-width: 10rem;
    padding: 0.5rem 0;
    margin: 0.125rem 0 0;
    font-size: 1rem;
    color: #212529;
    background-color: #fff;
    background-clip: padding-box;
    border: 1px solid rgba(0,0,0,0.15);
    border-radius: 0.375rem;
    box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.175);
}
</style>

<script>
// Robust dropdown fallback - works with or without Bootstrap JS
document.addEventListener('DOMContentLoaded', function() {
    const dropdown = document.getElementById('userDropdown');
    const menu = dropdown?.nextElementSibling;
    
    if (dropdown && menu && menu.classList.contains('dropdown-menu')) {
        let bootstrapHandled = false;
        
        // Check if Bootstrap already initialized
        if (typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
            try {
                const bsDropdown = bootstrap.Dropdown.getOrCreateInstance(dropdown);
                bootstrapHandled = true;
            } catch (e) {}
        }
        
        if (!bootstrapHandled) {
            // Manual toggle
            dropdown.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                menu.classList.toggle('show');
            });
            
            // Close on outside click
            document.addEventListener('click', function(e) {
                if (!dropdown.contains(e.target) && !menu.contains(e.target)) {
                    menu.classList.remove('show');
                }
            });
            
            // Close on Escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    menu.classList.remove('show');
                }
            });
        }
        
        // Ensure menu closes on item click
        menu.querySelectorAll('.dropdown-item').forEach(item => {
            item.addEventListener('click', () => menu.classList.remove('show'));
        });
    }
});
</script>