<?php
/**
 * Login Page
 * OJT Attendance Monitoring System
 */

require_once __DIR__ . '/config/app.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if (hasRole('admin')) {
        redirect(BASE_URL . 'modules/admin/dashboard.php');
    } else {
        redirect(BASE_URL . 'modules/student/dashboard.php');
    }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $studentId = sanitize($_POST['student_id'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($studentId) || empty($password)) {
            $error = 'Please enter both Student ID and password.';
        } else {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM users WHERE student_id = ?");
            $stmt->execute([$studentId]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                if ($user['status'] !== 'active') {
                    $error = 'Your account is not active. Please contact the administrator.';
                } else {
                    // Regenerate session ID for security
                    session_regenerate_id(true);
                    
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['student_id'] = $user['student_id'];
                    $_SESSION['name'] = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['password_changed'] = (bool)$user['password_changed'];
                    
                    // Update last login
                    $stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                    $stmt->execute([$user['id']]);
                    
                    logActivity('login', "User logged in");
                    
                    // Redirect based on role and password change requirement
                    if ($user['role'] === 'admin') {
                        redirect(BASE_URL . 'modules/admin/dashboard.php');
                    } elseif (!$user['password_changed']) {
                        redirect(BASE_URL . 'change_password.php?first_login=1');
                    } else {
                        redirect(BASE_URL . 'modules/student/dashboard.php');
                    }
                }
            } else {
                $error = 'Invalid Student ID or password.';
                logActivity('failed_login', "Failed login attempt for student_id: $studentId");
            }
        }
    }
}

$csrfToken = generateCSRFToken();

// Hero panel stats (display only, with safe fallbacks)
$heroStudents = 0;
$heroQRCodes = 0;
try {
    $db = getDB();
    $heroStudents = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $heroQRCodes = (int)$db->query("SELECT COUNT(*) FROM qr_codes")->fetchColumn();
} catch (Exception $e) {
    // Keep defaults if the database is unavailable
}
$heroHours = getSetting('default_required_hours', 300);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%232563eb'/%3E%3Crect x='14' y='14' width='14' height='14' fill='white'/%3E%3Crect x='36' y='14' width='14' height='14' fill='white'/%3E%3Crect x='14' y='36' width='14' height='14' fill='white'/%3E%3Crect x='36' y='36' width='7' height='7' fill='white'/%3E%3Crect x='46' y='46' width='4' height='4' fill='white'/%3E%3C/svg%3E">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>css/style.css?v=<?php echo filemtime(__DIR__ . '/assets/css/style.css'); ?>" rel="stylesheet">
</head>
<body class="login-page">
    <div class="login-shell">
        <!-- Hero / Info Panel -->
        <section class="login-hero">
            <div class="login-orb orb-1" aria-hidden="true"></div>
            <div class="login-orb orb-2" aria-hidden="true"></div>
            <div class="login-orb orb-3" aria-hidden="true"></div>

            <div class="hero-inner">
                <div class="hero-brand gs-in">
                    <span class="hero-brand-icon"><i class="bi bi-qr-code-scan"></i></span>
                    <span class="hero-brand-name"><?php echo APP_NAME; ?></span>
                </div>

                <h1 class="hero-title gs-in">Attendance made simple,<br><span class="hero-title-accent">tracked in real time.</span></h1>
                <p class="hero-sub gs-in">
                    A QR-code based OJT attendance system for students and administrators —
                    scan, record, and monitor required training hours from any device.
                </p>

                <ul class="hero-features list-unstyled">
                    <li class="gs-in">
                        <span class="hero-feature-icon"><i class="bi bi-qr-code"></i></span>
                        <div>
                            <strong>QR time in / out</strong>
                            <small>Scan the posted QR code — no GPS or special hardware needed.</small>
                        </div>
                    </li>
                    <li class="gs-in">
                        <span class="hero-feature-icon"><i class="bi bi-clock-history"></i></span>
                        <div>
                            <strong>Live hours progress</strong>
                            <small>See completed hours, remaining hours, and today's in-progress time.</small>
                        </div>
                    </li>
                    <li class="gs-in">
                        <span class="hero-feature-icon"><i class="bi bi-shield-lock"></i></span>
                        <div>
                            <strong>Secure accounts</strong>
                            <small>Hashed passwords, forced change on first login, and role-based access.</small>
                        </div>
                    </li>
                    <li class="gs-in">
                        <span class="hero-feature-icon"><i class="bi bi-file-earmark-bar-graph"></i></span>
                        <div>
                            <strong>Reports &amp; monitoring</strong>
                            <small>Admins get daily, summary, and hours reports with CSV export.</small>
                        </div>
                    </li>
                </ul>

                <div class="hero-steps gs-in" aria-label="How it works">
                    <div class="hero-step">
                        <span class="hero-step-num">1</span>
                        <span>Admin posts QR codes</span>
                    </div>
                    <div class="hero-step-arrow" aria-hidden="true"><i class="bi bi-arrow-right"></i></div>
                    <div class="hero-step">
                        <span class="hero-step-num">2</span>
                        <span>Student scans to log time</span>
                    </div>
                    <div class="hero-step-arrow" aria-hidden="true"><i class="bi bi-arrow-right"></i></div>
                    <div class="hero-step">
                        <span class="hero-step-num">3</span>
                        <span>Hours tracked automatically</span>
                    </div>
                </div>

                <div class="hero-stats gs-in">
                    <div class="hero-stat">
                        <div class="hero-stat-value"><span class="counter" data-count="<?php echo (int)$heroStudents; ?>"><?php echo (int)$heroStudents; ?></span></div>
                        <div class="hero-stat-label">Student Accounts</div>
                    </div>
                    <div class="hero-stat">
                        <div class="hero-stat-value"><span class="counter" data-count="<?php echo (int)$heroQRCodes; ?>"><?php echo (int)$heroQRCodes; ?></span></div>
                        <div class="hero-stat-label">QR Codes Issued</div>
                    </div>
                    <div class="hero-stat">
                        <div class="hero-stat-value"><span class="counter" data-count="<?php echo (int)$heroHours; ?>"><?php echo (int)$heroHours; ?></span></div>
                        <div class="hero-stat-label">Required OJT Hours</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Login Panel -->
        <main class="login-panel">
            <div class="login-card-wrap">
                <div class="card shadow-lg border-0">
                    <div class="card-body p-5">
                        <div class="text-center mb-4">
                            <div class="login-icon mb-3">
                                <i class="bi bi-qr-code-scan fs-1 text-primary"></i>
                            </div>
                            <h2 class="fw-bold text-dark mb-1">Welcome back</h2>
                            <p class="text-muted mb-0">Sign in to <?php echo APP_NAME; ?></p>
                        </div>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show login-alert-error" role="alert">
                                <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="bi bi-check-circle-fill me-2"></i><?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" novalidate id="loginForm">
                            <input type="hidden" name="<?php echo CSRF_TOKEN_NAME; ?>" value="<?php echo $csrfToken; ?>">
                            
                            <div class="mb-3">
                                <label for="student_id" class="form-label fw-medium">Student ID / Admin ID</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                                    <input type="text" class="form-control" id="student_id" name="student_id" 
                                           placeholder="Enter your ID" required autocomplete="username" 
                                           value="<?php echo htmlspecialchars($_POST['student_id'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="mb-4">
                                <label for="password" class="form-label fw-medium">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" 
                                           placeholder="Enter your password" required autocomplete="current-password">
                                    <button class="btn btn-outline-secondary toggle-password" type="button" 
                                            data-target="password" aria-label="Toggle password visibility">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary btn-lg login-submit-btn" id="loginSubmitBtn">
                                    <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
                                </button>
                            </div>
                        </form>
                        
                        <div class="demo-credentials mt-4">
                            <div class="demo-credentials-title">
                                <i class="bi bi-key-fill me-1"></i>Demo Credentials
                            </div>
                            <div class="demo-row">
                                <span><span class="badge bg-primary-subtle text-primary">Admin</span> ADMIN001</span>
                                <code>admin123</code>
                            </div>
                            <div class="demo-row">
                                <span><span class="badge bg-success-subtle text-success">Student</span> 2023-0001</span>
                                <code>student123</code>
                            </div>
                            <small class="text-muted d-block mt-2">
                                <i class="bi bi-info-circle me-1"></i>Students must change their password on first login.
                            </small>
                        </div>
                    </div>
                </div>
                <p class="text-center text-muted small mt-3 mb-0 login-footer-line">
                    &copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?> v<?php echo APP_VERSION; ?>
                </p>
            </div>
        </main>
    </div>
    <div id="loginToastContainer" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
    <script src="<?php echo ASSETS_URL; ?>js/login.js?v=<?php echo filemtime(__DIR__ . '/assets/js/login.js'); ?>"></script>
    <script>
    // Theme loading for login page
    function applyTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
    }
    const allowedThemes = ['indigo', 'emerald', 'dark'];
    const savedThemeRaw = localStorage.getItem('theme');
    const savedTheme = allowedThemes.includes(savedThemeRaw) ? savedThemeRaw : 'indigo';
    applyTheme(savedTheme);
    </script>
</body>
</html>